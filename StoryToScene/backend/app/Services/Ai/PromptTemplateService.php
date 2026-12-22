<?php

namespace App\Services\Ai;

use App\Models\PromptTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PromptTemplateService
{
    public const CODE_CHARACTER_PORTRAIT = 'character_portrait_image';

    public const CODE_CHARACTER_PORTRAIT_REFERENCE = 'character_portrait_reference';

    public const CODE_SHOT_FRAME = 'shot_frame_image';

    public const CODE_VIDEO_MOTION_WRAPPER = 'video_motion_wrapper';

    public const CODE_VIDEO_MOTION_NARRATION = 'video_motion_narration';

    public const CODE_VIDEO_MOTION_DIALOGUE = 'video_motion_dialogue';

    public const CODE_VIDEO_MOTION_ACTION = 'video_motion_action';

    /**
     * Fallback mặc định khi DB chưa seed bảng `prompt_templates` (ví dụ trong môi trường unit test).
     * Quy ước: `system_prompt` lưu negative guard / quy tắc ràng buộc; `user_prompt_template` lưu template chính.
     *
     * @var array<string, array{system_prompt: string, user_prompt_template: string}>
     */
    private const DEFAULTS = [
        self::CODE_CHARACTER_PORTRAIT => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, asymmetric eyes, plastic skin, wax skin, airbrushed, 3d render, cgi, cartoon, anime, illustration, concept art, watermark, text, blurry',
            'user_prompt_template' => "Photorealistic portrait photograph of '{{name}}'.{{#appearance}} Appearance: {{appearance}}.{{/appearance}}{{#visual_style}} Visual style: {{visual_style}}.{{/visual_style}}{{#era}} Era: {{era}}.{{/era}}{{#costume}} Costume context: {{costume}}.{{/costume}} Single real human centered, natural skin texture with realistic pores, clear facial features, balanced natural lighting, clean neutral studio backdrop.{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}",
        ],
        self::CODE_CHARACTER_PORTRAIT_REFERENCE => [
            'system_prompt' => 'different person, changed facial identity, deformed hands, extra fingers, distorted face, plastic skin, wax skin, 3d render, cgi, cartoon, anime, illustration, concept art, watermark, text, blurry',
            'user_prompt_template' => "Photorealistic portrait photograph of the exact person from image 0, preserving exact facial identity, bone structure, eyes, nose, lips, skin tone, and age of '{{name}}' from image 0.{{#appearance}} Appearance & outfit: {{appearance}}.{{/appearance}}{{#visual_style}} Visual style: {{visual_style}}.{{/visual_style}}{{#era}} Era: {{era}}.{{/era}}{{#costume}} Costume context: {{costume}}.{{/costume}} Single real human centered, natural skin texture with pores, realistic lighting, clean neutral backdrop.{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}",
        ],
        self::CODE_SHOT_FRAME => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, motion blur, double exposure, plastic skin, text, watermark, subtitle, blurry',
            'user_prompt_template' => '{{shot_size_instruction}}, static single-moment film keyframe. {{scene_visual}}.{{#reference_bindings}} Subject identity consistency: {{reference_bindings}}.{{/reference_bindings}}{{#visual_style}} Visual style: {{visual_style}}.{{/visual_style}}{{#production_context}} Production context: {{production_context}}.{{/production_context}} Aspect ratio {{aspect_ratio}}, single frozen moment, sharp focus, no text, no watermark, no subtitles.{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}',
        ],
        self::CODE_VIDEO_MOTION_WRAPPER => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => '{{motion_body}}{{#camera_instruction}} Camera: {{camera_instruction}}.{{/camera_instruction}}{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}',
        ],
        self::CODE_VIDEO_MOTION_NARRATION => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Atmospheric ambient motion, characters maintain calm posture without lip movement, subtle breathing and gentle environmental physics',
        ],
        self::CODE_VIDEO_MOTION_DIALOGUE => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Natural subtle facial expression and eye movement while speaking, gentle breathing, steady posture, soft ambient motion',
        ],
        self::CODE_VIDEO_MOTION_ACTION => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Smooth continuous single-subject motion matching the keyframe pose, subtle breathing and natural environmental physics',
        ],
    ];

    /**
     * @return array<string, array{system_prompt: string, user_prompt_template: string}>
     */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * @return array{system_prompt: string, user_prompt_template: string}
     */
    public function getActive(string $templateCode): array
    {
        $fallback = self::DEFAULTS[$templateCode] ?? [
            'system_prompt' => '',
            'user_prompt_template' => '',
        ];

        try {
            if (! Schema::hasTable('prompt_templates')) {
                return $fallback;
            }

            return Cache::remember("prompt_template:active:{$templateCode}", now()->addMinutes(5), function () use ($templateCode, $fallback): array {
                /** @var PromptTemplate|null $row */
                $row = PromptTemplate::query()
                    ->where('template_code', $templateCode)
                    ->where('is_active', true)
                    ->orderByDesc('version')
                    ->first();

                if ($row === null) {
                    return $fallback;
                }

                return [
                    'system_prompt' => (string) $row->system_prompt,
                    'user_prompt_template' => (string) $row->user_prompt_template,
                ];
            });
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /**
     * @param  array<string, string|int|float|null>  $vars
     * @return array{prompt: string, negative_guard: string}
     */
    public function render(string $templateCode, array $vars = []): array
    {
        $template = $this->getActive($templateCode);

        return [
            'prompt' => $this->interpolate($template['user_prompt_template'], $vars),
            'negative_guard' => $this->interpolate($template['system_prompt'], $vars),
        ];
    }

    public function getNegativeGuard(string $templateCode): string
    {
        return trim($this->getActive($templateCode)['system_prompt']);
    }

    public function forgetCache(string $templateCode): void
    {
        try {
            Cache::forget("prompt_template:active:{$templateCode}");
        } catch (\Throwable) {
            // Bỏ qua nếu cache store chưa sẵn sàng
        }
    }

    /**
     * @param  array<string, string|int|float|null>  $vars
     */
    private function interpolate(string $template, array $vars): string
    {
        $stringVars = [];
        foreach ($vars as $key => $value) {
            $stringVars[(string) $key] = trim((string) ($value ?? ''));
        }

        // Xử lý block có điều kiện {{#key}}...{{/key}}
        $rendered = preg_replace_callback('/\{\{#([a-zA-Z0-9_]+)\}\}(.*?)\{\{\/\1\}\}/su', function (array $matches) use ($stringVars): string {
            $key = $matches[1];
            $inner = $matches[2];
            $val = $stringVars[$key] ?? '';

            if ($val === '') {
                return '';
            }

            return str_replace('{{'.$key.'}}', $val, $inner);
        }, $template) ?? $template;

        foreach ($stringVars as $key => $val) {
            $rendered = str_replace('{{'.$key.'}}', $val, $rendered);
        }

        // Dọn placeholder chưa được truyền nếu còn sót
        $rendered = preg_replace('/\{\{[a-zA-Z0-9_]+\}\}/u', '', $rendered) ?? $rendered;
        $rendered = preg_replace('/\s{2,}/u', ' ', $rendered) ?? $rendered;

        return trim($rendered);
    }
}

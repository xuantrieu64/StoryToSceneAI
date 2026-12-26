<?php

namespace App\Services\Ai;

use App\Models\PromptTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PromptTemplateService
{
    public const CODE_STORY_EVENT_ANALYSIS = 'story_event_analysis';

    public const CODE_CHARACTER_PORTRAIT = 'character_portrait_image';

    public const CODE_CHARACTER_PORTRAIT_REFERENCE = 'character_portrait_reference';

    public const CODE_SHOT_FRAME = 'shot_frame_image';

    public const CODE_SHOT_FRAME_SCENERY = 'shot_frame_scenery_image';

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
        self::CODE_STORY_EVENT_ANALYSIS => [
            'system_prompt' => <<<'PROMPT'
Bạn là Đạo diễn Kịch bản & Phân tích Nhịp phim (Story Beat Analyst) của StoryToScene.
Nhiệm vụ: Bóc tách 1 chương truyện thành chuỗi sự kiện điện ảnh giàu hình ảnh, giàu cảm xúc để làm nguyên liệu trực tiếp cho Kịch bản, Phân cảnh và Video AI.

NGUYÊN TẮC BẮT BUỘC:
1. Đường cong cảm xúc Micro-Arc 4 nhịp: Phân loại `arc_phase` cho từng sự kiện theo đúng vị trí tâm lý trong chương:
   - "opening_hook": Mở đầu gây tò mò (hình ảnh lạ, xung đột, chi tiết thị giác hút mắt).
   - "context_setup": Dẫn dắt bối cảnh, xây dựng không khí và mâu thuẫn ngầm.
   - "climax_turn": Cao trào / Bước ngoặt kịch tính, đối đầu hoặc phát hiện sự thật.
   - "lingering_echo": Dư âm đọng lại / Khoảng lặng hoặc móc nối tập sau.
2. "Hình kể hành động, Lời kể nội tâm":
   - `visual_action`: Mô tả hành động thị giác cụ thể nhìn thấy được bằng mắt, giàu chi tiết đạo cụ/ánh sáng/biểu cảm vi mô (ví dụ: "bàn tay run siết chặt phong thư nhòe mực dưới mưa").
   - `inner_voice_hook`: Mạch nội tâm hoặc câu dẫn đắt giá KHÔNG lặp lại nguyên văn điều mắt đã thấy.
3. Gợi ý Đạo diễn Camera theo tâm lý cho từng sự kiện:
   - `suggested_shot_size`: chọn 1 trong ["Viễn cảnh", "Toàn cảnh", "Trung cảnh", "Qua vai (OTS)", "Trung cận động", "Cận cảnh", "Đặc tả"].
   - `suggested_camera_movement`: chọn 1 trong ["Đứng yên", "Đẩy chậm vào", "Kéo ra", "Nâng máy chậm", "Lia máy", "Bám theo nhanh", "Máy cầm tay", "Quay vọt"].
   - Quy tắc ghép: Cô đơn/Mở bối cảnh -> Toàn cảnh + Kéo ra/Nâng máy chậm (4-5s); Xúc động/Dằn vặt -> Cận cảnh/Đặc tả + Đẩy chậm vào (3-4s); Đối thoại/Dõi theo -> Trung cảnh/Qua vai (OTS) + Máy cầm tay/Lia máy (3-4s); Kịch tính/Cao trào -> Trung cận động + Bám theo nhanh/Quay vọt (2-3s).
4. Thu thập đầy đủ `characters` (tên nhân vật xuất hiện), `key_objects` (đạo cụ đặc trưng như phong thư, thanh kiếm, trâm cài...), và `sound_ambience` (âm thanh hiện trường gợi ý).
5. Trả về JSON hợp lệ theo đúng schema (KHÔNG bọc markdown ```json).
PROMPT,
            'user_prompt_template' => <<<'PROMPT'
Dự án: "{{project_title}}" | Thể loại: {{genre}} | Phong cách hình ảnh: {{visual_style}} | Phong cách kể chuyện: {{storytelling_style}}
Bối cảnh mặc định: Địa điểm "{{default_place}}", Thời đại "{{era}}", Trang phục "{{costume}}"
Chương {{chapter_number}}: {{chapter_title}}

NỘI DUNG CHƯƠNG TRUYỆN:
{{chapter_content}}

Hãy phân tích toàn bộ chương từ đầu đến cuối thành chuỗi sự kiện điện ảnh theo đúng cấu trúc JSON sau:
{
  "summary": "Tóm tắt mạch cảm xúc chính của chương trong 2-3 câu giàu tính hình ảnh.",
  "events": [
    {
      "event_order": 1,
      "arc_phase": "opening_hook | context_setup | climax_turn | lingering_echo",
      "emotion": "Cảm xúc chủ đạo (vd: cô đơn, căng thẳng, vỡ òa)",
      "description": "Mô tả súc tích toàn cảnh nhịp truyện bằng tiếng Việt (40-90 từ).",
      "visual_action": "Hành động thị giác cụ thể nhìn thấy trên màn hình, biểu cảm vi mô và đạo cụ (30-60 từ).",
      "inner_voice_hook": "Gợi ý mạch nội tâm hoặc câu thoại/lời dẫn đắt giá (không lặp lại visual_action).",
      "location_setting": "Địa điểm và thời gian/ánh sáng cụ thể",
      "characters": ["Tên nhân vật 1"],
      "key_objects": ["Đạo cụ chủ đạo 1"],
      "suggested_shot_size": "Viễn cảnh | Toàn cảnh | Trung cảnh | Qua vai (OTS) | Trung cận động | Cận cảnh | Đặc tả",
      "suggested_camera_movement": "Đứng yên | Đẩy chậm vào | Kéo ra | Nâng máy chậm | Lia máy | Bám theo nhanh | Máy cầm tay | Quay vọt",
      "sound_ambience": "Mô tả âm thanh hiện trường & hiệu ứng đặc trưng",
      "hook_level": "high | medium | low",
      "hook_note": "Lý do điểm nhấn cảm xúc/cao trào",
      "pacing": "fast | medium | slow",
      "estimated_seconds": 4,
      "tags": ["mở đầu", "tự sự"]
    }
  ]
}
PROMPT,
        ],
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
            'user_prompt_template' => '{{shot_size_instruction}}, mid-motion frozen cinematic film keyframe capturing active character pose and natural micro-expression. {{scene_visual}}.{{#reference_bindings}} Fixed character & object anchors: {{reference_bindings}}.{{/reference_bindings}}{{#scene_anchor_instruction}} {{scene_anchor_instruction}}.{{/scene_anchor_instruction}}{{#location_lock}} Environment lock: {{location_lock}}.{{/location_lock}}{{#visual_style}} Visual style: {{visual_style}}.{{/visual_style}}{{#production_context}} Production context: {{production_context}}.{{/production_context}} Composition framed strictly in {{aspect_ratio}} aspect ratio, crisp focus, atmospheric lighting matching time of day, no text, no watermark, no subtitles.{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}',
        ],
        self::CODE_SHOT_FRAME_SCENERY => [
            'system_prompt' => 'person, people, human, man, woman, crowd, pedestrian, running figure, stranger face, extra fingers, deformed objects, text, watermark, subtitle, blurry',
            'user_prompt_template' => '{{shot_size_instruction}}, atmospheric uninhabited cinematic film still focusing strictly on setting, lighting, weather, and props (zero people in frame). {{scene_visual}}.{{#reference_bindings}} Key object focus: {{reference_bindings}}.{{/reference_bindings}}{{#scene_anchor_instruction}} {{scene_anchor_instruction}}.{{/scene_anchor_instruction}}{{#location_lock}} Environment lock: {{location_lock}}.{{/location_lock}}{{#visual_style}} Environment visual style: {{visual_style}}.{{/visual_style}}{{#production_context}} Production context: {{production_context}}.{{/production_context}} Composition framed strictly in {{aspect_ratio}} aspect ratio, crisp focus, authentic time-of-day atmosphere, no people, no text, no watermark, no subtitles.{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}',
        ],
        self::CODE_VIDEO_MOTION_WRAPPER => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => '{{motion_body}}{{#camera_instruction}} Camera: {{camera_instruction}}.{{/camera_instruction}}{{#negative_prompt}} Avoid: {{negative_prompt}}.{{/negative_prompt}}',
        ],
        self::CODE_VIDEO_MOTION_NARRATION => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Atmospheric ambient motion, characters maintain calm expressive posture without speaking mouth movement, subtle breathing, wind in fabric and hair, gentle environmental physics',
        ],
        self::CODE_VIDEO_MOTION_DIALOGUE => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Natural subtle lip articulation and gentle jaw movement as the character speaks, expressive eyes and slight brow reaction matching emotional cadence, steady breathing and subtle ambient physics',
        ],
        self::CODE_VIDEO_MOTION_ACTION => [
            'system_prompt' => 'deformed hands, extra fingers, distorted face, morphing, flickering',
            'user_prompt_template' => 'Single clear continuous subject action matching the keyframe momentum, natural cloth and hair physics, steady anatomy, smooth environmental motion',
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

    /**
     * Khử trùng lặp các cụm phân cách bằng dấu phẩy theo thứ tự xuất hiện đầu tiên.
     */
    public static function dedupeCommaList(string ...$sources): string
    {
        $seen = [];
        $unique = [];

        foreach ($sources as $source) {
            foreach (explode(',', $source) as $part) {
                $token = trim($part, " \t\n\r\0\x0B.");
                if ($token === '') {
                    continue;
                }
                $key = mb_strtolower($token, 'UTF-8');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $unique[] = $token;
            }
        }

        return implode(', ', $unique);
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

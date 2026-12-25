<?php

namespace App\Services\Storyboard;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiModel;
use App\Models\Episode;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\Shot;
use App\Models\ShotImageVariant;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoryboardService
{
    public function __construct(
        private GeminiService $geminiService,
        private AiQuotaService $aiQuotaService,
        private CascadeCleanupService $cascadeCleanup,
        private ?ProviderGuardService $providerGuard = null,
    ) {}

    public function getWorkspaceData(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        $episodes = $project->episodes()
            ->with([
                'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
                'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
                'storyboard.shots' => fn ($q) => $q->orderBy('order_index'),
                'storyboard.shots.scene',
                'storyboard.shots.assets.approvedImage',
                'storyboard.shots.activeImageVariant',
                'storyboard.shots.imageVariants',
                'storyboard.shots.activeVideoVariant.aiModel.provider',
                'storyboard.shots.videoVariants.aiModel.provider',
                'storyboard.shots.activeAudio.voice',
            ])
            ->orderBy('episode_number')
            ->get();

        $conversation = $this->getOrCreateDirectorConversation($user, $project);
        $messages = $conversation->messages()
            ->orderBy('id')
            ->get()
            ->map(fn (AiMessage $msg) => [
                'id' => (string) $msg->id,
                'sender' => $msg->sender,
                'message_text' => $msg->message_text,
                'structured_data_json' => $msg->structured_data_json,
                'created_at' => $msg->created_at?->toIso8601String(),
            ])
            ->values();

        return [
            'episodes' => $episodes,
            'messages' => $messages,
            'quota' => $this->aiQuotaService->formatQuotaSummary($user),
            'gemini_configured' => $this->geminiService->isConfigured(),
            'chat_models' => $this->listAvailableChatModels(),
        ];
    }

    /**
     * Danh sách các model chat / phân cảnh đang bật để người dùng chọn hoặc chuyển nhanh khi gặp quá tải.
     *
     * @return array<int, array{id: string, model_code: string, display_name: string, is_default: bool, description: string}>
     */
    public function listAvailableChatModels(): array
    {
        $models = AiModel::with('provider')
            ->where('task_type', AiModel::TASK_CHAT)
            ->where('is_active', true)
            ->orderByDesc('is_default_for_task')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (AiModel $m) => $m->provider === null || (bool) $m->provider->is_active)
            ->values();

        return $models->map(function (AiModel $model): array {
            $config = is_array($model->config_json) ? $model->config_json : [];

            return [
                'id' => (string) $model->id,
                'model_code' => $model->model_code,
                'display_name' => $model->display_name ?: $model->model_code,
                'is_default' => (bool) $model->is_default_for_task,
                'description' => (string) ($config['description'] ?? ''),
            ];
        })->all();
    }

    public function getEpisodeStoryboard(User $user, Project $project, Episode $episode): ?Storyboard
    {
        $this->authorizeEpisode($user, $project, $episode);

        return $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.scene',
                'shots.assets.approvedImage',
                'shots.activeImageVariant',
                'shots.imageVariants',
                'shots.activeVideoVariant.aiModel.provider',
                'shots.videoVariants.aiModel.provider',
                'shots.activeAudio.voice',
            ])
            ->first();
    }

    public function generateForEpisode(User $user, Project $project, Episode $episode, ?string $requestedModelCode = null): array
    {
        $this->authorizeEpisode($user, $project, $episode);
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $chatModel = $guard->resolveTaskModel(AiModel::TASK_CHAT, $requestedModelCode, 'gemini');
        if ($chatModel !== null) {
            $guard->ensureCanRunModel($chatModel);
        } else {
            $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');
        }
        $this->aiQuotaService->ensureCanChat($user);

        $episode->load([
            'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
            'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
        ]);

        $scriptVersion = $episode->activeScriptVersion;
        if (! $scriptVersion || $scriptVersion->scenes->isEmpty()) {
            throw ValidationException::withMessages([
                'episode' => ["Tập {$episode->episode_number} chưa có nội dung kịch bản để lập bảng phân cảnh."],
            ]);
        }

        $characterAssets = $project->assets()
            ->whereIn('asset_type', ['character', 'prop'])
            ->get()
            ->keyBy(fn (ProjectAsset $asset) => mb_strtolower(trim($asset->name)));

        $preferredCode = trim((string) ($requestedModelCode ?: $chatModel?->model_code ?: ''));

        $systemPrompt = $this->buildGenerateSystemPrompt($project, $episode, $scriptVersion->scenes, $characterAssets);
        try {
            $aiPayload = $this->geminiService->generateStructuredScriptResponse($systemPrompt, [
                [
                    'role' => 'user',
                    'text' => "Hãy lập bảng phân cảnh chi tiết cho Tập {$episode->episode_number}: {$episode->title}.",
                ],
            ], $preferredCode !== '' ? $preferredCode : null);
        } catch (\Throwable $e) {
            $guard->recordUsageFailure([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'provider_id' => $chatModel?->provider_id,
                'provider_name' => $chatModel?->provider?->provider_name ?? 'gemini',
                'model_id' => $chatModel?->id,
                'task_type' => AiModel::TASK_CHAT,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }

        $scenesByOrder = $scriptVersion->scenes->keyBy('scene_order');
        $defaultScene = $scriptVersion->scenes->first();
        $shotsInput = is_array($aiPayload['shots'] ?? null) ? $aiPayload['shots'] : [];
        $directorPlan = is_array($aiPayload['director_plan_json'] ?? null) ? $aiPayload['director_plan_json'] : [];

        if (empty($shotsInput)) {
            throw new \RuntimeException('Gemini không trả về danh sách cú máy hợp lệ.');
        }

        $conversation = $this->getOrCreateDirectorConversation($user, $project, $episode);

        $storyboard = DB::transaction(function () use (
            $user,
            $project,
            $episode,
            $scriptVersion,
            $scenesByOrder,
            $defaultScene,
            $shotsInput,
            $directorPlan,
            $characterAssets,
            $conversation,
            $aiPayload,
            $chatModel
        ) {
            $storyboard = Storyboard::updateOrCreate(
                ['episode_id' => $episode->id],
                [
                    'script_version_id' => $scriptVersion->id,
                    'director_plan_json' => $directorPlan,
                    'generated_at' => now(),
                ]
            );

            $oldShotIds = $storyboard->shots()->pluck('id');
            if ($oldShotIds->isNotEmpty()) {
                $this->cascadeCleanup->deleteShots($oldShotIds);
            }

            $totalDuration = 0.0;
            $shotNumber = 0;

            foreach ($shotsInput as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $shotNumber++;
                $sceneOrder = (int) ($item['scene_order'] ?? 1);
                /** @var Scene $scene */
                $scene = $scenesByOrder->get($sceneOrder) ?? $defaultScene;

                $duration = (float) ($item['duration_seconds'] ?? 4);
                $duration = max(1.0, min(60.0, $duration));
                $totalDuration += $duration;

                $speakerName = isset($item['speaker_name']) && trim((string) $item['speaker_name']) !== ''
                    ? mb_substr(trim((string) $item['speaker_name']), 0, 100)
                    : null;

                $speakerAsset = $speakerName
                    ? $this->matchCharacterAsset($characterAssets, $speakerName, true)
                    : null;

                $dialogueText = isset($item['dialogue_text']) && trim((string) $item['dialogue_text']) !== ''
                    ? trim((string) $item['dialogue_text'])
                    : null;

                $dialogueKind = null;
                if ($dialogueText !== null) {
                    $dialogueKind = in_array($item['dialogue_kind'] ?? '', ['dialogue', 'narration'], true)
                        ? $item['dialogue_kind']
                        : 'dialogue';
                }

                $shot = Shot::create([
                    'storyboard_id' => $storyboard->id,
                    'scene_id' => $scene->id,
                    'shot_number' => $shotNumber,
                    'order_index' => (float) ($idx + 1),
                    'description' => trim((string) ($item['description'] ?? "Cú máy {$shotNumber}")),
                    'visual_prompt' => isset($item['visual_prompt']) ? trim((string) $item['visual_prompt']) : null,
                    'motion_prompt' => isset($item['motion_prompt']) ? trim((string) $item['motion_prompt']) : null,
                    'shot_size' => isset($item['shot_size']) ? mb_substr(trim((string) $item['shot_size']), 0, 30) : 'Trung cảnh',
                    'camera_movement' => isset($item['camera_movement']) ? mb_substr(trim((string) $item['camera_movement']), 0, 100) : 'Đứng yên',
                    'transition' => isset($item['transition']) && trim((string) $item['transition']) !== '' ? mb_substr(trim((string) $item['transition']), 0, 100) : 'Cut',
                    'dialogue_kind' => $dialogueKind,
                    'speaker_asset_id' => $speakerAsset?->id,
                    'speaker_name' => $speakerName,
                    'dialogue_text' => $dialogueText,
                    'delivery' => isset($item['delivery']) ? mb_substr(trim((string) $item['delivery']), 0, 100) : null,
                    'sound_fx_description' => isset($item['sound_fx_description']) ? mb_substr(trim((string) $item['sound_fx_description']), 0, 500) : null,
                    'duration_seconds' => $duration,
                ]);

                $charNames = is_array($item['character_names'] ?? null) ? $item['character_names'] : [];
                if ($speakerName !== null && ! in_array($speakerName, $charNames, true)) {
                    $charNames[] = $speakerName;
                }
                $this->syncShotAssets($shot, $charNames, $characterAssets);
            }

            $storyboard->update([
                'total_scenes' => $scriptVersion->scenes->count(),
                'total_shots' => $shotNumber,
                'total_duration_seconds' => round($totalDuration, 2),
                'generated_at' => now(),
            ]);

            $reply = trim((string) ($aiPayload['reply'] ?? "Đã lập xong bảng phân cảnh Tập {$episode->episode_number}: {$scriptVersion->scenes->count()} cảnh, {$shotNumber} cú máy."));

            AiMessage::create([
                'conversation_id' => $conversation->id,
                'sender' => 'assistant',
                'message_text' => $reply,
                'structured_data_json' => ['episode_id' => $episode->id, 'total_shots' => $shotNumber],
                'status' => 'completed',
            ]);

            $this->aiQuotaService->consumeChatTurn($user, $project->id, [
                'feature' => 'storyboard_generate',
                'episode_id' => $episode->id,
                'model' => $this->geminiService->getLastUsedModel() ?: ($chatModel?->model_code ?? config('services.gemini.model')),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'GENERATE_STORYBOARD',
                'entity_name' => 'storyboards',
                'entity_id' => (string) $storyboard->id,
                'meta_json' => json_encode(['episode_id' => $episode->id, 'total_shots' => $shotNumber]),
                'created_at' => now(),
            ]);

            return $storyboard;
        });

        $storyboard->load([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets.approvedImage',
            'shots.activeImageVariant',
            'shots.activeVideoVariant',
            'shots.activeAudio.voice',
        ]);

        return [
            'storyboard' => $storyboard,
            'quota' => $this->aiQuotaService->formatQuotaSummary($user),
            'used_model' => $this->geminiService->getLastUsedModel() ?: ($chatModel?->model_code ?? config('services.gemini.model')),
        ];
    }

    public function updateShot(User $user, Project $project, Episode $episode, int $shotNumber, array $data): Storyboard
    {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()->first();
        if (! $storyboard) {
            throw ValidationException::withMessages([
                'storyboard' => ['Tập này chưa có bảng phân cảnh.'],
            ]);
        }

        /** @var Shot|null $shot */
        $shot = $storyboard->shots()->where('shot_number', $shotNumber)->first();
        if (! $shot) {
            throw ValidationException::withMessages([
                'shot_number' => ["Không tìm thấy cú máy {$shotNumber}."],
            ]);
        }

        $characterAssets = $project->assets()
            ->whereIn('asset_type', ['character', 'prop'])
            ->get()
            ->keyBy(fn (ProjectAsset $asset) => mb_strtolower(trim($asset->name)));

        DB::transaction(function () use ($project, $storyboard, $shot, $data, $characterAssets) {
            $updates = array_intersect_key($data, array_flip([
                'description',
                'visual_prompt',
                'motion_prompt',
                'shot_size',
                'camera_movement',
                'transition',
                'dialogue_kind',
                'speaker_name',
                'dialogue_text',
                'delivery',
                'sound_fx_description',
                'duration_seconds',
            ]));

            if (array_key_exists('speaker_name', $updates)) {
                $speaker = $updates['speaker_name'] ? trim((string) $updates['speaker_name']) : null;
                $updates['speaker_name'] = $speaker;
                $updates['speaker_asset_id'] = $speaker
                    ? $this->matchCharacterAsset($characterAssets, $speaker, true)?->id
                    : null;
            }

            if (! empty($data['remove_image'])) {
                $updates['active_image_variant_id'] = null;
            } elseif (! empty($data['image_data_url']) && is_string($data['image_data_url'])) {
                $uploadedVariant = $this->storeUploadedShotImage($project, $shot, $data['image_data_url']);
                if ($uploadedVariant !== null) {
                    $updates['active_image_variant_id'] = $uploadedVariant->id;
                }
            }

            if (! empty($updates)) {
                $shot->update($updates);
            }

            if (array_key_exists('character_names', $data) && is_array($data['character_names'])) {
                $this->syncShotAssets($shot, $data['character_names'], $characterAssets);
            }

            $totalDuration = (float) $storyboard->shots()->sum('duration_seconds');
            $storyboard->update(['total_duration_seconds' => round($totalDuration, 2)]);
        });

        return $storyboard->fresh([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets.approvedImage',
            'shots.activeImageVariant',
            'shots.imageVariants',
            'shots.activeVideoVariant.aiModel.provider',
            'shots.videoVariants.aiModel.provider',
            'shots.activeAudio.voice',
        ]);
    }

    public function chatWithDirector(User $user, Project $project, Episode $episode, string $messageText, ?string $requestedModelCode = null): array
    {
        $this->authorizeEpisode($user, $project, $episode);
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $chatModel = $guard->resolveTaskModel(AiModel::TASK_CHAT, $requestedModelCode, 'gemini');
        if ($chatModel !== null) {
            $guard->ensureCanRunModel($chatModel);
        } else {
            $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');
        }
        $this->aiQuotaService->ensureCanChat($user);

        $storyboard = $episode->storyboard()
            ->with(['shots' => fn ($q) => $q->orderBy('order_index'), 'shots.scene'])
            ->first();

        $conversation = $this->getOrCreateDirectorConversation($user, $project, $episode);

        $history = $conversation->messages()
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->reverse()
            ->map(fn (AiMessage $msg) => [
                'role' => $msg->sender === 'assistant' ? 'assistant' : 'user',
                'text' => $msg->message_text,
            ])
            ->values()
            ->all();

        $history[] = ['role' => 'user', 'text' => $messageText];

        $preferredCode = trim((string) ($requestedModelCode ?: $chatModel?->model_code ?: ''));

        $systemPrompt = $this->buildDirectorChatSystemPrompt($project, $episode, $storyboard);
        try {
            $aiPayload = $this->geminiService->generateStructuredScriptResponse(
                $systemPrompt,
                $history,
                $preferredCode !== '' ? $preferredCode : null
            );
        } catch (\Throwable $e) {
            $guard->recordUsageFailure([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'provider_id' => $chatModel?->provider_id,
                'provider_name' => $chatModel?->provider?->provider_name ?? 'gemini',
                'model_id' => $chatModel?->id,
                'task_type' => AiModel::TASK_CHAT,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }

        $reply = trim((string) ($aiPayload['reply'] ?? 'Đã cập nhật bảng phân cảnh theo yêu cầu của bạn.'));
        $shotUpdates = is_array($aiPayload['shot_updates'] ?? null) ? $aiPayload['shot_updates'] : [];

        DB::transaction(function () use ($user, $project, $conversation, $messageText, $reply, $storyboard, $shotUpdates, $chatModel) {
            AiMessage::create([
                'conversation_id' => $conversation->id,
                'sender' => 'user',
                'message_text' => $messageText,
                'status' => 'completed',
            ]);

            if ($storyboard && ! empty($shotUpdates)) {
                $characterAssets = $project->assets()
                    ->get(['id', 'name', 'asset_type'])
                    ->keyBy(fn ($a) => mb_strtolower(trim((string) $a->name)));

                foreach ($shotUpdates as $update) {
                    if (! is_array($update) || empty($update['shot_number'])) {
                        continue;
                    }
                    $shot = $storyboard->shots()->where('shot_number', (int) $update['shot_number'])->first();
                    if (! $shot) {
                        continue;
                    }
                    $fields = array_intersect_key($update, array_flip([
                        'description',
                        'visual_prompt',
                        'motion_prompt',
                        'shot_size',
                        'camera_movement',
                        'transition',
                        'dialogue_kind',
                        'speaker_name',
                        'dialogue_text',
                        'delivery',
                        'sound_fx_description',
                        'duration_seconds',
                    ]));

                    $fields = $this->sanitizeShotUpdateFields($fields, $characterAssets);
                    if (! empty($fields)) {
                        $shot->update($fields);
                    }
                }

                $totalDuration = (float) $storyboard->shots()->sum('duration_seconds');
                $storyboard->update(['total_duration_seconds' => round($totalDuration, 2)]);
            }

            AiMessage::create([
                'conversation_id' => $conversation->id,
                'sender' => 'assistant',
                'message_text' => $reply,
                'structured_data_json' => ! empty($shotUpdates) ? ['shot_updates' => $shotUpdates] : null,
                'status' => 'completed',
            ]);

            $this->aiQuotaService->consumeChatTurn($user, $project->id, [
                'feature' => 'director_chat',
                'conversation_id' => $conversation->id,
                'model' => $chatModel?->model_code ?? config('services.gemini.model'),
            ]);
        });

        return $this->getWorkspaceData($user, $project);
    }

    /**
     * Khớp tên nhân vật/đạo cụ theo 3 tầng: khớp chính xác -> bỏ chú thích ngoặc -> khớp chuỗi con.
     */
    private function matchCharacterAsset(Collection $characterAssets, string $rawName, bool $charactersOnly = false): ?ProjectAsset
    {
        $normalized = mb_strtolower(trim($rawName), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        $pool = $charactersOnly
            ? $characterAssets->filter(fn (ProjectAsset $asset) => $asset->asset_type === 'character')
            : $characterAssets;

        $exact = $pool->first(
            fn (ProjectAsset $candidate) => mb_strtolower(trim((string) $candidate->name), 'UTF-8') === $normalized
        );
        if ($exact) {
            return $exact;
        }

        // Hỗ trợ khớp an toàn khi AI viết thêm chú thích trong ngoặc, vd: "Trần Minh (lúc nhỏ)"
        $stripped = trim((string) preg_replace('/\s*\(.*?\)\s*/u', '', $normalized));
        if ($stripped !== '') {
            $strippedMatch = $pool->first(
                fn (ProjectAsset $candidate) => mb_strtolower(trim((string) $candidate->name), 'UTF-8') === $stripped
            );
            if ($strippedMatch) {
                return $strippedMatch;
            }
        }

        return $pool->first(function (ProjectAsset $candidate) use ($normalized) {
            $candidateName = mb_strtolower(trim((string) $candidate->name), 'UTF-8');

            return $candidateName !== ''
                && (str_contains($normalized, $candidateName) || str_contains($candidateName, $normalized));
        });
    }

    private function syncShotAssets(Shot $shot, array $charNames, Collection $characterAssets): void
    {
        $assetIds = [];
        foreach ($charNames as $name) {
            $asset = $this->matchCharacterAsset($characterAssets, (string) $name);
            if ($asset) {
                $assetIds[] = $asset->id;
            }
        }
        $shot->assets()->sync(array_values(array_unique($assetIds)));
    }

    private function getOrCreateDirectorConversation(User $user, Project $project, ?Episode $episode = null): AiConversation
    {
        return AiConversation::firstOrCreate(
            [
                'project_id' => $project->id,
                'user_id' => $user->id,
                'assistant_type' => 'director',
            ],
            [
                'episode_id' => $episode?->id,
            ]
        );
    }

    private function buildGenerateSystemPrompt(Project $project, Episode $episode, Collection $scenes, Collection $characterAssets): string
    {
        $project->loadMissing(['visualStyle', 'storytellingStyle', 'context']);
        $styleName = $project->visualStyle?->name ?? 'Điện ảnh';
        $stylePrompt = $project->visualStyle?->style_prompt ?? '';
        $storytellingName = $project->storytellingStyle?->name ?? 'Tự sự giàu cảm xúc';
        $narrationPrompt = $project->storytellingStyle?->narration_prompt ?? '';
        $era = $project->context?->era ?? '';
        $place = $project->context?->place ?? '';
        $costume = $project->context?->costume ?? '';
        $architecture = $project->context?->architecture ?? '';
        $negativePrompt = $project->context?->negative_prompt ?? '';

        $charsList = $characterAssets->map(function (ProjectAsset $a) {
            $typeLabel = $a->asset_type === 'prop' ? '[Đạo cụ]' : '[Nhân vật]';
            $anchorEn = trim((string) ($a->lock_metadata_json['anchor_traits_en'] ?? ''));
            $anchorVi = trim((string) ($a->lock_metadata_json['anchor_traits_vi'] ?? ''));
            $visual = $a->visual_prompt ? " | Visual: {$a->visual_prompt}" : '';
            $anchorNote = $anchorEn !== '' ? " | Fixed Anchor (EN): {$anchorEn}" : ($anchorVi !== '' ? " | Anchor: {$anchorVi}" : '');

            return "- {$typeLabel} {$a->name}: {$a->description}{$anchorNote}{$visual}";
        })->implode("\n");

        $scenesText = $scenes->map(function (Scene $scene) {
            $lines = $scene->lines->map(function ($line) {
                if ($line->line_type === 'dialogue') {
                    return "  [Thoại] {$line->speaker_name}".($line->delivery ? " ({$line->delivery})" : '').": {$line->content}";
                }
                if ($line->line_type === 'narration') {
                    return "  [Lời dẫn]: {$line->content}";
                }

                return "  [Hành động]: {$line->content}";
            })->implode("\n");

            return "Cảnh {$scene->scene_order}: {$scene->title}\n{$lines}";
        })->implode("\n\n");

        return <<<PROMPT
Bạn là Đạo diễn hình ảnh (Storyboard Director) của nền tảng StoryToScene.
Nhiệm vụ: Chuyển thể kịch bản Tập {$episode->episode_number} ("{$episode->title}") thành bảng phân cảnh chi tiết gồm các cú máy (shots) tối ưu cho cả Tạo Ảnh (Bước 6) và Tạo Video Image-to-Video (Bước 8).

THÔNG TIN NGỮ CẢNH 4 TẦNG CỦA DỰ ÁN:
- Tỷ lệ khung hình: {$project->aspect_ratio}
- Phong cách hình ảnh: {$styleName} ({$stylePrompt})
- Phong cách kể chuyện: {$storytellingName} ({$narrationPrompt})
- Bối cảnh: Thời đại "{$era}", Địa điểm "{$place}", Trang phục "{$costume}", Kiến trúc "{$architecture}"
- Tránh các lỗi (negative_prompt): {$negativePrompt}
- Nhân vật đã thiết lập (chỉ dùng CHÍNH XÁC các tên dưới đây cho trường character_names):
{$charsList}

NỘI DUNG KỊCH BẢN:
{$scenesText}

QUY TẮC ĐẠO DIỄN GÓC MÁY TÂM LÝ & TÁCH 3 LỚP PROMPT (BẮT BUỘC):
1. Bảng Đạo diễn Tâm lý -> Cỡ cảnh -> Camera -> Thời lượng cắt:
   - Choáng ngợp, cô đơn, mở bối cảnh -> `shot_size`: "Viễn cảnh" hoặc "Toàn cảnh" | `camera_movement`: "Nâng máy chậm" hoặc "Kéo ra" | `duration_seconds`: 4 hoặc 5.
   - Xúc động, dằn vặt, nhấn tâm lý, khoảng lặng `[Khoảng lặng]` -> `shot_size`: "Cận cảnh" hoặc "Đặc tả" | `camera_movement`: "Đẩy chậm vào" | `duration_seconds`: 3 hoặc 4 (khoảng lặng 1.5 - 2).
   - Gắn kết, đối thoại, dõi theo -> `shot_size`: "Trung cảnh" hoặc "Qua vai (OTS)" | `camera_movement`: "Máy cầm tay" hoặc "Lia máy" | `duration_seconds`: 3 hoặc 4.
   - Kịch tính, rượt đuổi, cao trào -> `shot_size`: "Trung cận động" | `camera_movement`: "Bám theo nhanh" hoặc "Quay vọt" | `duration_seconds`: 1.5 hoặc 2.5.
2. Quy tắc "1 Shot = 1 Hành động rõ ràng + 1 Chuyển động Camera":
   - Tuyệt đối không nhồi 2-3 hành động liên tiếp vào 1 cú máy; nếu có chuỗi động tác nối tiếp, hãy tách thành các shot riêng biệt.
3. Thông minh hóa Khẩu hình khi nói & Ngôn ngữ kể chuyện:
   - Lời dẫn (`dialogue_kind = "narration"`): dùng Toàn cảnh / Trung cảnh / Đặc tả giàu không khí; nhân vật không mấp máy môi (voice-over).
   - Thoại dài (> 10 từ, `dialogue_kind = "dialogue"`): ưu tiên góc `Qua vai (OTS)` hoặc góc nghiêng 3/4 nhìn nhân vật đối diện lắng nghe để tránh biến dạng môi; với câu thoại ngắn đắt giá dùng `Cận cảnh` / `Trung cảnh` và mô tả rõ cử động môi/hàm tự nhiên khi nói trong `motion_prompt`.
   - Các dòng `[Khoảng lặng ...]`: giữ làm cú máy không thoại (`dialogue_kind = null`, `duration_seconds = 1.5` hoặc `2`).
4. Tách rạch ròi 3 lớp Prompt:
   - Lớp 1 (Style cố định): ghi tóm tắt phong cách đồng bộ vào `director_plan_json.style_lock_en`.
   - Lớp 2 (`visual_prompt` — tiếng Anh thuần cho Tạo Ảnh Keyframe tĩnh): mô tả 1 khoảnh khắc **đang chuyển động dở (mid-motion frozen moment)** (tóc hơi bay, bước chân sắp chạm đất, hạt mưa/cánh hoa đang rơi) + biểu cảm vi mô (ánh mắt, khóe môi) + tiền cảnh/hậu cảnh + lặp lại NGUYÊN VĂN cụm từ Fixed Anchor (EN) của mọi nhân vật/đạo cụ xuất hiện. Không dùng chuỗi hành động nhiều giai đoạn.
   - Lớp 3 (`motion_prompt` — tiếng Anh thuần cho I2V Video): KHÔNG lặp lại mô tả quần áo/màu tường đã có trong ảnh. CHỈ mô tả (a) 1 chuyển động chủ thể liên tục (kèm `natural subtle lip and jaw articulation while speaking` nếu là cú máy thoại trực diện), (b) vật lý môi trường (mưa rơi, tà áo bay), và (c) 1 quỹ đạo camera khớp chính xác với `camera_movement` (`Đứng yên` -> Static locked-off tripod shot; `Đẩy chậm vào` -> Slow cinematic dolly in; `Kéo ra` -> Slow cinematic pull back; `Nâng máy chậm` -> Slow vertical crane up; `Lia máy` -> Smooth slow horizontal pan; `Bám theo nhanh` -> Fast dynamic tracking follow shot; `Máy cầm tay` -> Subtle natural handheld sway; `Quay vọt` -> Quick whip pan).
5. Nhịp dựng nối cảnh (`transition`):
   - Dùng `J-cut` khi lời thoại/câu dẫn cảnh sau nên vang lên sớm 0.5s trước khi hình ảnh cắt sang cảnh này; `L-cut` khi giữ âm cảnh trước ngân sang; `Fade` khi chuyển hồi/lắng đọng; mặc định `Cut`.

YÊU CẦU ĐẦU RA JSON HỢP LỆ (chỉ trả JSON, không bọc markdown):
{
  "reply": "Thông báo ngắn gọn kết quả lập bảng phân cảnh.",
  "director_plan_json": {
    "overview": "Tóm tắt ý đồ đạo diễn theo đường cong Micro-Arc cho cả tập",
    "style_lock_en": "Fixed English visual style, color palette, lens and lighting lock for the whole episode",
    "scenes": [
      { "scene_order": 1, "visual_tone": "Tông màu, ánh sáng", "pacing_note": "Nhịp cắt cảnh" }
    ]
  },
  "shots": [
    {
      "scene_order": 1,
      "description": "Mô tả hình ảnh, hành động rõ ràng bằng tiếng Việt",
      "visual_prompt": "Pure English mid-motion frozen keyframe prompt: shot size, active pose, micro-expression, foreground/background, fixed character/prop anchors",
      "motion_prompt": "Pure English I2V motion prompt: single subject motion (and lip motion if speaking), environment physics, single camera trajectory",
      "shot_size": "Viễn cảnh | Toàn cảnh | Trung cảnh | Qua vai (OTS) | Trung cận động | Cận cảnh | Đặc tả",
      "camera_movement": "Đứng yên | Đẩy chậm vào | Kéo ra | Nâng máy chậm | Lia máy | Bám theo nhanh | Máy cầm tay | Quay vọt",
      "transition": "Cut | J-cut | L-cut | Fade",
      "dialogue_kind": "dialogue | narration | null",
      "speaker_name": "Tên nhân vật hoặc null",
      "dialogue_text": "Lời thoại/lời dẫn hoặc null",
      "delivery": "Cách nói (vd: khẽ, nghẹn giọng) hoặc null",
      "sound_fx_description": "Âm thanh nền / hiệu ứng âm thanh",
      "duration_seconds": 4,
      "character_names": ["Tên nhân vật hoặc đạo cụ xuất hiện trong khung"]
    }
  ]
}
PROMPT;
    }

    private function buildDirectorChatSystemPrompt(Project $project, Episode $episode, ?Storyboard $storyboard): string
    {
        $shotsJson = $storyboard
            ? $storyboard->shots->map(fn (Shot $s) => [
                'shot_number' => $s->shot_number,
                'shot_size' => $s->shot_size,
                'camera_movement' => $s->camera_movement,
                'description' => $s->description,
                'visual_prompt' => $s->visual_prompt,
                'motion_prompt' => $s->motion_prompt,
                'duration_seconds' => (float) $s->duration_seconds,
                'sound_fx_description' => $s->sound_fx_description,
            ])->toJson(JSON_UNESCAPED_UNICODE)
            : '[]';

        return <<<PROMPT
Bạn là Trợ lý Đạo diễn cho Tập {$episode->episode_number} ("{$episode->title}") của dự án "{$project->title}".
Bảng phân cảnh hiện tại (shots):
{$shotsJson}

Nếu người dùng yêu cầu chỉnh sửa cú máy cụ thể (cỡ cảnh, chuyển động máy, mô tả, visual_prompt, motion_prompt, thời lượng, âm thanh...), hãy trả về JSON:
{
  "reply": "Câu trả lời xác nhận đã chỉnh sửa hoặc tư vấn đạo diễn.",
  "shot_updates": [
    {
      "shot_number": 1,
      "shot_size": "Cận cảnh",
      "camera_movement": "Lia máy",
      "description": "...",
      "visual_prompt": "English static keyframe prompt if changed",
      "motion_prompt": "English I2V motion prompt if changed",
      "duration_seconds": 5
    }
  ]
}
Chỉ đưa vào "shot_updates" những trường cần thay đổi. Nếu chỉ là câu hỏi tư vấn, để "shot_updates": [].
PROMPT;
    }

    private function authorizeProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        $this->authorizeProject($user, $project);

        if ($episode->project_id !== $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }

    /**
     * Làm sạch và giới hạn độ dài các trường `shot_updates` từ Gemini AI trước khi ghi xuống DB.
     *
     * @param  array<string, mixed>  $fields
     * @param  Collection<string, ProjectAsset>  $characterAssets
     * @return array<string, mixed>
     */
    private function sanitizeShotUpdateFields(array $fields, $characterAssets): array
    {
        $sanitized = [];

        foreach (['description', 'visual_prompt', 'motion_prompt', 'dialogue_text'] as $textCol) {
            if (array_key_exists($textCol, $fields) && $fields[$textCol] !== null) {
                $sanitized[$textCol] = trim((string) $fields[$textCol]);
            }
        }

        if (array_key_exists('shot_size', $fields) && $fields['shot_size'] !== null) {
            $sanitized['shot_size'] = mb_substr(trim((string) $fields['shot_size']), 0, 30);
        }

        if (array_key_exists('camera_movement', $fields) && $fields['camera_movement'] !== null) {
            $sanitized['camera_movement'] = mb_substr(trim((string) $fields['camera_movement']), 0, 100);
        }

        if (array_key_exists('transition', $fields)) {
            $val = trim((string) ($fields['transition'] ?? ''));
            $sanitized['transition'] = $val !== '' ? mb_substr($val, 0, 100) : null;
        }

        if (array_key_exists('delivery', $fields)) {
            $val = trim((string) ($fields['delivery'] ?? ''));
            $sanitized['delivery'] = $val !== '' ? mb_substr($val, 0, 100) : null;
        }

        if (array_key_exists('sound_fx_description', $fields)) {
            $val = trim((string) ($fields['sound_fx_description'] ?? ''));
            $sanitized['sound_fx_description'] = $val !== '' ? mb_substr($val, 0, 500) : null;
        }

        if (array_key_exists('dialogue_kind', $fields)) {
            $kind = strtolower(trim((string) $fields['dialogue_kind']));
            if (in_array($kind, ['none', 'dialogue', 'narration'], true)) {
                $sanitized['dialogue_kind'] = $kind;
            }
        }

        if (array_key_exists('speaker_name', $fields)) {
            $speaker = trim((string) ($fields['speaker_name'] ?? ''));
            $speaker = $speaker !== '' ? mb_substr($speaker, 0, 100) : null;
            $sanitized['speaker_name'] = $speaker;
            $matched = $speaker !== null ? $this->matchCharacterAsset($characterAssets, $speaker, true) : null;
            $sanitized['speaker_asset_id'] = $matched?->id;
        }

        if (array_key_exists('duration_seconds', $fields) && is_numeric($fields['duration_seconds'])) {
            $sanitized['duration_seconds'] = round(max(1.0, min(60.0, (float) $fields['duration_seconds'])), 2);
        }

        return $sanitized;
    }

    private function storeUploadedShotImage(Project $project, Shot $shot, string $dataUrl): ?ShotImageVariant
    {
        if (! preg_match('/^data:(image\/(?:png|jpeg|jpg|webp));base64,(.+)$/is', trim($dataUrl), $matches)) {
            throw ValidationException::withMessages([
                'image_data_url' => ['Định dạng ảnh tải lên không hợp lệ (chỉ hỗ trợ PNG, JPG, WEBP).'],
            ]);
        }

        $mimeType = strtolower($matches[1]);
        $base64 = $matches[2];
        $cloudinary = app(CloudinaryService::class);

        if ($cloudinary->isConfigured()) {
            $stored = $cloudinary->uploadBase64Image(
                $base64,
                $mimeType,
                "storytoscene/projects/{$project->id}/frames/shot-{$shot->id}"
            );
        } else {
            $ext = CloudinaryService::imageExtensionFromMime($mimeType);
            $relativePath = "frame-images/project-{$project->id}/shot-{$shot->id}-".Str::uuid().".{$ext}";
            $binary = base64_decode($base64, true);
            if ($binary === false) {
                throw ValidationException::withMessages([
                    'image_data_url' => ['Dữ liệu ảnh base64 không hợp lệ.'],
                ]);
            }
            $stored = $cloudinary->storePublicBytes($relativePath, $binary, 'local/');
        }

        return ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => $stored['url'],
            'cloudinary_public_id' => $stored['public_id'],
            'prompt_used' => 'Tải lên thủ công bởi người dùng',
            'tier' => 'manual',
            'reference_image_ids_json' => [],
            'ai_job_id' => null,
        ]);
    }
}

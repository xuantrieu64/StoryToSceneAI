<?php

namespace App\Services\Storyboard;

use App\Models\Episode;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Shot;
use App\Models\ShotAudio;
use App\Models\Storyboard;
use App\Models\TtsVoice;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\ElevenLabsService;
use App\Services\Media\CloudinaryService;
use Database\Seeders\TtsVoiceSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VoiceService
{
    public function __construct(
        private ElevenLabsService $elevenLabsService,
        private CloudinaryService $cloudinaryService,
        private AiQuotaService $aiQuotaService,
    ) {
    }

    public function getWorkspaceData(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        if (TtsVoice::count() === 0) {
            (new TtsVoiceSeeder())->run();
        }

        $targetLanguage = $project->target_language ?: 'vi';

        $voices = TtsVoice::query()
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN language = ? THEN 0 ELSE 1 END', [$targetLanguage])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $characters = $project->assets()
            ->where('asset_type', 'character')
            ->orderBy('id')
            ->get()
            ->map(fn (ProjectAsset $asset) => [
                'asset_id' => (string) $asset->id,
                'name' => $asset->name,
                'tts_voice_id' => $asset->tts_voice_id !== null ? (int) $asset->tts_voice_id : null,
                'voice_speed' => $asset->voice_speed ?: 'normal',
            ])
            ->values();

        return [
            'voices' => $voices,
            'target_language' => $targetLanguage,
            'narrator' => [
                'tts_voice_id' => $project->narrator_tts_voice_id !== null ? (int) $project->narrator_tts_voice_id : null,
                'voice_speed' => $project->narrator_voice_speed ?: 'normal',
            ],
            'characters' => $characters,
            'quota' => $this->aiQuotaService->formatVoiceQuotaSummary($user),
            'elevenlabs_configured' => $this->elevenLabsService->isConfigured(),
        ];
    }

    public function updateSpeakerSetting(User $user, Project $project, array $data): array
    {
        $this->authorizeProject($user, $project);

        $ttsVoiceId = (int) $data['tts_voice_id'];
        $speedRate = (string) $data['speed_rate'];
        $speakerType = (string) $data['speaker_type'];

        if ($speakerType === 'narrator') {
            $project->update([
                'narrator_tts_voice_id' => $ttsVoiceId,
                'narrator_voice_speed' => $speedRate,
            ]);
        } else {
            $asset = null;
            if (!empty($data['asset_id'])) {
                $asset = $project->assets()
                    ->where('id', (int) $data['asset_id'])
                    ->where('asset_type', 'character')
                    ->first();
            }

            $speakerName = trim((string) ($data['speaker_name'] ?? ''));
            if (!$asset && $speakerName !== '') {
                $asset = $project->assets()
                    ->where('asset_type', 'character')
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($speakerName, 'UTF-8')])
                    ->first();
            }

            if ($asset) {
                $asset->update([
                    'tts_voice_id' => $ttsVoiceId,
                    'voice_speed' => $speedRate,
                ]);
            } elseif ($speakerName !== '') {
                ProjectAsset::create([
                    'project_id' => $project->id,
                    'asset_type' => 'character',
                    'name' => $speakerName,
                    'tts_voice_id' => $ttsVoiceId,
                    'voice_speed' => $speedRate,
                ]);
            }
        }

        return $this->getWorkspaceData($user, $project->fresh());
    }

    public function generateVoices(
        User $user,
        Project $project,
        Episode $episode,
        array $shotNumbers = []
    ): array {
        $this->authorizeEpisode($user, $project, $episode);

        if (TtsVoice::count() === 0) {
            (new TtsVoiceSeeder())->run();
        }

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.activeAudio',
            ])
            ->first();

        if (!$storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng lập bảng phân cảnh trước khi lồng tiếng.');
        }

        $project->loadMissing('assets');

        $allSpeakableShots = $storyboard->shots->filter(
            fn (Shot $shot) => trim((string) $shot->dialogue_text) !== ''
        )->values();

        if ($allSpeakableShots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có lời thoại hay lời dẫn để lồng tiếng.');
        }

        $targets = empty($shotNumbers)
            ? $allSpeakableShots
            : $allSpeakableShots->filter(
                fn (Shot $shot) => in_array((int) $shot->shot_number, $shotNumbers, true)
            )->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy có lời thoại/lời dẫn phù hợp.');
        }

        $defaultVoice = $this->resolveDefaultVoice($project->target_language ?: 'vi');
        if (!$defaultVoice) {
            throw new \RuntimeException('Hệ thống chưa có danh mục giọng đọc khả dụng.');
        }

        $quotaInfo = $this->aiQuotaService->ensureCanGenerateVoice($user, 1);
        $remainingChars = $quotaInfo['remaining'];
        $generatedAudios = [];
        $skippedDueToQuota = 0;

        foreach ($targets as $shot) {
            /** @var Shot $shot */
            $text = trim((string) $shot->dialogue_text);
            $charCount = mb_strlen($text, 'UTF-8');
            $sourceTextHash = hash('sha256', $text);

            [$voice, $speedRate] = $this->resolveShotVoiceAndSpeed($project, $shot, $defaultVoice);

            // Khi lồng tiếng hàng loạt (không chỉ định shot cụ thể), bỏ qua câu đã khớp hash + giọng + tốc độ
            if (empty($shotNumbers) && $shot->activeAudio) {
                $active = $shot->activeAudio;
                if (
                    $active->source_text_hash === $sourceTextHash
                    && (int) $active->tts_voice_id === (int) $voice->id
                    && $active->speed_rate === $speedRate
                ) {
                    continue;
                }
            }

            if ($charCount > $remainingChars) {
                $skippedDueToQuota++;
                continue;
            }

            $ttsResult = $this->elevenLabsService->synthesize(
                $voice->provider_voice_id,
                $text,
                $speedRate,
                $project->target_language ?: 'vi'
            );

            $stored = $this->storeAudioFile(
                $project,
                $shot,
                $ttsResult['audio_bytes'],
                $ttsResult['extension']
            );

            $previousAudio = $shot->activeAudio;

            $shotAudio = DB::transaction(function () use (
                $user,
                $project,
                $shot,
                $stored,
                $voice,
                $speedRate,
                $sourceTextHash,
                $charCount,
                $ttsResult
            ) {
                $audio = ShotAudio::create([
                    'shot_id' => $shot->id,
                    'audio_url' => $stored['url'],
                    'cloudinary_public_id' => $stored['public_id'],
                    'tts_voice_id' => $voice->id,
                    'speed_rate' => $speedRate,
                    'source_text_hash' => $sourceTextHash,
                    'char_count' => $charCount,
                    'audio_duration_seconds' => $ttsResult['duration_seconds'],
                    'ai_job_id' => null,
                ]);

                $shot->update([
                    'active_audio_id' => $audio->id,
                ]);

                $this->aiQuotaService->consumeVoiceChars(
                    $user,
                    $charCount,
                    $project->id,
                    "tts_shot_audio_{$audio->id}"
                );

                return $audio;
            });

            if ($previousAudio && $previousAudio->id !== $shotAudio->id) {
                if ($previousAudio->cloudinary_public_id && !str_starts_with($previousAudio->cloudinary_public_id, 'local:')) {
                    try {
                        $this->cloudinaryService->deleteAudio($previousAudio->cloudinary_public_id);
                    } catch (\Throwable) {
                        // Bỏ qua lỗi dọn file cũ để không làm gián đoạn luồng chính
                    }
                }
                $previousAudio->delete();
            }

            $remainingChars -= $charCount;
            $generatedAudios[] = $shotAudio->load('voice');
        }

        if (empty($generatedAudios) && $skippedDueToQuota > 0) {
            throw new \RuntimeException('Số ký tự còn lại trong chu kỳ không đủ để đọc các câu đã chọn.');
        }

        $storyboard->load([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets',
            'shots.activeImageVariant',
            'shots.activeAudio.voice',
        ]);

        return [
            'storyboard' => $storyboard,
            'audios' => collect($generatedAudios),
            'quota' => $this->aiQuotaService->formatVoiceQuotaSummary($user),
            'skipped_due_to_quota' => $skippedDueToQuota,
        ];
    }

    /**
     * @return array{0: TtsVoice, 1: string}
     */
    private function resolveShotVoiceAndSpeed(Project $project, Shot $shot, TtsVoice $fallbackVoice): array
    {
        if ($shot->dialogue_kind === 'narration') {
            $voice = $project->narrator_tts_voice_id
                ? TtsVoice::find($project->narrator_tts_voice_id)
                : null;
            $speed = $project->narrator_voice_speed ?: 'normal';

            return [$voice ?? $fallbackVoice, $speed];
        }

        $asset = null;
        if ($shot->speaker_asset_id) {
            $asset = $project->assets->firstWhere('id', $shot->speaker_asset_id);
        }

        if (!$asset && $shot->speaker_name) {
            $targetKey = mb_strtolower(trim($shot->speaker_name), 'UTF-8');
            $asset = $project->assets->first(
                fn (ProjectAsset $item) => $item->asset_type === 'character'
                    && mb_strtolower(trim($item->name), 'UTF-8') === $targetKey
            );
        }

        $voice = ($asset && $asset->tts_voice_id) ? TtsVoice::find($asset->tts_voice_id) : null;
        $speed = $asset?->voice_speed ?: 'normal';

        return [$voice ?? $fallbackVoice, $speed];
    }

    private function resolveDefaultVoice(string $targetLanguage): ?TtsVoice
    {
        return TtsVoice::query()
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN language = ? THEN 0 ELSE 1 END', [$targetLanguage])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    private function storeAudioFile(Project $project, Shot $shot, string $bytes, string $extension): array
    {
        if ($this->cloudinaryService->isConfigured()) {
            $tempPath = tempnam(sys_get_temp_dir(), 'tts_');
            if ($tempPath === false) {
                throw new \RuntimeException('Không thể tạo file tạm để tải âm thanh lên Cloudinary.');
            }

            $audioPath = $tempPath . '.' . $extension;
            @rename($tempPath, $audioPath);

            try {
                file_put_contents($audioPath, $bytes);

                return $this->cloudinaryService->uploadAudio(
                    $audioPath,
                    "storytoscene/projects/{$project->id}/audios"
                );
            } finally {
                if (file_exists($audioPath)) {
                    @unlink($audioPath);
                }
            }
        }

        $filename = sprintf('audios/project-%d/shot-%d-%s.%s', $project->id, $shot->id, Str::random(10), $extension);
        Storage::disk('public')->put($filename, $bytes);

        return [
            'url' => url(Storage::url($filename)),
            'public_id' => 'local:' . $filename,
        ];
    }

    private function authorizeProject(User $user, Project $project): void
    {
        if ((int) $project->user_id !== (int) $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        $this->authorizeProject($user, $project);

        if ((int) $episode->project_id !== (int) $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }
}

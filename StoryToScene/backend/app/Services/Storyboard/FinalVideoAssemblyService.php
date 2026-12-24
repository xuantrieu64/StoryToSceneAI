<?php

namespace App\Services\Storyboard;

use App\Exceptions\AiServiceUnavailableException;
use App\Jobs\ProcessFinalVideoExportJob;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditReservation;
use App\Models\Episode;
use App\Models\FinalVideoRender;
use App\Models\Project;
use App\Models\Shot;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\Ai\Json2VideoService;
use App\Services\Ai\PricingService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Billing\CreditWalletService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class FinalVideoAssemblyService
{
    public function __construct(
        private Json2VideoService $json2VideoService,
        private CloudinaryService $cloudinaryService,
        private CreditWalletService $creditWalletService,
        private ?ProviderGuardService $providerGuard = null,
        private ?PricingService $pricingService = null,
    ) {}

    /**
     * Liệt kê lịch sử xuất video hoàn chỉnh của 1 tập.
     *
     * @return Collection<int, FinalVideoRender>
     */
    public function listExports(User $user, Project $project, Episode $episode): Collection
    {
        $this->authorizeEpisode($user, $project, $episode);

        $storyboardId = $episode->storyboard()->value('id');
        if (! $storyboardId) {
            return collect();
        }

        return FinalVideoRender::query()
            ->where('storyboard_id', $storyboardId)
            ->orderByDesc('id')
            ->limit(10)
            ->get();
    }

    public function getExportStatus(User $user, Project $project, Episode $episode, FinalVideoRender $render): FinalVideoRender
    {
        $this->authorizeEpisode($user, $project, $episode);

        $storyboardId = $episode->storyboard()->value('id');
        if ((int) $render->storyboard_id !== (int) $storyboardId) {
            throw new AuthorizationException('Bản xuất video không thuộc tập kịch bản này.');
        }

        return $render;
    }

    /**
     * Tạo manifest JSON2Video ghép nối toàn bộ shot_video_variants / keyframes + voice + SRT và đưa vào Queue.
     *
     * @param  array{aspect?: string, resolution?: string, quality?: string, burn_subtitles?: bool}  $settings
     */
    public function dispatchExport(User $user, Project $project, Episode $episode, array $settings = []): FinalVideoRender
    {
        $this->authorizeEpisode($user, $project, $episode);

        if (! $this->json2VideoService->isConfigured()) {
            throw new RuntimeException('Chưa cấu hình JSON2VIDEO_API_KEY để ghép video hoàn chỉnh.');
        }

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.activeVideoVariant',
                'shots.activeImageVariant',
                'shots.activeAudio',
            ])
            ->first();

        if (! $storyboard || $storyboard->shots->isEmpty()) {
            throw new RuntimeException('Tập này chưa có bảng phân cảnh để xuất video.');
        }

        $activeRender = FinalVideoRender::query()
            ->where('storyboard_id', $storyboard->id)
            ->whereIn('render_status', ['PENDING', 'RENDERING'])
            ->latest('id')
            ->first();

        if ($activeRender) {
            return $activeRender;
        }

        $aspectRatio = trim((string) ($settings['aspect'] ?? $project->aspect_ratio ?: '16:9'));
        $resolution = trim((string) ($settings['resolution'] ?? '720p'));
        $qualityMap = [
            'draft' => 'low',
            'standard' => 'medium',
            'high' => 'high',
        ];
        $rawQuality = strtolower(trim((string) ($settings['quality'] ?? 'standard')));
        $json2VideoQuality = $qualityMap[$rawQuality] ?? 'medium';

        $built = $this->buildManifestAndSubtitles(
            $storyboard,
            $aspectRatio,
            $resolution,
            $json2VideoQuality
        );

        $burnSubtitles = (bool) ($settings['burn_subtitles'] ?? false);
        $srtUrl = $this->storeSrtSubtitleFile($project, $storyboard, $built['srt_content']);
        $moviePayload = $built['movie_payload'];
        if ($burnSubtitles && is_string($srtUrl) && trim($srtUrl) !== '' && trim($built['srt_content']) !== '') {
            $existingMovieElements = is_array($moviePayload['elements'] ?? null) ? $moviePayload['elements'] : [];
            $existingMovieElements[] = [
                'type' => 'subtitles',
                'captions' => $srtUrl,
                'settings' => [
                    'style' => 'classic',
                    'font-family' => 'Inter',
                    'font-size' => 42,
                    'word-color' => '#FFFFFF',
                    'line-color' => '#FACC15',
                ],
            ];
            $moviePayload['elements'] = $existingMovieElements;
        }

        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);

        $guard->ensureSystemEnabled();
        $assembleModel = $this->resolveAssembleModel();
        $guard->ensureCanRunModel($assembleModel);

        // Hiện giai đoạn test: ghép nối FinalVideoRender theo bảng giá `ai_models`
        $breakdown = $pricing->estimateBreakdown($assembleModel, $built['total_duration_seconds'], false);
        $creditsCost = (int) $breakdown['credits'];
        $providerCostVnd = (float) $breakdown['provider_cost_vnd'];

        $render = DB::transaction(function () use (
            $user,
            $project,
            $episode,
            $storyboard,
            $assembleModel,
            $aspectRatio,
            $resolution,
            $rawQuality,
            $burnSubtitles,
            $moviePayload,
            $built,
            $srtUrl,
            $creditsCost,
            $providerCostVnd
        ) {
            $aiJob = null;
            if ($creditsCost > 0) {
                $aiJob = AiJob::create([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'ai_model_id' => $assembleModel->id,
                    'job_type' => 'export_video',
                    'subject_type' => 'episode',
                    'subject_id' => $episode->id,
                    'status' => 'QUEUED',
                    'progress' => 0,
                    'payload_json' => [
                        'storyboard_id' => $storyboard->id,
                        'credits_cost' => $creditsCost,
                    ],
                ]);

                $this->creditWalletService->reserveCredits(
                    $user,
                    $aiJob->id,
                    $creditsCost,
                    AiModel::TASK_EXPORT,
                    "reserve_export_job_{$aiJob->id}"
                );
            }

            return FinalVideoRender::create([
                'user_id' => $user->id,
                'storyboard_id' => $storyboard->id,
                'ai_model_id' => $assembleModel->id,
                'manifest_json' => [
                    'ai_job_id' => $aiJob?->id,
                    'provider_cost_vnd' => $providerCostVnd,
                    'settings' => [
                        'aspect' => $aspectRatio,
                        'resolution' => $resolution,
                        'quality' => $rawQuality,
                        'burn_subtitles' => $burnSubtitles,
                    ],
                    'movie' => $moviePayload,
                    'stats' => $built['stats'],
                ],
                'render_status' => 'PENDING',
                'progress_percent' => 5,
                'srt_subtitle_url' => $srtUrl,
                'total_duration_seconds' => $built['total_duration_seconds'],
                'credits_consumed' => $creditsCost,
            ]);
        });

        ProcessFinalVideoExportJob::dispatch($render->id)->afterCommit();

        return $render;
    }

    public function processExportJob(FinalVideoRender $render): void
    {
        $render->loadMissing(['storyboard.episode.project', 'aiModel.provider', 'user']);
        $storyboard = $render->storyboard;
        $project = $storyboard?->episode?->project;
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $manifest = is_array($render->manifest_json) ? $render->manifest_json : [];
        $aiJobId = is_string($manifest['ai_job_id'] ?? null) ? $manifest['ai_job_id'] : null;
        $aiJob = $aiJobId !== null ? AiJob::find($aiJobId) : null;
        $reservation = $aiJobId !== null ? CreditReservation::where('ai_job_id', $aiJobId)->first() : null;
        $assembleModel = $render->aiModel ?? $this->resolveAssembleModel();

        if (! $storyboard || ! $project) {
            if ($reservation && $reservation->status === 'holding') {
                $this->creditWalletService->releaseCredits($reservation, AiModel::TASK_EXPORT);
            }
            $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => 'Không tìm thấy Storyboard/Dự án.', 'finished_at' => now()]);
            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => 'Không tìm thấy dữ liệu Storyboard/Dự án để ghép video.',
            ]);

            return;
        }

        $moviePayload = is_array($manifest['movie'] ?? null) ? $manifest['movie'] : [];

        if (empty($moviePayload['scenes'])) {
            if ($reservation && $reservation->status === 'holding') {
                $this->creditWalletService->releaseCredits($reservation, AiModel::TASK_EXPORT);
            }
            $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => 'Không có cảnh hợp lệ.', 'finished_at' => now()]);
            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => 'Không có cảnh hợp lệ (chưa có clip hoặc khung hình nào) để ghép.',
            ]);

            return;
        }

        try {
            $guard->ensureCanRunModel($assembleModel);
            $this->assertManifestUrlsPublic($moviePayload);

            $aiJob?->update(['status' => 'RUNNING', 'started_at' => now(), 'progress' => 15]);
            $render->update([
                'render_status' => 'RENDERING',
                'progress_percent' => 15,
                'error_message' => null,
            ]);

            $externalId = $this->json2VideoService->submitMovie($moviePayload);
            $render->update([
                'external_job_id' => $externalId,
                'progress_percent' => 20,
            ]);

            $movieStatus = $this->json2VideoService->pollMovieUntilDone(
                $externalId,
                function (int $progress) use ($render): void {
                    $render->update(['progress_percent' => min(95, max(20, $progress))]);
                }
            );

            $remoteUrl = (string) ($movieStatus['url'] ?? '');
            if ($remoteUrl === '') {
                throw new RuntimeException('JSON2Video hoàn tất ghép nhưng không trả về URL video.');
            }

            $bytes = $this->json2VideoService->downloadMovieBytes($remoteUrl);
            $stored = $this->storeFinalVideoFile($project, $storyboard, $bytes);

            $actualDuration = $movieStatus['duration'] !== null && $movieStatus['duration'] > 0
                ? $movieStatus['duration']
                : (float) $render->total_duration_seconds;

            $providerCostVnd = (float) ($manifest['provider_cost_vnd'] ?? 0);
            $creditsCharged = max(0, (int) $render->credits_consumed);

            DB::transaction(function () use ($render, $aiJob, $reservation, $stored, $actualDuration, $creditsCharged, $providerCostVnd, $project, $storyboard, $externalId, $assembleModel, $guard) {
                if ($reservation !== null && $creditsCharged > 0) {
                    $this->creditWalletService->commitCredits(
                        $reservation,
                        $creditsCharged,
                        AiModel::TASK_EXPORT,
                        $providerCostVnd,
                        "export_commit_{$aiJob->id}"
                    );
                }

                $render->update([
                    'render_status' => 'COMPLETED',
                    'progress_percent' => 100,
                    'final_video_url' => $stored['url'],
                    'total_duration_seconds' => $actualDuration,
                    'rendered_at' => now(),
                    'error_message' => null,
                ]);

                $aiJob?->update([
                    'status' => 'COMPLETED',
                    'progress' => 100,
                    'external_job_id' => $externalId,
                    'finished_at' => now(),
                ]);

                $guard->recordUsageSuccess([
                    'user_id' => $render->user_id,
                    'project_id' => $project->id,
                    'provider_id' => $assembleModel->provider_id,
                    'provider_name' => $assembleModel->provider?->provider_name ?? 'json2video',
                    'model_id' => $assembleModel->id,
                    'ai_job_id' => $aiJob?->id,
                    'task_type' => AiModel::TASK_EXPORT,
                    'credits_charged' => $creditsCharged,
                    'provider_cost_vnd' => $providerCostVnd,
                ]);

                if ($render->user_id !== null) {
                    DB::table('activity_logs')->insert([
                        'user_id' => $render->user_id,
                        'project_id' => $project->id,
                        'action' => 'EXPORT_FINAL_VIDEO',
                        'entity_name' => 'final_video_renders',
                        'entity_id' => (string) $render->id,
                        'meta_json' => json_encode([
                            'storyboard_id' => $storyboard->id,
                            'external_job_id' => $externalId,
                            'duration_seconds' => $actualDuration,
                            'credits_consumed' => $creditsCharged,
                        ]),
                        'created_at' => now(),
                    ]);
                }
            });
        } catch (AiServiceUnavailableException $e) {
            if ($reservation && $reservation->status === 'holding') {
                $this->creditWalletService->releaseCredits($reservation, AiModel::TASK_EXPORT);
            }
            $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => $e->getMessage(), 'finished_at' => now()]);
            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        } catch (\Throwable $e) {
            if ($reservation && $reservation->status === 'holding') {
                $this->creditWalletService->releaseCredits($reservation, AiModel::TASK_EXPORT);
            }
            $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => $e->getMessage(), 'finished_at' => now()]);
            $guard->recordUsageFailure([
                'user_id' => $render->user_id,
                'project_id' => $project->id,
                'provider_id' => $assembleModel->provider_id,
                'provider_name' => $assembleModel->provider?->provider_name ?? 'json2video',
                'model_id' => $assembleModel->id,
                'ai_job_id' => $aiJob?->id,
                'task_type' => AiModel::TASK_EXPORT,
                'error_message' => $e->getMessage(),
            ]);

            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * @return array{
     *   movie_payload: array<string, mixed>,
     *   srt_content: string,
     *   total_duration_seconds: float,
     *   stats: array<string, int>
     * }
     */
    private function buildManifestAndSubtitles(
        Storyboard $storyboard,
        string $aspectRatio,
        string $resolution,
        string $quality
    ): array {
        $canvas = $this->json2VideoService->resolveCanvas($aspectRatio, $resolution);
        $scenes = [];
        $srtBlocks = [];
        $srtIndex = 1;
        $cursorSeconds = 0.0;

        $hasAnyVisualAsset = $storyboard->shots->contains(
            fn (Shot $s) => $s->activeVideoVariant !== null || $s->activeImageVariant !== null
        );
        if (! $hasAnyVisualAsset) {
            throw new RuntimeException('Chưa có cú máy nào có video clip hoặc ảnh khung hình (Bước 6) để ghép xuất phim.');
        }

        $videoClipCount = 0;
        $imageFallbackCount = 0;
        $placeholderCount = 0;
        $audioCount = 0;
        $movieAudioElements = [];

        foreach ($storyboard->shots as $index => $shot) {
            /** @var Shot $shot */
            $videoVariant = $shot->activeVideoVariant;
            $imageVariant = $shot->activeImageVariant;
            $audio = $shot->activeAudio;

            $audioDuration = $audio !== null ? (float) $audio->audio_duration_seconds : 0.0;
            $shotDuration = max((float) $shot->duration_seconds, $audioDuration > 0 ? $audioDuration + 0.35 : 0.0, 2.0);
            $sceneDuration = round($shotDuration, 2);
            $transitionName = strtolower(trim((string) ($shot->transition ?? 'cut')));

            $elements = [];

            // Nếu có cả khung hình Bước 6 làm nền chống hụt hình khi audio dài hơn clip video AI
            if ($imageVariant !== null) {
                $elements[] = $this->json2VideoService->buildImageMotionElement(
                    $imageVariant->image_url,
                    (int) ceil($sceneDuration),
                    $shot->camera_movement,
                    (string) $shot->motion_prompt
                );
            }

            if ($videoVariant !== null) {
                $elements[] = [
                    'type' => 'video',
                    'src' => $videoVariant->video_url,
                    'resize' => 'cover',
                    'mute' => $audio !== null,
                    'duration' => -1,
                ];
                $videoClipCount++;
            } elseif ($imageVariant !== null) {
                $imageFallbackCount++;
            } else {
                // Cú máy chưa có clip hay khung hình Bước 6 -> tạo thẻ giữ chỗ nền tối để xuất đủ thời lượng toàn tập
                $placeholderText = 'Cú máy '.$shot->shot_number;
                $shortDesc = Str::limit(trim((string) $shot->description), 110);
                if ($shortDesc !== '') {
                    $placeholderText .= "\n".$shortDesc;
                }
                $elements[] = [
                    'type' => 'text',
                    'text' => $placeholderText,
                    'duration' => $sceneDuration,
                    'settings' => [
                        'font-family' => 'Inter',
                        'font-size' => '34px',
                        'font-weight' => '600',
                        'color' => '#F8FAFC',
                        'text-align' => 'center',
                    ],
                ];
                $placeholderCount++;
            }

            $voiceStartSeconds = $cursorSeconds;
            if ($audio !== null && trim((string) $audio->audio_url) !== '') {
                if (str_contains($transitionName, 'j-cut') && $index > 0) {
                    // J-cut: tiếng thoại/lời dẫn cảnh sau vang lên trước khi chuyển hình 0.5s
                    $voiceStartSeconds = max(0.0, round($cursorSeconds - 0.5, 2));
                    $movieAudioElements[] = [
                        'type' => 'audio',
                        'src' => $audio->audio_url,
                        'start' => $voiceStartSeconds,
                        'volume' => 1,
                    ];
                } elseif (str_contains($transitionName, 'l-cut')) {
                    // L-cut: đặt trên timeline toàn cục để giọng ngân mượt qua điểm cắt cảnh tiếp theo
                    $movieAudioElements[] = [
                        'type' => 'audio',
                        'src' => $audio->audio_url,
                        'start' => round($cursorSeconds, 2),
                        'volume' => 1,
                    ];
                } else {
                    $elements[] = [
                        'type' => 'audio',
                        'src' => $audio->audio_url,
                        'start' => 0,
                        'volume' => 1,
                    ];
                }
                $audioCount++;
            }

            $scenePayload = [
                'id' => 'shot-'.$shot->shot_number,
                'duration' => $sceneDuration,
                'elements' => $elements,
            ];
            if ($index > 0 && str_contains($transitionName, 'fade')) {
                $scenePayload['transition'] = [
                    'style' => 'fade',
                    'duration' => 0.4,
                ];
            }
            if ($videoVariant === null && $imageVariant === null) {
                $scenePayload['background-color'] = '#0F172A';
            }
            $scenes[] = $scenePayload;

            $dialogue = trim((string) $shot->dialogue_text);
            if ($dialogue !== '') {
                $startTime = $this->formatSrtTimestamp($voiceStartSeconds);
                $endTime = $this->formatSrtTimestamp($voiceStartSeconds + ($audioDuration > 0 ? $audioDuration : $sceneDuration));
                $speaker = trim((string) $shot->speaker_name);
                $lineText = ($speaker !== '' && $shot->dialogue_kind === 'dialogue')
                    ? "{$speaker}: {$dialogue}"
                    : $dialogue;
                $srtBlocks[] = "{$srtIndex}\n{$startTime} --> {$endTime}\n{$lineText}";
                $srtIndex++;
            }

            $cursorSeconds += $sceneDuration;
        }

        $moviePayload = array_merge($canvas, [
            'quality' => $quality,
            'scenes' => $scenes,
        ]);
        if (! empty($movieAudioElements)) {
            $moviePayload['elements'] = $movieAudioElements;
        }

        return [
            'movie_payload' => $moviePayload,
            'srt_content' => implode("\n\n", $srtBlocks).($srtBlocks ? "\n" : ''),
            'total_duration_seconds' => round($cursorSeconds, 2),
            'stats' => [
                'total_scenes' => count($scenes),
                'video_clips' => $videoClipCount,
                'image_fallbacks' => $imageFallbackCount,
                'placeholder_cards' => $placeholderCount,
                'audio_tracks' => $audioCount,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $moviePayload
     */
    private function assertManifestUrlsPublic(array $moviePayload): void
    {
        foreach ($moviePayload['elements'] ?? [] as $element) {
            foreach (['src', 'captions'] as $urlKey) {
                $url = $element[$urlKey] ?? null;
                if (is_string($url) && $url !== '') {
                    $this->json2VideoService->assertPublicAssetUrl($url);
                }
            }
        }

        foreach ($moviePayload['scenes'] ?? [] as $scene) {
            foreach ($scene['elements'] ?? [] as $element) {
                $src = $element['src'] ?? null;
                if (is_string($src) && $src !== '') {
                    $this->json2VideoService->assertPublicAssetUrl($src);
                }
            }
        }
    }

    private function formatSrtTimestamp(float $seconds): string
    {
        $totalMs = max(0, (int) round($seconds * 1000));
        $hours = intdiv($totalMs, 3600000);
        $minutes = intdiv($totalMs % 3600000, 60000);
        $secs = intdiv($totalMs % 60000, 1000);
        $ms = $totalMs % 1000;

        return sprintf('%02d:%02d:%02d,%03d', $hours, $minutes, $secs, $ms);
    }

    private function storeSrtSubtitleFile(Project $project, Storyboard $storyboard, string $content): ?string
    {
        if (trim($content) === '') {
            return null;
        }

        $relativePath = sprintf('subtitles/project-%d/storyboard-%d-%s.srt', $project->id, $storyboard->id, Str::random(8));
        Storage::disk('public')->put($relativePath, $content);

        return url(Storage::url($relativePath));
    }

    /**
     * @return array{url: string, public_id: string}
     */
    private function storeFinalVideoFile(Project $project, Storyboard $storyboard, string $bytes): array
    {
        if ($this->cloudinaryService->isConfigured()) {
            $tempPath = tempnam(sys_get_temp_dir(), 'final_vid_');
            if ($tempPath === false) {
                throw new RuntimeException('Không thể tạo file tạm để tải video thành phẩm lên Cloudinary.');
            }

            $videoPath = $tempPath.'.mp4';
            @rename($tempPath, $videoPath);

            try {
                file_put_contents($videoPath, $bytes);

                return $this->cloudinaryService->uploadVideo(
                    $videoPath,
                    "storytoscene/projects/{$project->id}/final"
                );
            } finally {
                if (file_exists($videoPath)) {
                    @unlink($videoPath);
                }
            }
        }

        $relativePath = sprintf('videos/project-%d/final-sb-%d-%s.mp4', $project->id, $storyboard->id, Str::random(10));
        Storage::disk('public')->put($relativePath, $bytes);

        return [
            'url' => url(Storage::url($relativePath)),
            'public_id' => 'local:'.$relativePath,
        ];
    }

    private function resolveAssembleModel(): AiModel
    {
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $configured = $guard->resolveTaskModel(AiModel::TASK_EXPORT, null, 'json2video');
        if ($configured !== null) {
            return $configured;
        }

        $provider = AiProvider::firstOrCreate(
            ['provider_name' => 'json2video'],
            ['is_active' => true]
        );

        return AiModel::firstOrCreate(
            [
                'provider_id' => $provider->id,
                'model_code' => 'json2video-assemble',
            ],
            [
                'display_name' => 'JSON2Video Ghép thành phẩm',
                'model_type' => 'assemble',
                'task_type' => AiModel::TASK_EXPORT,
                'driver_key' => 'json2video',
                'tier' => 'economy',
                'credits_per_unit' => 0,
                'pricing_unit' => 'per_job',
                'config_json' => ['is_free_test' => true, 'driver' => 'json2video_assemble'],
                'is_active' => true,
                'sort_order' => 10,
            ]
        );
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        if ((int) $project->user_id !== (int) $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        if ((int) $episode->project_id !== (int) $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }
}

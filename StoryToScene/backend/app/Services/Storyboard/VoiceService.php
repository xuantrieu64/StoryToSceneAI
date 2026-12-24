<?php

namespace App\Services\Storyboard;

use App\Exceptions\AiServiceUnavailableException;
use App\Exceptions\QuotaExceededException;
use App\Jobs\GenerateShotVoicesJob;
use App\Models\AiJob;
use App\Models\AiJobAttempt;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditReservation;
use App\Models\Episode;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Shot;
use App\Models\ShotAudio;
use App\Models\Storyboard;
use App\Models\TtsVoice;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\PricingService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Ai\ResonaService;
use App\Services\Billing\CreditWalletService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VoiceService
{
    /** Các voice_id mẫu cũ của ElevenLabs; giữ bản ghi DB để bảo toàn khóa ngoại, chỉ ẩn khi chuyển sang Resona. */
    private const LEGACY_ELEVENLABS_VOICE_IDS = [
        'N2lVS1w4EtoT3dr4eOWO',
        '21m00Tcm4TlvDq8ikWAM',
        'EXAVITQu4vr4xnSDxMaL',
        '9BWtsMINqrJLrRacOk9x',
        'XB0fDUnXU5powFXDhCwa',
        'pNInz6obpgDQGcFmaJgB',
        'ErXwobaYiN019PkySvjV',
        'TxGEqnHWrfWFTfGW9XjX',
        'VR6AewLTigWG4xSOukaG',
    ];

    public function __construct(
        private ResonaService $resonaService,
        private CloudinaryService $cloudinaryService,
        private AiQuotaService $aiQuotaService,
        private ?ProviderGuardService $providerGuard = null,
        private ?PricingService $pricingService = null,
        private ?CreditWalletService $creditWalletService = null,
    ) {}

    public function getWorkspaceData(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        $this->ensureResonaVoicesSynced();

        $targetLanguage = $project->target_language ?: 'vi';

        $voicesQuery = TtsVoice::query()->where('is_active', true);
        if ($this->resonaService->isConfigured()) {
            $voicesQuery->whereNotIn('provider_voice_id', self::LEGACY_ELEVENLABS_VOICE_IDS);
        }

        $voices = $voicesQuery
            ->orderByRaw('CASE WHEN language = ? THEN 0 ELSE 1 END', [$targetLanguage])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $activeVoiceIds = $voices->pluck('id')->map(fn ($id) => (int) $id)->all();

        $characters = $project->assets()
            ->where('asset_type', 'character')
            ->orderBy('id')
            ->get()
            ->map(function (ProjectAsset $asset) use ($activeVoiceIds) {
                $voiceId = $asset->tts_voice_id !== null ? (int) $asset->tts_voice_id : null;
                if ($voiceId !== null && ! in_array($voiceId, $activeVoiceIds, true)) {
                    $voiceId = null;
                }

                return [
                    'asset_id' => (string) $asset->id,
                    'name' => $asset->name,
                    'tts_voice_id' => $voiceId,
                    'voice_speed' => $asset->voice_speed ?: 'normal',
                ];
            })
            ->values();

        $narratorVoiceId = $project->narrator_tts_voice_id !== null ? (int) $project->narrator_tts_voice_id : null;
        if ($narratorVoiceId !== null && ! in_array($narratorVoiceId, $activeVoiceIds, true)) {
            $narratorVoiceId = null;
        }

        return [
            'voices' => $voices,
            'target_language' => $targetLanguage,
            'narrator' => [
                'tts_voice_id' => $narratorVoiceId,
                'voice_speed' => $project->narrator_voice_speed ?: 'normal',
            ],
            'characters' => $characters,
            'quota' => $this->aiQuotaService->formatVoiceQuotaSummary($user),
            'resona_configured' => $this->resonaService->isConfigured(),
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
            if (! empty($data['asset_id'])) {
                $asset = $project->assets()
                    ->where('id', (int) $data['asset_id'])
                    ->where('asset_type', 'character')
                    ->first();
            }

            $speakerName = trim((string) ($data['speaker_name'] ?? ''));
            if (! $asset && $speakerName !== '') {
                $characterAssets = $project->assets()->where('asset_type', 'character')->get();
                $asset = $this->matchCharacterAsset($characterAssets, $speakerName);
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

    /**
     * Pha 1: Kiểm tra quyền, danh sách câu thoại, chống bấm trùng, kiểm tra quota và đẩy Job lồng tiếng vào hàng đợi.
     */
    public function dispatchGenerateVoices(
        User $user,
        Project $project,
        Episode $episode,
        array $shotNumbers = []
    ): AiJob {
        $this->authorizeEpisode($user, $project, $episode);

        $this->ensureResonaVoicesSynced();

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.activeAudio',
            ])
            ->first();

        if (! $storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng lập bảng phân cảnh trước khi lồng tiếng.');
        }

        $allSpeakableShots = $storyboard->shots->filter(
            fn (Shot $shot) => trim((string) $shot->dialogue_text) !== ''
        )->values();

        if ($allSpeakableShots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có lời thoại hay lời dẫn để lồng tiếng.');
        }

        $normalizedShotNumbers = array_values(array_unique(array_map('intval', $shotNumbers)));

        $targets = empty($normalizedShotNumbers)
            ? $allSpeakableShots
            : $allSpeakableShots->filter(
                fn (Shot $shot) => in_array((int) $shot->shot_number, $normalizedShotNumbers, true)
            )->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy có lời thoại/lời dẫn phù hợp.');
        }

        $defaultVoice = $this->resolveDefaultVoice($project->target_language ?: 'vi');
        if (! $defaultVoice) {
            throw new \RuntimeException('Hệ thống chưa có danh mục giọng đọc khả dụng.');
        }

        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);
        $walletService = $this->creditWalletService ?? app(CreditWalletService::class);

        $guard->ensureSystemEnabled();

        return Cache::lock("dispatch:generate_voices:ep:{$episode->id}", 10)->block(5, function () use ($user, $project, $episode, $targets, $normalizedShotNumbers, $defaultVoice, $guard, $pricing, $walletService) {
            $activeJobs = AiJob::query()
                ->where('project_id', $project->id)
                ->where('job_type', 'generate_voices')
                ->where('subject_type', 'episode')
                ->where('subject_id', $episode->id)
                ->whereIn('status', ['QUEUED', 'RUNNING'])
                ->latest('created_at')
                ->get();

            $coveredShotNumbers = [];
            $coveringJob = null;
            foreach ($activeJobs as $job) {
                $jobShots = array_map('intval', (array) ($job->payload_json['shot_numbers'] ?? []));
                if (empty($jobShots)) {
                    return $job;
                }
                $coveredShotNumbers = array_merge($coveredShotNumbers, $jobShots);
                $coveringJob ??= $job;
            }
            $coveredShotNumbers = array_values(array_unique($coveredShotNumbers));

            $uncoveredTargets = $targets->filter(
                fn (Shot $s) => ! in_array((int) $s->shot_number, $coveredShotNumbers, true)
            )->values();

            if ($uncoveredTargets->isEmpty() && $coveringJob !== null) {
                return $coveringJob;
            }

            $model = $this->resolveResonaModel();
            $guard->ensureCanRunModel($model);
            $this->aiQuotaService->ensureCanGenerateVoice($user, 1);

            $project->loadMissing('assets');
            $shotCosts = [];
            $affordableShotNumbers = [];
            foreach ($uncoveredTargets as $shot) {
                $text = trim((string) $shot->dialogue_text);
                $hash = hash('sha256', $text);
                [$voice, $speedRate] = $this->resolveShotVoiceAndSpeed($project, $shot, $defaultVoice);

                if (empty($normalizedShotNumbers) && $shot->activeAudio) {
                    $active = $shot->activeAudio;
                    if (
                        $active->source_text_hash === $hash
                        && (int) $active->tts_voice_id === (int) $voice->id
                        && $active->speed_rate === $speedRate
                    ) {
                        $affordableShotNumbers[] = (int) $shot->shot_number;
                        $shotCosts[] = 0;

                        continue;
                    }
                }

                $affordableShotNumbers[] = (int) $shot->shot_number;
                $shotCosts[] = $pricing->estimateCredits($model, mb_strlen($text, 'UTF-8'));
            }

            $reservedCredits = 0;
            $targetShotNumbers = $affordableShotNumbers;
            if (array_sum($shotCosts) > 0) {
                $allowance = $walletService->calculateDynamicBatchAllowance($user, $shotCosts);
                if ($allowance['allowed_count'] <= 0) {
                    $firstCost = (int) collect($shotCosts)->first(fn ($c) => $c > 0, 1);
                    throw new QuotaExceededException(
                        "Không đủ Điểm sáng tạo để lồng tiếng (cần {$firstCost} Điểm, hiện còn {$allowance['available_credits']} Điểm). Vui lòng nâng cấp gói hoặc nạp thêm Credit."
                    );
                }
                $targetShotNumbers = array_slice($affordableShotNumbers, 0, $allowance['allowed_count']);
                $reservedCredits = (int) $allowance['required_credits'];
            }

            return DB::transaction(function () use ($user, $project, $episode, $model, $targetShotNumbers, $reservedCredits, $walletService) {
                $aiJob = AiJob::create([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'ai_model_id' => $model->id,
                    'job_type' => 'generate_voices',
                    'subject_type' => 'episode',
                    'subject_id' => $episode->id,
                    'status' => 'QUEUED',
                    'progress' => 0,
                    'payload_json' => [
                        'episode_id' => $episode->id,
                        'shot_numbers' => $targetShotNumbers,
                        'reserved_credits' => $reservedCredits,
                    ],
                ]);

                if ($reservedCredits > 0) {
                    $walletService->reserveCredits(
                        $user,
                        $aiJob->id,
                        $reservedCredits,
                        AiModel::TASK_TTS,
                        "reserve_tts_job_{$aiJob->id}"
                    );
                }

                GenerateShotVoicesJob::dispatch($aiJob->id)->afterCommit();

                return $aiJob;
            });
        });
    }

    /**
     * Pha 2: Thực thi tuần tự từng câu thoại trong Laravel Queue worker, ghi log attempt, cập nhật tiến độ và lưu DB.
     */
    public function processGenerateVoicesJob(AiJob $aiJob): void
    {
        $aiJob->update([
            'status' => 'RUNNING',
            'started_at' => $aiJob->started_at ?? now(),
            'error_message' => null,
        ]);

        $payload = is_array($aiJob->payload_json) ? $aiJob->payload_json : [];
        $episodeId = (int) ($payload['episode_id'] ?? $aiJob->subject_id);
        $shotNumbers = array_values(array_unique(array_map('intval', $payload['shot_numbers'] ?? [])));

        $user = User::findOrFail($aiJob->user_id);
        $project = Project::with('assets')->findOrFail($aiJob->project_id);
        $episode = Episode::findOrFail($episodeId);
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);
        $walletService = $this->creditWalletService ?? app(CreditWalletService::class);
        $reservation = CreditReservation::where('ai_job_id', $aiJob->id)->first();

        try {
            $this->ensureResonaVoicesSynced();

            /** @var Storyboard|null $storyboard */
            $storyboard = $episode->storyboard()
                ->with([
                    'shots' => fn ($q) => $q->orderBy('order_index'),
                    'shots.activeAudio',
                ])
                ->first();

            if (! $storyboard || $storyboard->shots->isEmpty()) {
                if ($reservation && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_TTS);
                }
                $aiJob->update([
                    'status' => 'FAILED',
                    'progress' => 100,
                    'error_message' => 'Tập này chưa có bảng phân cảnh trong hệ thống.',
                    'finished_at' => now(),
                ]);

                return;
            }

            $allSpeakableShots = $storyboard->shots->filter(
                fn (Shot $shot) => trim((string) $shot->dialogue_text) !== ''
            )->values();

            $targets = empty($shotNumbers)
                ? $allSpeakableShots
                : $allSpeakableShots->filter(
                    fn (Shot $shot) => in_array((int) $shot->shot_number, $shotNumbers, true)
                )->values();

            if ($targets->isEmpty()) {
                if ($reservation && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_TTS);
                }
                $aiJob->update([
                    'status' => 'COMPLETED',
                    'progress' => 100,
                    'result_json' => [
                        'generated_count' => 0,
                        'audio_ids' => [],
                        'failed_shots' => [],
                        'skipped_due_to_quota' => 0,
                        'skipped_up_to_date' => 0,
                    ],
                    'finished_at' => now(),
                ]);

                return;
            }

            $defaultVoice = $this->resolveDefaultVoice($project->target_language ?: 'vi');
            if (! $defaultVoice) {
                if ($reservation && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_TTS);
                }
                $aiJob->update([
                    'status' => 'FAILED',
                    'progress' => 100,
                    'error_message' => 'Hệ thống chưa có danh mục giọng đọc khả dụng.',
                    'finished_at' => now(),
                ]);

                return;
            }

            $ttsModel = $aiJob->model ?? $this->resolveResonaModel();
            $quotaInfo = $this->aiQuotaService->ensureCanGenerateVoice($user, 1);
            $remainingChars = $quotaInfo['remaining'];
            $providerId = $ttsModel->provider_id
                ?? AiProvider::firstOrCreate(['provider_name' => 'resona'], ['is_active' => true])->id;

            $totalTargets = $targets->count();
            $processedCount = 0;
            $generatedAudioIds = [];
            $failedShots = [];
            $skippedDueToQuota = 0;
            $skippedUpToDate = 0;
            $creditsCommitted = 0;
            $attemptNumber = (int) ($aiJob->attempts()->max('attempt_number') ?? 0);

            foreach ($targets as $shot) {
                /** @var Shot $shot */
                $existingAudio = ShotAudio::where('ai_job_id', $aiJob->id)
                    ->where('shot_id', $shot->id)
                    ->first();

                if ($existingAudio) {
                    $generatedAudioIds[] = $existingAudio->id;
                    $processedCount++;
                    $aiJob->update([
                        'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                    ]);

                    continue;
                }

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
                        $skippedUpToDate++;
                        $processedCount++;
                        $aiJob->update([
                            'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                        ]);

                        continue;
                    }
                }

                if ($charCount > $remainingChars) {
                    $skippedDueToQuota++;
                    $processedCount++;
                    $aiJob->update([
                        'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                    ]);

                    continue;
                }

                $breakdown = $pricing->estimateBreakdown($ttsModel, $charCount);
                $shotCredits = (int) $breakdown['credits'];
                $shotProviderCostVnd = (float) $breakdown['provider_cost_vnd'];

                $attemptNumber++;
                $startedAtHr = hrtime(true);

                try {
                    $guard->ensureCanRunModel($ttsModel);

                    if ($shotCredits > 0 && $reservation !== null) {
                        $reservation = $walletService->ensureActiveHoldingReservation(
                            $user,
                            $aiJob,
                            $reservation,
                            $shotCredits,
                            $shotCredits,
                            "tts_shot_{$shot->id}_att_{$attemptNumber}"
                        );
                    }

                    $ttsResult = $this->resonaService->synthesize(
                        $voice->provider_voice_id,
                        $text,
                        $project->target_language ?: 'vi',
                        $speedRate
                    );

                    $stored = $this->storeAudioFile(
                        $project,
                        $shot,
                        $ttsResult['audio_bytes'],
                        $ttsResult['extension']
                    );
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);

                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $providerId,
                        'response_code' => '200',
                        'error_message' => null,
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $previousAudio = $shot->activeAudio;

                    try {
                        $shotAudio = DB::transaction(function () use (
                            $aiJob,
                            $user,
                            $project,
                            $shot,
                            $stored,
                            $voice,
                            $speedRate,
                            $sourceTextHash,
                            $charCount,
                            $ttsResult,
                            $ttsModel,
                            $providerId,
                            $reservation,
                            $shotCredits,
                            $shotProviderCostVnd,
                            $walletService,
                            $guard
                        ) {
                            if ($reservation !== null && $shotCredits > 0) {
                                $walletService->commitCredits(
                                    $reservation,
                                    $shotCredits,
                                    AiModel::TASK_TTS,
                                    $shotProviderCostVnd,
                                    "tts_commit_{$aiJob->id}_shot_{$shot->id}"
                                );
                            }

                            $audio = ShotAudio::create([
                                'shot_id' => $shot->id,
                                'audio_url' => $stored['url'],
                                'cloudinary_public_id' => $stored['public_id'],
                                'tts_voice_id' => $voice->id,
                                'speed_rate' => $speedRate,
                                'source_text_hash' => $sourceTextHash,
                                'char_count' => $charCount,
                                'audio_duration_seconds' => $ttsResult['duration_seconds'],
                                'ai_job_id' => $aiJob->id,
                            ]);

                            $syncedDuration = min(
                                60.0,
                                max((float) $shot->duration_seconds, (float) ceil((float) $ttsResult['duration_seconds'] + 0.4))
                            );

                            $shot->update([
                                'active_audio_id' => $audio->id,
                                'duration_seconds' => $syncedDuration,
                            ]);

                            $this->aiQuotaService->consumeVoiceChars(
                                $user,
                                $charCount,
                                $project->id,
                                "tts_shot_audio_{$audio->id}",
                                $aiJob->id
                            );

                            $guard->recordUsageSuccess([
                                'user_id' => $user->id,
                                'project_id' => $project->id,
                                'provider_id' => $providerId,
                                'model_id' => $ttsModel->id,
                                'ai_job_id' => $aiJob->id,
                                'task_type' => AiModel::TASK_TTS,
                                'credits_charged' => $shotCredits,
                                'provider_cost_vnd' => $shotProviderCostVnd,
                            ]);

                            return $audio;
                        });
                    } catch (\Throwable $persistError) {
                        $this->cleanupStoredAudio($stored['public_id'] ?? null);
                        throw $persistError;
                    }

                    if ($previousAudio && $previousAudio->id !== $shotAudio->id) {
                        if ($previousAudio->cloudinary_public_id && ! str_starts_with($previousAudio->cloudinary_public_id, 'local:')) {
                            try {
                                $this->cloudinaryService->deleteAudio($previousAudio->cloudinary_public_id);
                            } catch (\Throwable) {
                                // Bỏ qua lỗi dọn file cũ để không làm gián đoạn luồng chính
                            }
                        }
                        $previousAudio->delete();
                    }

                    $remainingChars -= $charCount;
                    $creditsCommitted += $shotCredits;
                    $generatedAudioIds[] = $shotAudio->id;
                } catch (AiServiceUnavailableException $e) {
                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                    break;
                } catch (QuotaExceededException $e) {
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);
                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $providerId,
                        'response_code' => '403',
                        'error_message' => $e->getMessage(),
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $skippedDueToQuota++;
                } catch (\Throwable $e) {
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);
                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $providerId,
                        'response_code' => $this->extractErrorCode($e),
                        'error_message' => $e->getMessage(),
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $guard->recordUsageFailure([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'provider_id' => $providerId,
                        'model_id' => $ttsModel->id,
                        'ai_job_id' => $aiJob->id,
                        'task_type' => AiModel::TASK_TTS,
                        'error_message' => $e->getMessage(),
                    ]);

                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                }

                $processedCount++;
                $aiJob->update([
                    'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                ]);
            }

            $creditsRefunded = 0;
            if ($reservation !== null) {
                $freshReservation = $reservation->fresh();
                $creditsRefunded = (int) ($freshReservation?->held_amount ?? 0);
                if ($creditsRefunded > 0 || $freshReservation?->status === 'holding') {
                    $walletService->releaseCredits($freshReservation, AiModel::TASK_TTS);
                }
            }

            if (! empty($generatedAudioIds)) {
                $totalDuration = (float) $storyboard->shots()->sum('duration_seconds');
                $storyboard->update(['total_duration_seconds' => round($totalDuration, 2)]);
            }

            $allFailed = empty($generatedAudioIds) && ! empty($failedShots);
            $quotaExhaustedAll = empty($generatedAudioIds) && $skippedDueToQuota > 0 && $skippedUpToDate === 0;
            $isFailed = $allFailed || $quotaExhaustedAll;

            $errorMessage = null;
            if ($allFailed) {
                $errorMessage = $failedShots[0]['error'] ?? 'Không thể tạo giọng đọc bằng Resona.';
            } elseif ($quotaExhaustedAll) {
                $errorMessage = 'Số ký tự còn lại trong chu kỳ không đủ để đọc các câu đã chọn.';
            } elseif (! empty($failedShots)) {
                $errorMessage = $failedShots[0]['error'] ?? null;
            }

            $aiJob->update([
                'status' => $isFailed ? 'FAILED' : 'COMPLETED',
                'progress' => 100,
                'error_message' => $errorMessage,
                'result_json' => [
                    'generated_count' => count($generatedAudioIds),
                    'audio_ids' => $generatedAudioIds,
                    'failed_shots' => $failedShots,
                    'skipped_due_to_quota' => $skippedDueToQuota,
                    'skipped_up_to_date' => $skippedUpToDate,
                    'credits_committed' => $creditsCommitted,
                    'credits_refunded' => $creditsRefunded,
                ],
                'finished_at' => now(),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'GENERATE_SHOT_VOICES',
                'entity_name' => 'shot_audios',
                'entity_id' => (string) $storyboard->id,
                'meta_json' => json_encode([
                    'ai_job_id' => $aiJob->id,
                    'episode_id' => $episode->id,
                    'generated_count' => count($generatedAudioIds),
                    'failed_count' => count($failedShots),
                    'skipped_due_to_quota' => $skippedDueToQuota,
                    'credits_committed' => $creditsCommitted,
                ]),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            if ($reservation !== null) {
                $freshReservation = $reservation->fresh();
                if ($freshReservation && $freshReservation->status === 'holding') {
                    $walletService->releaseCredits($freshReservation, AiModel::TASK_TTS);
                }
            }

            throw $e;
        }
    }

    private function cleanupStoredAudio(?string $publicId): void
    {
        if (! is_string($publicId) || trim($publicId) === '') {
            return;
        }

        try {
            if (str_starts_with($publicId, 'local:')) {
                Storage::disk('public')->delete(substr($publicId, strlen('local:')));
            } elseif (str_starts_with($publicId, 'local/')) {
                Storage::disk('public')->delete(substr($publicId, strlen('local/')));
            } else {
                $this->cloudinaryService->deleteAudio($publicId);
            }
        } catch (\Throwable) {
            // Bỏ qua lỗi dọn file mồ côi để không che khuất lỗi gốc
        }
    }

    private function resolveResonaModel(): AiModel
    {
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $configured = $guard->resolveTaskModel(AiModel::TASK_TTS, null, 'resona');
        if ($configured !== null) {
            return $configured;
        }

        $provider = AiProvider::firstOrCreate(
            ['provider_name' => 'resona'],
            ['is_active' => true]
        );

        return AiModel::firstOrCreate(
            [
                'provider_id' => $provider->id,
                'model_code' => 'resona-tts-v2',
            ],
            [
                'display_name' => 'Resona TTS v2',
                'model_type' => 'tts',
                'task_type' => AiModel::TASK_TTS,
                'driver_key' => 'resona',
                'tier' => null,
                'credits_per_unit' => 1,
                'pricing_unit' => 'per_1k_chars',
                'is_active' => true,
            ]
        );
    }

    private function extractErrorCode(\Throwable $e): string
    {
        if (preg_match('/\((\d{3})\)/', $e->getMessage(), $matches)) {
            return $matches[1];
        }

        return '500';
    }

    /**
     * Đồng bộ danh sách giọng đọc từ Resona API v2 về bảng `tts_voices` (không xóa bản ghi cũ để giữ toàn vẹn khóa ngoại).
     */
    private function ensureResonaVoicesSynced(): void
    {
        if (! $this->resonaService->isConfigured()) {
            return;
        }

        $hasActiveResonaVoice = TtsVoice::query()
            ->where('is_active', true)
            ->whereNotIn('provider_voice_id', self::LEGACY_ELEVENLABS_VOICE_IDS)
            ->exists();

        if ($hasActiveResonaVoice) {
            return;
        }

        try {
            $remoteVoices = $this->resonaService->listVoices(100);
            if (empty($remoteVoices)) {
                return;
            }

            DB::transaction(function () use ($remoteVoices) {
                TtsVoice::query()
                    ->whereIn('provider_voice_id', self::LEGACY_ELEVENLABS_VOICE_IDS)
                    ->update(['is_active' => false]);

                foreach ($remoteVoices as $index => $remote) {
                    $voiceId = trim((string) ($remote['voice_id'] ?? ''));
                    if ($voiceId === '') {
                        continue;
                    }

                    $name = trim((string) ($remote['name'] ?? $voiceId));
                    $accent = trim((string) ($remote['accent'] ?? ''));
                    $label = $accent !== '' ? "{$name} ({$accent})" : $name;

                    $gender = in_array($remote['gender'] ?? '', ['male', 'female', 'neutral'], true)
                        ? (string) $remote['gender']
                        : null;

                    $language = $this->inferResonaLanguage($remote);
                    $previewUrl = is_string($remote['preview_url'] ?? null) && trim($remote['preview_url']) !== ''
                        ? mb_substr(trim($remote['preview_url']), 0, 500)
                        : null;

                    TtsVoice::updateOrCreate(
                        ['provider_voice_id' => mb_substr($voiceId, 0, 100)],
                        [
                            'label' => mb_substr($label, 0, 100),
                            'gender' => $gender,
                            'language' => $language,
                            'preview_url' => $previewUrl,
                            'sort_order' => $index + 1,
                            'is_active' => true,
                        ]
                    );
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Không thể đồng bộ danh sách giọng từ Resona API v2.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function inferResonaLanguage(array $remote): string
    {
        $haystack = mb_strtolower(
            implode(' ', array_filter([
                (string) ($remote['accent'] ?? ''),
                (string) ($remote['name'] ?? ''),
                is_array($remote['tags'] ?? null) ? implode(' ', $remote['tags']) : '',
            ])),
            'UTF-8'
        );

        foreach (['vietnam', 'vietnamese', 'tiếng việt', 'hà nội', 'sài gòn', 'miền bắc', 'miền nam', 'miền trung'] as $kw) {
            if (str_contains($haystack, $kw)) {
                return 'vi';
            }
        }

        if (str_contains($haystack, 'american') || str_contains($haystack, 'british') || str_contains($haystack, 'english')) {
            return 'en';
        }

        return (string) config('services.resona.default_language', 'vi');
    }

    /**
     * Khớp nhân vật theo 3 tầng: chính xác -> bỏ chú thích trong ngoặc -> chuỗi con.
     *
     * @param  Collection<int, ProjectAsset>  $assets
     */
    private function matchCharacterAsset($assets, string $speakerName): ?ProjectAsset
    {
        $targetKey = mb_strtolower(trim($speakerName), 'UTF-8');
        if ($targetKey === '') {
            return null;
        }

        $characters = $assets->filter(fn (ProjectAsset $item) => $item->asset_type === 'character');

        $exact = $characters->first(
            fn (ProjectAsset $item) => mb_strtolower(trim($item->name), 'UTF-8') === $targetKey
        );
        if ($exact) {
            return $exact;
        }

        $stripped = trim((string) preg_replace('/\s*\(.*?\)\s*/u', '', $targetKey));
        if ($stripped !== '') {
            $strippedMatch = $characters->first(
                fn (ProjectAsset $item) => mb_strtolower(trim($item->name), 'UTF-8') === $stripped
            );
            if ($strippedMatch) {
                return $strippedMatch;
            }
        }

        return $characters->first(function (ProjectAsset $item) use ($targetKey) {
            $candidateName = mb_strtolower(trim($item->name), 'UTF-8');

            return $candidateName !== ''
                && (str_contains($targetKey, $candidateName) || str_contains($candidateName, $targetKey));
        });
    }

    /**
     * @return array{0: TtsVoice, 1: string}
     */
    private function resolveShotVoiceAndSpeed(Project $project, Shot $shot, TtsVoice $fallbackVoice): array
    {
        if ($shot->dialogue_kind === 'narration') {
            $voice = $project->narrator_tts_voice_id
                ? TtsVoice::where('id', $project->narrator_tts_voice_id)->where('is_active', true)->first()
                : null;
            $speed = $project->narrator_voice_speed ?: 'normal';

            return [$voice ?? $fallbackVoice, $speed];
        }

        $asset = null;
        if ($shot->speaker_asset_id) {
            $asset = $project->assets->firstWhere('id', $shot->speaker_asset_id);
        }

        if (! $asset && $shot->speaker_name) {
            $asset = $this->matchCharacterAsset($project->assets, (string) $shot->speaker_name);
        }

        $voice = ($asset && $asset->tts_voice_id)
            ? TtsVoice::where('id', $asset->tts_voice_id)->where('is_active', true)->first()
            : null;
        $speed = $asset?->voice_speed ?: 'normal';

        return [$voice ?? $fallbackVoice, $speed];
    }

    private function resolveDefaultVoice(string $targetLanguage): ?TtsVoice
    {
        $query = TtsVoice::query()->where('is_active', true);
        if ($this->resonaService->isConfigured()) {
            $query->whereNotIn('provider_voice_id', self::LEGACY_ELEVENLABS_VOICE_IDS);
        }

        return $query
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

            $audioPath = $tempPath.'.'.$extension;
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
            'public_id' => 'local:'.$filename,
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

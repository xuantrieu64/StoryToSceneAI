<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\CreditReservation;
use App\Services\Billing\CreditWalletService;
use App\Services\Storyboard\FrameService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateShotFramesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly string $aiJobId) {}

    public function handle(FrameService $frameService): void
    {
        $aiJob = AiJob::with('model')->find($this->aiJobId);
        if (! $aiJob || in_array($aiJob->status, ['COMPLETED', 'FAILED'], true)) {
            return;
        }

        $frameService->processGenerateFramesJob($aiJob);
    }

    public function failed(Throwable $e): void
    {
        Log::error('GenerateShotFramesJob thất bại.', [
            'ai_job_id' => $this->aiJobId,
            'error' => $e->getMessage(),
        ]);

        $reservation = CreditReservation::where('ai_job_id', $this->aiJobId)->first();
        if ($reservation && $reservation->status === 'holding') {
            try {
                app(CreditWalletService::class)->releaseCredits($reservation, AiModel::TASK_FRAME);
            } catch (Throwable $releaseError) {
                Log::error('Không thể hoàn trả Điểm đặt cọc khi job khung hình thất bại.', [
                    'ai_job_id' => $this->aiJobId,
                    'error' => $releaseError->getMessage(),
                ]);
            }
        }

        $aiJob = AiJob::find($this->aiJobId);
        if (! $aiJob || in_array($aiJob->status, ['COMPLETED', 'FAILED'], true)) {
            return;
        }

        $aiJob->update([
            'status' => 'FAILED',
            'progress' => 100,
            'error_message' => $e->getMessage(),
            'finished_at' => now(),
        ]);
    }
}

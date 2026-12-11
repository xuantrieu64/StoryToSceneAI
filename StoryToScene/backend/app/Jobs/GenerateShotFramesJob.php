<?php

namespace App\Jobs;

use App\Models\AiJob;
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

    public function __construct(public readonly string $aiJobId)
    {
    }

    public function handle(FrameService $frameService): void
    {
        $aiJob = AiJob::with('model')->find($this->aiJobId);
        if (!$aiJob || in_array($aiJob->status, ['COMPLETED', 'FAILED'], true)) {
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

        $aiJob = AiJob::find($this->aiJobId);
        if (!$aiJob || in_array($aiJob->status, ['COMPLETED', 'FAILED'], true)) {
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

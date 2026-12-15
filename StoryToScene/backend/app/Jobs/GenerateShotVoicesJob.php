<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Services\Storyboard\VoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateShotVoicesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly string $aiJobId)
    {
    }

    public function handle(VoiceService $voiceService): void
    {
        $aiJob = AiJob::with('model')->find($this->aiJobId);
        if (!$aiJob || in_array($aiJob->status, ['COMPLETED', 'FAILED'], true)) {
            return;
        }

        $voiceService->processGenerateVoicesJob($aiJob);
    }

    public function failed(Throwable $e): void
    {
        Log::error('GenerateShotVoicesJob thất bại.', [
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

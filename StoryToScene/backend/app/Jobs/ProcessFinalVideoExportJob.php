<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\CreditReservation;
use App\Models\FinalVideoRender;
use App\Services\Billing\CreditWalletService;
use App\Services\Storyboard\FinalVideoAssemblyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessFinalVideoExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $finalVideoRenderId) {}

    public function handle(FinalVideoAssemblyService $assemblyService): void
    {
        $render = FinalVideoRender::find($this->finalVideoRenderId);
        if (! $render || in_array($render->render_status, ['COMPLETED', 'FAILED'], true)) {
            return;
        }

        $assemblyService->processExportJob($render);
    }

    public function failed(Throwable $e): void
    {
        Log::error('ProcessFinalVideoExportJob thất bại.', [
            'render_id' => $this->finalVideoRenderId,
            'error' => $e->getMessage(),
        ]);

        $render = FinalVideoRender::find($this->finalVideoRenderId);
        if ($render && ! in_array($render->render_status, ['COMPLETED', 'FAILED'], true)) {
            $aiJobId = is_array($render->manifest_json) ? ($render->manifest_json['ai_job_id'] ?? null) : null;
            if (is_string($aiJobId) && $aiJobId !== '') {
                $reservation = CreditReservation::where('ai_job_id', $aiJobId)->first();
                if ($reservation && $reservation->status === 'holding') {
                    try {
                        app(CreditWalletService::class)->releaseCredits($reservation, AiModel::TASK_EXPORT);
                    } catch (Throwable) {
                        // Bỏ qua lỗi hoàn điểm khi job lỗi
                    }
                }
                AiJob::where('id', $aiJobId)->update([
                    'status' => 'FAILED',
                    'progress' => 100,
                    'error_message' => $e->getMessage(),
                    'finished_at' => now(),
                ]);
            }

            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => $e->getMessage(),
            ]);
        }
    }
}

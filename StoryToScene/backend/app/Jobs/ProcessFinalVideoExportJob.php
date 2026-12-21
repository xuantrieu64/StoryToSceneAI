<?php

namespace App\Jobs;

use App\Models\FinalVideoRender;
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
            $render->update([
                'render_status' => 'FAILED',
                'progress_percent' => 100,
                'error_message' => $e->getMessage(),
            ]);
        }
    }
}

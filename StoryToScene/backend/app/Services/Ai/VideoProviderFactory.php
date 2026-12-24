<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Services\Ai\Contracts\VideoProviderDriverInterface;
use RuntimeException;

class VideoProviderFactory
{
    public function __construct(
        private Json2VideoService $json2VideoService,
        private HuggingFaceWanService $huggingFaceWanService,
        private HeyGenService $heyGenService,
        private ?KieService $kieService = null,
    ) {}

    public function resolveDriver(AiModel $model): VideoProviderDriverInterface
    {
        $driverKey = strtolower(trim((string) ($model->config_json['driver'] ?? '')));
        $providerName = strtolower(trim((string) ($model->provider?->provider_name ?? '')));
        $modelCode = strtolower(trim((string) $model->model_code));

        return match (true) {
            $driverKey === 'json2video_motion',
            $providerName === 'json2video',
            str_contains($modelCode, 'json2video') => $this->json2VideoService,

            $driverKey === 'kie_omni',
            $providerName === 'kie',
            str_contains($modelCode, 'kie-'),
            str_contains($modelCode, 'gemini-omni') => $this->kieService ?? app(KieService::class),

            $driverKey === 'huggingface_wan',
            $providerName === 'huggingface',
            str_contains($modelCode, 'wan-') => $this->huggingFaceWanService,

            $driverKey === 'heygen',
            $providerName === 'heygen',
            str_contains($modelCode, 'heygen') => $this->heyGenService,

            default => throw new RuntimeException("Model video '{$model->model_code}' chưa được ánh xạ driver xử lý."),
        };
    }
}

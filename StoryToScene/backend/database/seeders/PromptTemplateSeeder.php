<?php

namespace Database\Seeders;

use App\Models\PromptTemplate;
use App\Services\Ai\PromptTemplateService;
use Illuminate\Database\Seeder;

class PromptTemplateSeeder extends Seeder
{
    /**
     * Seed các mẫu prompt chuẩn hóa trong bảng `prompt_templates` (thay thế prompt dữ liệu cứng).
     */
    public function run(): void
    {
        $service = app(PromptTemplateService::class);

        foreach (PromptTemplateService::defaults() as $code => $template) {
            PromptTemplate::updateOrCreate(
                [
                    'template_code' => $code,
                    'version' => 1,
                ],
                [
                    'system_prompt' => $template['system_prompt'],
                    'user_prompt_template' => $template['user_prompt_template'],
                    'is_active' => true,
                ]
            );

            $service->forgetCache($code);
        }
    }
}

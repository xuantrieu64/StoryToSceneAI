<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $existing = SystemSetting::query()->orderBy('id')->first();

        if ($existing === null) {
            SystemSetting::create([
                'app_ai_enabled' => true,
                'maintenance_message' => null,
                'credit_face_value_vnd' => 10.00,
                'default_margin_pct' => 0.1000,
            ]);
        }
    }
}

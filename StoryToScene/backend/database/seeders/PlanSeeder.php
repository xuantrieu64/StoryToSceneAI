<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            [
                'code' => 'free',
                'name' => 'Miễn phí',
                'price_vnd' => 0,
                'duration_days' => 0,
                'max_active_projects' => 1,
                'max_story_words' => 10000,
                'max_script_chars' => 50000,
                'daily_ai_chats_limit' => 10,
                'daily_std_images_limit' => 5,
                'daily_prem_images_limit' => 0,
                'voice_chars_per_cycle' => 0,
                'is_active' => true,
            ],
            [
                'code' => 'basic',
                'name' => 'Basic',
                'price_vnd' => 99000,
                'duration_days' => 30,
                'max_active_projects' => 3,
                'max_story_words' => 20000,
                'max_script_chars' => 50000,
                'daily_ai_chats_limit' => 30,
                'daily_std_images_limit' => 20,
                'daily_prem_images_limit' => 10,
                'voice_chars_per_cycle' => 50000,
                'is_active' => true,
            ],
            [
                'code' => 'pro',
                'name' => 'Pro',
                'price_vnd' => 199000,
                'duration_days' => 30,
                'max_active_projects' => 10,
                'max_story_words' => 50000,
                'max_script_chars' => 50000,
                'daily_ai_chats_limit' => 100,
                'daily_std_images_limit' => 50,
                'daily_prem_images_limit' => 25,
                'voice_chars_per_cycle' => 120000,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(
                ['code' => $plan['code']],
                $plan
            );
        }
    }
}

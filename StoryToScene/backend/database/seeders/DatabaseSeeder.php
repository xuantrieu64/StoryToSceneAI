<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            SystemSettingSeeder::class,
            PlanSeeder::class,
            CreditPackageSeeder::class,
            TtsVoiceSeeder::class,
            AiCatalogSeeder::class,
            StyleCatalogSeeder::class,
            AnKheTraVangStyleSeeder::class,
            PromptTemplateSeeder::class,
        ]);

        $this->call(BlogSeeder::class);
    }
}

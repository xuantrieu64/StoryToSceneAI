<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    private array $expectedColumns = [
        'users' => 18,
        'email_otps' => 12,
        'refresh_tokens' => 10,
        'plans' => 13,
        'user_subscriptions' => 10,
        'user_quotas' => 10,
        'credit_packages' => 9,
        'credit_purchases' => 9,
        'credit_wallets' => 6,
        'credit_reservations' => 8,
        'credit_transactions' => 10,
        'genres' => 3,
        'visual_styles' => 4,
        'storytelling_styles' => 4,
        'projects' => 15,
        'project_contexts' => 11,
        'story_sources' => 6,
        'chapters' => 8,
        'events' => 6,
        'ai_conversations' => 4,
        'ai_messages' => 6,
        'story_outlines' => 6,
        'adaptation_strategies' => 6,
        'scripts' => 10,
        'script_versions' => 7,
        'scenes' => 5,
        'script_actions' => 4,
        'script_dialogues' => 5,
        'characters' => 10,
        'character_images' => 5,
        'locations' => 6,
        'props' => 5,
        'storyboards' => 10,
        'shots' => 17,
        'shot_image_variants' => 7,
        'shot_audio_lines' => 9,
        'shot_video_variants' => 7,
        'final_video_renders' => 8,
        'ai_providers' => 3,
        'ai_models' => 4,
        'ai_jobs' => 9,
        'ai_job_attempts' => 8,
        'prompt_templates' => 5,
        'notifications' => 6,
        'activity_logs' => 7,
        'system_error_logs' => 4,
    ];

    public function test_business_schema_has_exact_table_and_column_counts(): void
    {
        $this->assertSame('sqlsrv', config('database.default'), 'Schema tests must run on SQL Server.');

        $this->assertCount(46, $this->expectedColumns);
        $this->assertSame(355, array_sum($this->expectedColumns));

        foreach ($this->expectedColumns as $table => $expectedCount) {
            $actualCount = (int) DB::table('INFORMATION_SCHEMA.COLUMNS')
                ->where('TABLE_SCHEMA', 'dbo')
                ->where('TABLE_NAME', $table)
                ->count();

            $this->assertSame($expectedCount, $actualCount, "Unexpected column count for {$table}");
        }
    }

    public function test_business_schema_has_expected_foreign_keys_and_no_cascade(): void
    {
        $this->assertSame('sqlsrv', config('database.default'), 'Schema tests must run on SQL Server.');

        $fkCount = (int) DB::table('sys.foreign_keys')
            ->join('sys.tables', 'sys.foreign_keys.parent_object_id', '=', 'sys.tables.object_id')
            ->whereIn('sys.tables.name', array_keys($this->expectedColumns))
            ->count();

        $this->assertSame(55, $fkCount);

        $cascadeCount = (int) DB::table('sys.foreign_keys')
            ->where(function ($query) {
                $query->where('delete_referential_action', '!=', 0)
                    ->orWhere('update_referential_action', '!=', 0);
            })
            ->count();

        $this->assertSame(0, $cascadeCount);
    }

    public function test_nullable_unique_indexes_are_filtered(): void
    {
        $this->assertSame('sqlsrv', config('database.default'), 'Schema tests must run on SQL Server.');

        $indexes = [
            'users' => 'users_google_id_unique',
            'user_subscriptions' => 'user_subscriptions_transaction_code_unique',
            'credit_purchases' => 'credit_purchases_transaction_code_unique',
        ];

        foreach ($indexes as $table => $index) {
            $hasFilter = (int) DB::selectOne(
                'SELECT CAST(has_filter AS int) AS has_filter FROM sys.indexes i
                 JOIN sys.tables t ON t.object_id = i.object_id
                 WHERE t.name = ? AND i.name = ?',
                [$table, $index]
            )->has_filter;

            $this->assertSame(1, $hasFilter);
        }
    }
}

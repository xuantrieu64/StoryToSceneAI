<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    private array $expectedColumns = [
        'users' => 18,
        'email_otps' => 12,
        'refresh_tokens' => 12,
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
        $this->assertSame('mysql', config('database.default'), 'Schema tests must run on MySQL.');

        $this->assertCount(46, $this->expectedColumns);
        $this->assertSame(357, array_sum($this->expectedColumns));

        foreach ($this->expectedColumns as $table => $expectedCount) {
            $actualCount = (int) DB::table('information_schema.columns')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', $table)
                ->count();

            $this->assertSame($expectedCount, $actualCount, "Unexpected column count for {$table}");
        }
    }

    public function test_business_schema_has_expected_foreign_keys_and_no_cascade(): void
    {
        $this->assertSame('mysql', config('database.default'), 'Schema tests must run on MySQL.');

        $fkCount = (int) DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('constraint_type', 'FOREIGN KEY')
            ->whereIn('table_name', array_keys($this->expectedColumns))
            ->count();

        $this->assertSame(56, $fkCount);

        $cascadeCount = (int) DB::table('information_schema.referential_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->whereIn('table_name', array_keys($this->expectedColumns))
            ->where(function ($query) {
                $query->whereNotIn('delete_rule', ['RESTRICT', 'NO ACTION'])
                    ->orWhereNotIn('update_rule', ['RESTRICT', 'NO ACTION']);
            })
            ->count();

        $this->assertSame(0, $cascadeCount);
    }

    public function test_nullable_columns_have_unique_indexes(): void
    {
        $this->assertSame('mysql', config('database.default'), 'Schema tests must run on MySQL.');

        $indexes = [
            'users' => ['google_id', 'users_google_id_unique'],
            'user_subscriptions' => ['transaction_code', 'user_subscriptions_transaction_code_unique'],
            'credit_purchases' => ['transaction_code', 'credit_purchases_transaction_code_unique'],
        ];

        foreach ($indexes as $table => [$column, $index]) {
            $uniqueIndex = DB::selectOne(
                'SELECT NON_UNIQUE AS non_unique FROM information_schema.statistics
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [DB::getDatabaseName(), $table, $index]
            );

            $this->assertNotNull($uniqueIndex, "Missing unique index {$index}");
            $this->assertSame(0, (int) $uniqueIndex->non_unique, "Index {$index} is not unique");

            $columnMetadata = DB::selectOne(
                'SELECT IS_NULLABLE AS is_nullable FROM information_schema.columns
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [DB::getDatabaseName(), $table, $column]
            );

            $this->assertNotNull($columnMetadata, "Missing column {$table}.{$column}");
            $this->assertSame('YES', $columnMetadata->is_nullable, "{$table}.{$column} must remain nullable");
        }
    }
}

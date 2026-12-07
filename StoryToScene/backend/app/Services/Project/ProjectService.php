<?php

namespace App\Services\Project;

use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectContext;
use App\Models\User;
use App\Models\UserQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    private const CONTEXT_KEYS = [
        'era', 'place', 'people', 'costume', 'architecture',
        'signage_text', 'life_details', 'negative_prompt',
    ];

    /** Alias FE camelCase → cột DB (để tương thích UI hiện tại) */
    private const CONTEXT_ALIASES = [
        'location'   => 'place',
        'signage'    => 'signage_text',
        'dailyLife'  => 'life_details',
        'forbidden'  => 'negative_prompt',
    ];

    /**
     * @param  array{q?: string, status?: string, per_page?: int}  $filters
     * @return array{projects: \Illuminate\Contracts\Pagination\LengthAwarePaginator, quota: array}
     */
    public function listForUser(User $user, array $filters = []): array
    {
        $quota = $this->ensureQuota($user);
        $plan  = $quota->currentPlan()->firstOrFail();

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);

        $projects = $user->projects()
            ->with([
                'visualStyle:id,name,sample_image_url,description',
                'storytellingStyle:id,name,sample_image_url,description',
                'projectContext',
            ])
            ->when($filters['q'] ?? null,
                fn ($q, $v) => $q->where('title', 'like', "%{$v}%"))
            ->when($filters['status'] ?? null,
                fn ($q, $v) => $q->where('status', $v))
            ->latest('updated_at')
            ->paginate($perPage);

        $totalCount = $user->projects()->where('status', '!=', 'archived')->count();

        return [
            'projects' => $projects,
            'quota'    => [
                'plan_code'                 => $plan->code,
                'plan_name'                 => $plan->name,
                'max_active_projects'       => $plan->max_active_projects,
                'used_active_projects'      => $totalCount,
                'remaining_active_projects' => $plan->max_active_projects === null
                    ? null
                    : max(0, $plan->max_active_projects - $totalCount),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Project
    {
        return DB::transaction(function () use ($user, $data): Project {
            // 1. Lock user row để tránh 2 request đồng thời vượt quota
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Check quota
            $quota = $this->ensureQuota($lockedUser, lock: true);
            $plan  = $quota->currentPlan()->firstOrFail();

            $projectCount = $lockedUser->projects()->where('status', '!=', 'archived')->count();
            if ($plan->max_active_projects !== null
                && $projectCount >= $plan->max_active_projects) {
                throw ValidationException::withMessages([
                    'project' => sprintf(
                        'Gói %s cho phép tối đa %d dự án. Vui lòng nâng cấp hoặc xoá bớt.',
                        $plan->name,
                        $plan->max_active_projects,
                    ),
                ]);
            }

            // 3. Create the project with the required catalog styles from the request.
            $project = $lockedUser->projects()->create([
                'project_type'          => $data['project_type'],
                'title'                 => trim($data['title']),
                'genre'                 => trim($data['genre']),
                'visual_style_id'       => $data['visual_style_id'],
                'storytelling_style_id' => $data['storytelling_style_id'],
                'target_language'       => $data['target_language'],
                'aspect_ratio'          => $data['aspect_ratio'],
                'status'                => 'draft',
            ]);

            $storyText = $data['original_story_text'] ?? null;
            if (is_string($storyText) && trim($storyText) !== '') {
                $wordCount = $this->wordCount($storyText);
                $project->storySource()->create([
                    'source_type' => 'paste',
                    'raw_content' => $storyText,
                    'word_count' => $wordCount,
                ]);
                $project->update(['word_count' => $wordCount]);
            }

            // 4. Tạo context qua relationship nếu có dữ liệu
            $settingData = $data['setting'] ?? $data['context'] ?? null;
            $contextAttrs = $this->contextAttributes($settingData);
            if ($contextAttrs !== []) {
                // Hướng A: hasOne(ProjectContext, 'project_id') → Eloquent tự gán project_id
                $project->projectContext()->create($contextAttrs);
            }

            return $project->load([
                'visualStyle', 'storytellingStyle', 'projectContext',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, int $projectId, array $data): Project
    {
        return DB::transaction(function () use ($user, $projectId, $data): Project {
            $project = $user->projects()
                ->with('projectContext')
                ->whereKey($projectId)
                ->lockForUpdate()
                ->firstOrFail();

            // === 1. Update scalar attributes ===
            $projectAttrs = [];

            foreach ([
                'project_type', 'aspect_ratio', 'target_language',
                'summary', 'logline', 'word_count', 'status',
            ] as $attr) {
                if (array_key_exists($attr, $data)) {
                    $projectAttrs[$attr] = $data[$attr];
                }
            }

            if (array_key_exists('title', $data)) {
                $projectAttrs['title'] = trim((string) $data['title']);
            }

            if (array_key_exists('genre', $data)) {
                $projectAttrs['genre'] = $this->nullableTrim($data['genre']);
            }

            // Update catalog foreign keys when values are provided.
            if (array_key_exists('visual_style_id', $data)) {
                $projectAttrs['visual_style_id'] = $data['visual_style_id'];
            }
            if (array_key_exists('storytelling_style_id', $data)) {
                $projectAttrs['storytelling_style_id'] = $data['storytelling_style_id'];
            }

            if ($projectAttrs !== []) {
                $project->update($projectAttrs);
            }

            if (array_key_exists('original_story_text', $data)) {
                $storySource = $project->storySource;
                $storyText = is_string($data['original_story_text'])
                    ? trim($data['original_story_text'])
                    : '';
                if ($storyText === '') {
                    $storySource?->delete();
                    $project->update(['word_count' => 0]);
                } elseif ($storySource === null) {
                    $wordCount = $this->wordCount($storyText);
                    $project->storySource()->create([
                        'source_type' => 'paste',
                        'raw_content' => $storyText,
                        'word_count' => $wordCount,
                    ]);
                    $project->update(['word_count' => $wordCount]);
                } else {
                    $wordCount = $this->wordCount($storyText);
                    $storySource->update([
                        'raw_content' => $storyText,
                        'word_count' => $wordCount,
                    ]);
                    $project->update(['word_count' => $wordCount]);
                }
            }

            // === 2. Update context (PUT semantics — full replace) ===
            if (array_key_exists('setting', $data) || array_key_exists('context', $data)) {
                $settingData = $data['setting'] ?? $data['context'];
                $context     = $project->projectContext;
                $nullAttrs   = array_fill_keys(self::CONTEXT_KEYS, null);

                if ($context === null) {
                    $attrs = $this->contextAttributes($settingData);
                    if ($attrs !== []) {
                        $project->projectContext()->create($attrs);
                    }
                } else {
                    // Reset hết về null rồi fill lại → đảm bảo field bỏ trống thành null
                    $attrs = $settingData === null
                        ? []
                        : $this->contextAttributes($settingData);
                    $context->update(array_merge($nullAttrs, $attrs));
                }
            }

            return $project->fresh([
                'visualStyle', 'storytellingStyle', 'projectContext',
            ]);
        });
    }

    public function delete(User $user, int $projectId): void
    {
        DB::transaction(function () use ($user, $projectId): void {
            $project = $user->projects()
                ->whereKey($projectId)
                ->lockForUpdate()
                ->firstOrFail();

            // Hướng A: project_contexts.project_id cascadeOnDelete
            // → xoá project tự xoá context, KHÔNG cần dọn tay
            $project->delete();
        });
    }

    // ========================================================================
    // PRIVATE HELPERS
    // ========================================================================

    private function ensureQuota(User $user, bool $lock = false): UserQuota
    {
        $query = UserQuota::query()->where('user_id', $user->getKey());
        if ($lock) {
            $query->lockForUpdate();
        }

        $quota = $query->first();
        if ($quota !== null) {
            return $quota;
        }

        $today = now()->toDateString();

        return $user->quota()->create([
            'current_plan_id'    => $this->freePlan()->getKey(),
            'last_daily_reset'   => $today,
            'cycle_start_date'  => $today,
            'cycle_end_date'    => now()->addDays(30)->toDateString(),
        ]);
    }

    private function freePlan(): Plan
    {
        // ⚠️ Cần unique index trên plans.code để tránh race condition
        return Plan::query()->firstOrCreate(
            ['code' => 'FREE'],
            [
                'name'                     => 'Miễn phí',
                'price_vnd'                => 0,
                'duration_days'            => 30,
                'max_active_projects'      => 1,
                'max_story_words'          => 10_000,
                'max_ai_chats_per_cycle'   => 10,
                'daily_std_images_limit'   => 0,
                'daily_prem_images_limit'  => 0,
                'max_script_chars'         => 50_000,
                'voice_chars_per_cycle'    => 0,
                'is_active'                => true,
            ],
        );
    }

    /**
     * Map từ FE payload → cột DB.
     * Chấp nhận cả key chuẩn (place) lẫn alias (location).
     *
     * @param  array<string, mixed>|null  $setting
     * @return array<string, string>
     */
    private function contextAttributes(?array $setting): array
    {
        if ($setting === null || $setting === []) {
            return [];
        }

        $result = [];
        foreach (self::CONTEXT_KEYS as $key) {
            $value = $setting[$key] ?? null;

            // Fallback sang alias camelCase
            if ($value === null) {
                $alias = array_search($key, self::CONTEXT_ALIASES, true);
                if ($alias !== false) {
                    $value = $setting[$alias] ?? null;
                }
            }

            if (is_string($value) && trim($value) !== '') {
                $result[$key] = trim($value);
            }
        }

        return $result;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function wordCount(string $text): int
    {
        $count = preg_match_all('/[\p{L}\p{N}]+/u', $text);
        if ($count === false) {
            throw new \InvalidArgumentException('Story source must be valid UTF-8.');
        }

        return $count;
    }
}
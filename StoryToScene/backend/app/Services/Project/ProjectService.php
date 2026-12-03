<?php

namespace App\Services\Project;

use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectContext;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    public function listForUser(User $user): array
    {
        $quota = $this->ensureQuota($user);
        $plan = $quota->currentPlan()->firstOrFail();
        $projects = $user->projects()
            ->with(['visualStyle', 'storytellingStyle', 'projectContext'])
            ->latest('updated_at')
            ->get();

        return [
            'projects' => $projects,
            'quota' => [
                'plan_code' => $plan->code,
                'plan_name' => $plan->name,
                'max_active_projects' => $plan->max_active_projects,
                'used_active_projects' => $projects->count(),
                'remaining_active_projects' => $plan->max_active_projects === null
                    ? null
                    : max(0, $plan->max_active_projects - $projects->count()),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Project
    {
        return DB::transaction(function () use ($user, $data): Project {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $quota = $this->ensureQuota($user, true);

            $plan = $quota->currentPlan()->lockForUpdate()->firstOrFail();
            $projectCount = $user->projects()->count();

            if (
                $plan->max_active_projects !== null
                && $projectCount >= $plan->max_active_projects
            ) {
                throw ValidationException::withMessages([
                    'project' => sprintf(
                        'Gói %s cho phép tối đa %d dự án.',
                        $plan->name,
                        $plan->max_active_projects,
                    ),
                ]);
            }

            $context = ProjectContext::query()->create($this->contextAttributes($data['setting'] ?? null));
            $project = $user->projects()->create([
                'project_type' => $data['project_type'],
                'title' => trim($data['title']),
                'genre' => isset($data['genre']) ? trim((string) $data['genre']) : '',
                'visual_style_id' => $this->resolveVisualStyle($data['visual_style_id'] ?? null)->getKey(),
                'storytelling_style_id' => $this->resolveStorytellingStyle($data['storytelling_style_id'] ?? null)->getKey(),
                'project_context_id' => $context->getKey(),
                'target_language' => $data['target_language'],
                'aspect_ratio' => $data['aspect_ratio'],
                'status' => 'draft',
            ]);

            return $project->load(['visualStyle', 'storytellingStyle', 'projectContext']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, int $projectId, array $data): Project
    {
        return DB::transaction(function () use ($user, $projectId, $data): Project {
            $project = $user->projects()
                ->with(['projectContext'])
                ->whereKey($projectId)
                ->lockForUpdate()
                ->firstOrFail();

            $projectAttributes = [];
            foreach ([
                'project_type',
                'title',
                'genre',
                'aspect_ratio',
                'original_story_text',
                'summary',
                'word_count',
                'status',
            ] as $attribute) {
                if (array_key_exists($attribute, $data)) {
                    if ($attribute === 'title') {
                        $projectAttributes[$attribute] = trim((string) $data[$attribute]);
                    } elseif ($attribute === 'genre') {
                        $projectAttributes[$attribute] = trim((string) ($data[$attribute] ?? ''));
                    } else {
                        $projectAttributes[$attribute] = $data[$attribute];
                    }
                }
            }
            if (array_key_exists('target_language', $data)) {
                $projectAttributes['target_language'] = $data['target_language'];
            }
            if (array_key_exists('visual_style_id', $data)) {
                $projectAttributes['visual_style_id'] = $this->resolveVisualStyle($data['visual_style_id'])->getKey();
            }
            if (array_key_exists('storytelling_style_id', $data)) {
                $projectAttributes['storytelling_style_id'] = $this->resolveStorytellingStyle($data['storytelling_style_id'])->getKey();
            }
            if ($projectAttributes !== []) {
                $project->update($projectAttributes);
            }

            if (array_key_exists('setting', $data)) {
                $context = $project->projectContext;
                if ($context === null) {
                    $context = ProjectContext::query()->create();
                    $project->update(['project_context_id' => $context->getKey()]);
                }
                $contextAttributes = [
                    'era' => null,
                    'people' => null,
                    'place' => null,
                    'costume' => null,
                    'architecture' => null,
                    'signage_text' => null,
                    'life_details' => null,
                    'negative_prompt' => null,
                ];
                $context->update(array_merge(
                    $contextAttributes,
                    $this->contextAttributes($data['setting']),
                ));
            }

            return $project->fresh(['visualStyle', 'storytellingStyle', 'projectContext']);
        });
    }

    public function delete(User $user, int $projectId): void
    {
        DB::transaction(function () use ($user, $projectId): void {
            $project = $user->projects()
                ->whereKey($projectId)
                ->lockForUpdate()
                ->firstOrFail();
            $contextId = $project->project_context_id;

            $project->delete();

            if (
                $contextId
                && ! Project::query()->where('project_context_id', $contextId)->exists()
            ) {
                ProjectContext::query()->whereKey($contextId)->delete();
            }
        });
    }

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
            'current_plan_id' => $this->freePlan()->getKey(),
            'last_daily_reset' => $today,
            'last_monthly_reset' => $today,
        ]);
    }

    private function resolveVisualStyle(mixed $value): VisualStyle
    {
        if (is_numeric($value)) {
            $style = VisualStyle::query()->find((int) $value);
            if ($style !== null) return $style;
        }

        $names = [
            'anime-90s' => 'Hoạt hình Nhật thập niên 90',
            'chinese-classic' => '2D cổ phong Trung Hoa',
            'flat-2d' => '2D phẳng tối giản',
            'urban-cinema' => 'Đô thị điện ảnh',
            'traditional-ink' => 'Tranh dân gian truyền thống',
            'fantasy-cinema' => 'Huyền ảo điện ảnh',
        ];
        $name = is_string($value) ? ($names[$value] ?? $value) : 'Mặc định';

        return VisualStyle::query()->firstOrCreate(['name' => $name], [
            'description' => 'Phong cách hình ảnh mặc định.',
        ]);
    }

    private function resolveStorytellingStyle(mixed $value): StorytellingStyle
    {
        if (is_numeric($value)) {
            $style = StorytellingStyle::query()->find((int) $value);
            if ($style !== null) return $style;
        }

        $name = is_string($value) && trim($value) !== '' ? trim($value) : 'Mặc định';
        return StorytellingStyle::query()->firstOrCreate(['name' => $name], [
            'description' => 'Phong cách kể chuyện mặc định.',
        ]);
    }

    private function freePlan(): Plan
    {
        return Plan::query()->firstOrCreate(
            ['code' => 'free'],
            [
                'name' => 'Miễn phí',
                'price_vnd' => 0,
                'duration_days' => 30,
                'max_active_projects' => 1,
                'max_story_words' => 10000,
                'max_ai_chats_per_cycle' => 10,
                'daily_std_images_limit' => 0,
                'daily_prem_images_limit' => 0,
                'monthly_voice_chars_limit' => 0,
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array<string, mixed>|null  $setting
     * @return array<string, string>
     */
    private function contextAttributes(?array $setting): array
    {
        if ($setting === null) {
            return [];
        }

        $columns = [
            'era' => 'era',
            'people' => 'people',
            'location' => 'place',
            'costume' => 'costume',
            'architecture' => 'architecture',
            'signage' => 'signage_text',
            'dailyLife' => 'life_details',
            'forbidden' => 'negative_prompt',
        ];

        $context = [];
        foreach ($columns as $input => $column) {
            $value = $setting[$input] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $context[$column] = trim($value);
            }
        }

        return $context;
    }
}

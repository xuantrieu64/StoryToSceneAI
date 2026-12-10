<?php

namespace App\Services\Project;

use App\Exceptions\QuotaExceededException;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectContext;
use App\Models\User;
use App\Models\UserQuota;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{


    public function getProjectQuota(User $user): array
    {
        $plan = $user->currentPlan();
        $maxActiveProjects = $plan?->max_active_projects !== null
            ? (int) $plan->max_active_projects
            : 1;

        $usedActiveProjects = Project::where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['archived'])
            ->count();

        return [
            'plan_code' => $plan?->code ?? 'free',
            'plan_name' => $plan?->name ?? 'Miễn phí',
            'max_active_projects' => $maxActiveProjects,
            'used_active_projects' => $usedActiveProjects,
            'remaining_active_projects' => max(0, $maxActiveProjects - $usedActiveProjects),
        ];
    }

    public function createProject(User $user, array $data): Project
    {
        // 1. Kiểm tra hạn mức (max_active_projects) dựa trên gói hiện tại
        $quota = $this->getProjectQuota($user);

        if ($quota['used_active_projects'] >= $quota['max_active_projects']) {
            throw new QuotaExceededException(
                "Gói {$quota['plan_name']} tạo tối đa {$quota['max_active_projects']} dự án. Vui lòng xóa bớt hoặc nâng gói để tạo thêm."
            );
        }

        // 2. Transaction tạo dự án và bối cảnh
        return DB::transaction(function () use ($user, $data) {
            $project = Project::create([
                'user_id' => $user->id,
                'project_type' => $data['project_type'],
                'title' => $data['title'],
                'genre' => $data['genre'],
                'visual_style_id' => $data['visual_style_id'],
                'storytelling_style_id' => $data['storytelling_style_id'],
                'target_language' => $data['target_language'],
                'aspect_ratio' => $data['aspect_ratio'],
                'summary' => $data['summary'] ?? null,
                'status' => 'draft',
            ]);

            if (!empty($data['context'])) {
                $project->projectContext()->create([
                    'era' => $data['context']['era'] ?? null,
                    'people' => $data['context']['people'] ?? null,
                    'place' => $data['context']['place'] ?? null,
                    'costume' => $data['context']['costume'] ?? null,
                    'architecture' => $data['context']['architecture'] ?? null,
                    'signage_text' => $data['context']['signage_text'] ?? null,
                    'life_details' => $data['context']['life_details'] ?? null,
                    'negative_prompt' => $data['context']['negative_prompt'] ?? null,
                    'source' => 'manual', // Hoặc 'ai' nếu có cờ từ client
                ]);
            }

            // Ghi log (sử dụng bảng activity_logs)
            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'CREATE_PROJECT',
                'entity_name' => 'projects',
                'entity_id' => (string) $project->id,
                'created_at' => now(),
            ]);

            return $project;
        });
    }

    public function getProject(User $user, Project $project): Project
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        $project
            ->load(['visualStyle', 'storytellingStyle', 'context'])
            ->loadCount([
                'chapters',
                'episodes',
                'assets' => fn ($q) => $q->where('asset_type', 'character'),
            ]);
        $project->storyboards_count = $project->episodes()->whereHas('storyboard')->count();

        return $project;
    }

    public function listProjects(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Project::query()
            ->where('user_id', $user->id)
            ->with(['visualStyle', 'storytellingStyle', 'context'])
            ->withCount([
                'chapters',
                'episodes',
                'assets' => fn ($q) => $q->where('asset_type', 'character'),
                'episodes as storyboards_count' => fn ($q) => $q->whereHas('storyboard'),
            ])
            ->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        } else {
            $query->whereNotIn('status', ['archived']);
        }

        if (!empty($filters['search'])) {
            $query->where('title', 'like', '%' . $filters['search'] . '%');
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $perPage = max(1, min($perPage, 100)); // chặn 1..100

        return $query->paginate($perPage);
    }

    public function updateProject(User $user, Project $project, array $data): Project
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền sửa dự án này.');
        }

        return DB::transaction(function () use ($user, $project, $data) {
            $projectFields = array_intersect_key($data, array_flip([
                'project_type', 'title', 'genre', 'visual_style_id', 'storytelling_style_id',
                'target_language', 'aspect_ratio', 'summary',
            ]));

            if (!empty($projectFields)) {
                $project->update($projectFields);
            }

            if (array_key_exists('context', $data) && is_array($data['context'])) {
                $contextFields = array_filter([
                    'era'             => $data['context']['era'] ?? null,
                    'people'          => $data['context']['people'] ?? null,
                    'place'           => $data['context']['place'] ?? null,
                    'costume'         => $data['context']['costume'] ?? null,
                    'architecture'    => $data['context']['architecture'] ?? null,
                    'signage_text'    => $data['context']['signage_text'] ?? null,
                    'life_details'    => $data['context']['life_details'] ?? null,
                    'negative_prompt' => $data['context']['negative_prompt'] ?? null,
                ], fn ($v) => !is_null($v));

                if (!empty($contextFields)) {
                    $project->context()->updateOrCreate(
                        ['project_id' => $project->id],
                        $contextFields
                    );
                }
            }

            DB::table('activity_logs')->insert([
                'user_id'     => $user->id,
                'project_id'  => $project->id,
                'action'      => 'UPDATE_PROJECT',
                'entity_name' => 'projects',
                'entity_id'   => (string) $project->id,
                'meta_json'   => json_encode(['changed_fields' => array_keys($data)]),
                'created_at'  => now(),
            ]);

            $fresh = $project->fresh(['visualStyle', 'storytellingStyle', 'context']);
            $fresh?->loadCount(['chapters', 'episodes']);

            return $fresh;
        });
    }

    public function deleteProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền xóa dự án này.');
        }

        DB::transaction(function () use ($user, $project) {
            $project->update(['status' => 'archived']);
            $project->delete(); // SoftDeletes → set deleted_at

            DB::table('activity_logs')->insert([
                'user_id'     => $user->id,
                'project_id'  => $project->id,
                'action'      => 'DELETE_PROJECT',
                'entity_name' => 'projects',
                'entity_id'   => (string) $project->id,
                'created_at'  => now(),
            ]);
        });
    }
}
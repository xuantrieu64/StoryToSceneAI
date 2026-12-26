<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\VisualStyle;
use App\Services\Media\CloudinaryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class AdminStyleService
{
    public const KIND_VISUAL = 'visual';

    public const KIND_STORYTELLING = 'storytelling';

    private const LOCAL_PUBLIC_ID_PREFIX = 'local:';

    public function __construct(
        private readonly CloudinaryService $cloudinary,
    ) {}

    /**
     * @return array{
     *   total: int,
     *   active: int,
     *   inactive: int,
     *   projects_using: int,
     *   next_sort_order: int
     * }
     */
    public function getStats(string $kind): array
    {
        $cfg = $this->resolveKind($kind);
        /** @var class-string<VisualStyle|StorytellingStyle> $model */
        $model = $cfg['model'];

        $total = $model::query()->count();
        $active = $model::query()->where('is_active', true)->count();
        $projectsUsing = Project::query()
            ->withTrashed()
            ->whereNotNull($cfg['project_fk'])
            ->count();
        $nextSortOrder = ((int) $model::query()->max('sort_order')) + 1;

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => max(0, $total - $active),
            'projects_using' => $projectsUsing,
            'next_sort_order' => max(1, $nextSortOrder),
        ];
    }

    /**
     * @param  array{q?: string|null, status?: string|null}  $filters
     * @return Collection<int, VisualStyle|StorytellingStyle>
     */
    public function listStyles(string $kind, array $filters = []): Collection
    {
        $cfg = $this->resolveKind($kind);
        /** @var class-string<VisualStyle|StorytellingStyle> $model */
        $model = $cfg['model'];
        $promptField = $cfg['prompt_field'];

        $q = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');

        $query = $model::query()
            ->withCount(['projects as projects_count' => fn (Builder $builder) => $builder->withTrashed()])
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $builder) use ($like, $promptField): void {
                $builder->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere($promptField, 'like', $like);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createStyle(
        string $kind,
        array $data,
        ?UploadedFile $image,
        User $actor,
        ?string $ip = null
    ): VisualStyle|StorytellingStyle {
        $cfg = $this->resolveKind($kind);
        /** @var class-string<VisualStyle|StorytellingStyle> $model */
        $model = $cfg['model'];
        $promptField = $cfg['prompt_field'];

        $uploaded = $image ? $this->storeImage($image, $cfg) : null;

        try {
            $created = DB::transaction(function () use ($model, $cfg, $promptField, $data, $uploaded, $actor, $ip): VisualStyle|StorytellingStyle {
                $sortOrder = isset($data['sort_order'])
                    ? (int) $data['sort_order']
                    : (((int) $model::query()->max('sort_order')) + 1);

                $record = $model::query()->create([
                    'name' => $data['name'],
                    'image_url' => $uploaded['url'] ?? null,
                    'image_public_id' => $uploaded['public_id'] ?? null,
                    'description' => $data['description'] ?? null,
                    $promptField => $data[$promptField],
                    'sort_order' => max(0, $sortOrder),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->recordAudit($actor, $cfg['entity'], $record->id, "admin.{$cfg['audit_key']}.created", $ip, [
                    'name' => $record->name,
                    'sort_order' => $record->sort_order,
                    'is_active' => $record->is_active,
                ]);

                return $record;
            });
        } catch (Throwable $e) {
            if ($uploaded !== null) {
                $this->cleanupImage($uploaded['public_id']);
            }

            throw $e;
        }

        return $this->loadProjectCount($created);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStyle(
        string $kind,
        VisualStyle|StorytellingStyle $style,
        array $data,
        ?UploadedFile $image,
        User $actor,
        ?string $ip = null
    ): VisualStyle|StorytellingStyle {
        $cfg = $this->resolveKind($kind);
        $promptField = $cfg['prompt_field'];
        $nextActive = (bool) $data['is_active'];

        if ($style->is_active && ! $nextActive) {
            $this->ensureNotLastActive($cfg['model']);
        }

        $oldPublicId = $style->image_public_id;
        $newUploaded = $image ? $this->storeImage($image, $cfg) : null;
        $removeImage = ! empty($data['remove_image']);

        try {
            $updated = DB::transaction(function () use ($cfg, $promptField, $style, $data, $newUploaded, $removeImage, $nextActive, $actor, $ip): VisualStyle|StorytellingStyle {
                $fields = [
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    $promptField => $data[$promptField],
                    'sort_order' => isset($data['sort_order']) ? max(0, (int) $data['sort_order']) : (int) $style->sort_order,
                    'is_active' => $nextActive,
                ];

                if ($newUploaded !== null) {
                    $fields['image_url'] = $newUploaded['url'];
                    $fields['image_public_id'] = $newUploaded['public_id'];
                } elseif ($removeImage) {
                    $fields['image_url'] = null;
                    $fields['image_public_id'] = null;
                }

                $style->update($fields);

                $this->recordAudit($actor, $cfg['entity'], $style->id, "admin.{$cfg['audit_key']}.updated", $ip, [
                    'name' => $style->name,
                    'sort_order' => $style->sort_order,
                    'is_active' => $style->is_active,
                ]);

                return $style->fresh();
            });
        } catch (Throwable $e) {
            if ($newUploaded !== null) {
                $this->cleanupImage($newUploaded['public_id']);
            }

            throw $e;
        }

        if (($newUploaded !== null || $removeImage) && ! empty($oldPublicId)) {
            $this->cleanupImage($oldPublicId);
        }

        return $this->loadProjectCount($updated);
    }

    public function toggleStatus(
        string $kind,
        VisualStyle|StorytellingStyle $style,
        ?bool $targetState,
        User $actor,
        ?string $ip = null
    ): VisualStyle|StorytellingStyle {
        $cfg = $this->resolveKind($kind);
        $next = $targetState ?? ! $style->is_active;

        if ($style->is_active && ! $next) {
            $this->ensureNotLastActive($cfg['model']);
        }

        $updated = DB::transaction(function () use ($cfg, $style, $next, $actor, $ip): VisualStyle|StorytellingStyle {
            $style->update(['is_active' => $next]);

            $this->recordAudit($actor, $cfg['entity'], $style->id, "admin.{$cfg['audit_key']}.toggled", $ip, [
                'name' => $style->name,
                'is_active' => $next,
            ]);

            return $style->fresh();
        });

        return $this->loadProjectCount($updated);
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderStyles(string $kind, array $orderedIds, User $actor, ?string $ip = null): void
    {
        $cfg = $this->resolveKind($kind);
        /** @var class-string<VisualStyle|StorytellingStyle> $model */
        $model = $cfg['model'];

        DB::transaction(function () use ($model, $cfg, $orderedIds, $actor, $ip): void {
            foreach (array_values($orderedIds) as $index => $styleId) {
                $model::query()
                    ->where('id', $styleId)
                    ->update(['sort_order' => $index + 1]);
            }

            ActivityLog::query()->create([
                'user_id' => $actor->id,
                'project_id' => null,
                'action' => "admin.{$cfg['audit_key']}.reordered",
                'entity_name' => $cfg['entity'],
                'entity_id' => 'batch',
                'ip_address' => $ip,
                'meta_json' => ['count' => count($orderedIds)],
            ]);
        });
    }

    public function deleteStyle(
        string $kind,
        VisualStyle|StorytellingStyle $style,
        User $actor,
        ?string $ip = null
    ): void {
        $cfg = $this->resolveKind($kind);
        $projectsCount = $style->projects()->withTrashed()->count();

        if ($projectsCount > 0) {
            throw $this->errorResponse(
                409,
                'style_in_use',
                __('Phong cách này đang được :count dự án sử dụng nên không thể xóa. Hãy ngừng hoạt động để ẩn khỏi danh sách tạo mới.', [
                    'count' => $projectsCount,
                ])
            );
        }

        if ($style->is_active) {
            $this->ensureNotLastActive($cfg['model']);
        }

        $publicId = $style->image_public_id;

        DB::transaction(function () use ($cfg, $style, $actor, $ip): void {
            $this->recordAudit($actor, $cfg['entity'], $style->id, "admin.{$cfg['audit_key']}.deleted", $ip, [
                'name' => $style->name,
            ]);

            $style->delete();
        });

        if (! empty($publicId)) {
            $this->cleanupImage($publicId);
        }
    }

    public function loadProjectCount(VisualStyle|StorytellingStyle $style): VisualStyle|StorytellingStyle
    {
        return $style->loadCount(['projects as projects_count' => fn (Builder $builder) => $builder->withTrashed()]);
    }

    /**
     * @return array{
     *   model: class-string<VisualStyle|StorytellingStyle>,
     *   prompt_field: string,
     *   cloudinary_folder: string,
     *   local_folder: string,
     *   entity: string,
     *   audit_key: string,
     *   project_fk: string
     * }
     */
    private function resolveKind(string $kind): array
    {
        return match ($kind) {
            self::KIND_VISUAL => [
                'model' => VisualStyle::class,
                'prompt_field' => 'style_prompt',
                'cloudinary_folder' => 'storytoscene/visual-styles',
                'local_folder' => 'styles/visual',
                'entity' => 'visual_styles',
                'audit_key' => 'visual_style',
                'project_fk' => 'visual_style_id',
            ],
            self::KIND_STORYTELLING => [
                'model' => StorytellingStyle::class,
                'prompt_field' => 'narration_prompt',
                'cloudinary_folder' => 'storytoscene/storytelling-styles',
                'local_folder' => 'styles/storytelling',
                'entity' => 'storytelling_styles',
                'audit_key' => 'storytelling_style',
                'project_fk' => 'storytelling_style_id',
            ],
            default => throw new \InvalidArgumentException("Unsupported style kind: {$kind}"),
        };
    }

    /**
     * @param  class-string<VisualStyle|StorytellingStyle>  $model
     */
    private function ensureNotLastActive(string $model): void
    {
        if ($model::query()->where('is_active', true)->count() <= 1) {
            throw $this->errorResponse(
                422,
                'last_active_style_protected',
                __('Phải giữ lại ít nhất 1 phong cách đang hoạt động để người dùng có thể tạo dự án mới.'),
                ['is_active' => [__('Phải giữ lại ít nhất 1 phong cách đang hoạt động.')]]
            );
        }
    }

    /**
     * @param  array<string, string>  $cfg
     * @return array{url: string, public_id: string}
     */
    private function storeImage(UploadedFile $image, array $cfg): array
    {
        if ($this->cloudinary->isConfigured()) {
            return $this->cloudinary->uploadImage($image, $cfg['cloudinary_folder']);
        }

        $ext = mb_strtolower($image->getClientOriginalExtension() ?: ($image->guessExtension() ?: 'png'));
        $filename = $cfg['audit_key'].'_'.Str::random(16).'.'.$ext;
        $storedPath = $this->cloudinary->publicDisk()->putFileAs($cfg['local_folder'], $image, $filename);

        return [
            'url' => $this->cloudinary->publicUrl($storedPath),
            'public_id' => self::LOCAL_PUBLIC_ID_PREFIX.$storedPath,
        ];
    }

    private function cleanupImage(?string $publicId): void
    {
        if ($publicId === null || trim($publicId) === '') {
            return;
        }

        try {
            if (str_starts_with($publicId, self::LOCAL_PUBLIC_ID_PREFIX)) {
                $path = substr($publicId, strlen(self::LOCAL_PUBLIC_ID_PREFIX));
                if ($path !== '') {
                    Storage::disk('public')->delete($path);
                }

                return;
            }

            $this->cloudinary->deleteImage($publicId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     */
    private function errorResponse(int $status, string $code, string $message, ?array $errors = null): HttpResponseException
    {
        $payload = [
            'code' => $code,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return new HttpResponseException(response()->json($payload, $status));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function recordAudit(User $actor, string $entity, int|string $entityId, string $action, ?string $ip, array $meta = []): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'project_id' => null,
            'action' => $action,
            'entity_name' => $entity,
            'entity_id' => (string) $entityId,
            'ip_address' => $ip,
            'meta_json' => $meta,
        ]);
    }
}

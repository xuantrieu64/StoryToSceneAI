<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\TtsVoice;
use App\Models\User;
use App\Services\Ai\ResonaService;
use App\Services\Media\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AdminVoiceService
{
    public function __construct(
        private readonly CloudinaryService $cloudinary,
        private readonly ResonaService $resona,
    ) {
    }

    /**
     * Thống kê 3 thẻ KPI (Tổng số giọng, Đang kích hoạt, Ngôn ngữ hỗ trợ) + cấu hình Resona.
     */
    public function getStats(): array
    {
        $total = TtsVoice::query()->count();
        $active = TtsVoice::query()->where('is_active', true)->count();
        $inactive = max(0, $total - $active);

        $languages = TtsVoice::query()
            ->select('language')
            ->whereNotNull('language')
            ->where('language', '!=', '')
            ->distinct()
            ->orderBy('language')
            ->pluck('language')
            ->values()
            ->all();

        $byGender = TtsVoice::query()
            ->selectRaw('COALESCE(gender, "unknown") as g, COUNT(*) as cnt')
            ->groupBy('g')
            ->pluck('cnt', 'g');

        $nextSortOrder = ((int) TtsVoice::query()->max('sort_order')) + 1;

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive,
            'languages_count' => count($languages),
            'languages' => $languages,
            'next_sort_order' => max(1, $nextSortOrder),
            'resona_configured' => $this->resona->isConfigured(),
            'by_gender' => [
                'female' => (int) ($byGender['female'] ?? 0),
                'male' => (int) ($byGender['male'] ?? 0),
                'neutral' => (int) ($byGender['neutral'] ?? 0),
            ],
        ];
    }

    /**
     * Danh sách giọng nói phân trang kèm tìm kiếm & lọc.
     *
     * @param  array{q?: string, gender?: string, language?: string, provider?: string, status?: string, per_page?: int}  $filters
     */
    public function listVoices(array $filters): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $gender = (string) ($filters['gender'] ?? '');
        $language = mb_strtolower(trim((string) ($filters['language'] ?? '')));
        $provider = mb_strtolower(trim((string) ($filters['provider'] ?? '')));
        $status = (string) ($filters['status'] ?? '');
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 15)));
        $hasMeta = TtsVoice::hasMetadataColumns();

        $query = TtsVoice::query()->withCount(['projects', 'assets', 'shotAudios']);

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $w) use ($like, $hasMeta): void {
                $w->where('label', 'like', $like)
                    ->orWhere('provider_voice_id', 'like', $like);
                if ($hasMeta) {
                    $w->orWhere('description', 'like', $like);
                }
            });
        }

        if (in_array($gender, TtsVoice::GENDERS, true)) {
            $query->where('gender', $gender);
        }

        if ($language !== '') {
            $query->whereRaw('LOWER(language) = ?', [$language]);
        }

        if ($hasMeta && in_array($provider, TtsVoice::PROVIDERS, true)) {
            $query->where('provider', $provider);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function createVoice(array $data, User $actor, ?string $ip = null): TtsVoice
    {
        return DB::transaction(function () use ($data, $actor, $ip): TtsVoice {
            $payload = $this->buildPersistPayload($data, isCreate: true);
            $voice = TtsVoice::query()->create($payload);

            $this->recordAudit($actor, $voice, 'ADMIN_CREATE_VOICE', $ip, [
                'provider_voice_id' => $voice->provider_voice_id,
                'label' => $voice->label,
            ]);

            return $voice->loadCount(['projects', 'assets', 'shotAudios']);
        });
    }

    public function updateVoice(TtsVoice $voice, array $data, User $actor, ?string $ip = null): TtsVoice
    {
        return DB::transaction(function () use ($voice, $data, $actor, $ip): TtsVoice {
            $payload = $this->buildPersistPayload($data, isCreate: false);
            $voice->update($payload);

            $this->recordAudit($actor, $voice, 'ADMIN_UPDATE_VOICE', $ip, [
                'provider_voice_id' => $voice->provider_voice_id,
                'label' => $voice->label,
                'is_active' => $voice->is_active,
            ]);

            return $voice->fresh()->loadCount(['projects', 'assets', 'shotAudios']);
        });
    }

    public function toggleStatus(TtsVoice $voice, ?bool $isActive, User $actor, ?string $ip = null): TtsVoice
    {
        return DB::transaction(function () use ($voice, $isActive, $actor, $ip): TtsVoice {
            $next = $isActive ?? ! $voice->is_active;
            $payload = ['is_active' => $next];
            if (TtsVoice::hasMetadataColumns()) {
                $payload['updated_at'] = now();
            }

            $voice->update($payload);

            $this->recordAudit($actor, $voice, 'ADMIN_TOGGLE_VOICE', $ip, [
                'is_active' => $next,
            ]);

            return $voice->fresh()->loadCount(['projects', 'assets', 'shotAudios']);
        });
    }

    public function deleteVoice(TtsVoice $voice, User $actor, ?string $ip = null): void
    {
        $usage = $this->countVoiceUsage($voice);
        if ($usage > 0) {
            throw new ConflictHttpException(
                __('Giọng nói đang được sử dụng trong :count mục (dự án, nhân vật hoặc bản thu) nên không thể xóa. Hãy tắt kích hoạt thay vì xóa.', [
                    'count' => $usage,
                ])
            );
        }

        DB::transaction(function () use ($voice, $actor, $ip): void {
            $this->recordAudit($actor, $voice, 'ADMIN_DELETE_VOICE', $ip, [
                'provider_voice_id' => $voice->provider_voice_id,
                'label' => $voice->label,
            ]);

            $voice->delete();
        });
    }

    /**
     * Cập nhật thứ tự hiển thị (`sort_order`) sau khi kéo thả.
     *
     * @param  list<int>  $orderedIds
     */
    public function reorderVoices(array $orderedIds, User $actor, ?string $ip = null): void
    {
        DB::transaction(function () use ($orderedIds, $actor, $ip): void {
            $hasMeta = TtsVoice::hasMetadataColumns();
            $now = now();

            foreach (array_values($orderedIds) as $index => $voiceId) {
                $update = ['sort_order' => $index + 1];
                if ($hasMeta) {
                    $update['updated_at'] = $now;
                }
                TtsVoice::query()->where('id', $voiceId)->update($update);
            }

            ActivityLog::query()->create([
                'user_id' => $actor->id,
                'project_id' => null,
                'action' => 'ADMIN_REORDER_VOICES',
                'entity_name' => 'tts_voices',
                'entity_id' => 'batch',
                'ip_address' => $ip,
                'meta_json' => ['count' => count($orderedIds)],
            ]);
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{affected: int, skipped: int}
     */
    public function bulkAction(array $ids, string $action, User $actor, ?string $ip = null): array
    {
        $voices = TtsVoice::query()->whereIn('id', $ids)->get();
        $affected = 0;
        $skipped = 0;

        foreach ($voices as $voice) {
            if ($action === 'activate') {
                $this->toggleStatus($voice, true, $actor, $ip);
                $affected++;
            } elseif ($action === 'deactivate') {
                $this->toggleStatus($voice, false, $actor, $ip);
                $affected++;
            } elseif ($action === 'delete') {
                if ($this->countVoiceUsage($voice) > 0) {
                    $skipped++;
                    continue;
                }
                $this->deleteVoice($voice, $actor, $ip);
                $affected++;
            }
        }

        return ['affected' => $affected, 'skipped' => $skipped];
    }

    /**
     * Upload file âm thanh nghe thử lên Cloudinary (hoặc đĩa public nội bộ nếu chưa cấu hình Cloudinary).
     *
     * @return array{url: string, size: int, filename: string}
     */
    public function uploadPreview(UploadedFile $file): array
    {
        $ext = mb_strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'mp3'));
        $size = (int) $file->getSize();
        $filename = 'voice_'.Str::random(16).'.'.$ext;

        if ($this->cloudinary->isConfigured()) {
            $uploaded = $this->cloudinary->uploadAudio(
                $file->getRealPath(),
                'storytoscene/voices/previews'
            );

            return [
                'url' => $uploaded['url'],
                'size' => $size,
                'filename' => $file->getClientOriginalName() ?: $filename,
            ];
        }

        $storedPath = Storage::disk('public')->putFileAs('voices/previews', $file, $filename);

        return [
            'url' => Storage::url($storedPath),
            'size' => $size,
            'filename' => $file->getClientOriginalName() ?: $filename,
        ];
    }

    /**
     * Đồng bộ thủ công danh mục giọng đọc từ Resona API v2.
     */
    public function syncFromResona(User $actor, ?string $ip = null): int
    {
        if (! $this->resona->isConfigured()) {
            throw ValidationException::withMessages([
                'resona' => __('Resona API chưa được cấu hình (RESONA_API_KEY).'),
            ]);
        }

        $remoteVoices = $this->resona->listVoices(100);
        if ($remoteVoices === []) {
            return 0;
        }

        $hasMeta = TtsVoice::hasMetadataColumns();
        $synced = 0;

        DB::transaction(function () use ($remoteVoices, $hasMeta, &$synced, $actor, $ip): void {
            $now = now();
            foreach ($remoteVoices as $index => $remote) {
                $voiceId = trim((string) ($remote['voice_id'] ?? ''));
                if ($voiceId === '') {
                    continue;
                }

                $name = trim((string) ($remote['name'] ?? $voiceId));
                $accent = trim((string) ($remote['accent'] ?? ''));
                $label = $accent !== '' ? "{$name} ({$accent})" : $name;

                $gender = in_array($remote['gender'] ?? '', TtsVoice::GENDERS, true)
                    ? (string) $remote['gender']
                    : null;

                $language = $this->inferLanguage($remote);
                $previewUrl = is_string($remote['preview_url'] ?? null) && trim($remote['preview_url']) !== ''
                    ? mb_substr(trim($remote['preview_url']), 0, 500)
                    : null;

                $attributes = [
                    'label' => mb_substr($label, 0, 100),
                    'gender' => $gender,
                    'language' => $language,
                    'preview_url' => $previewUrl,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ];

                if ($hasMeta) {
                    $attributes['provider'] = 'resona';
                    $attributes['updated_at'] = $now;
                    if (! empty($remote['description']) && is_string($remote['description'])) {
                        $attributes['description'] = mb_substr(trim($remote['description']), 0, 255);
                    }
                }

                $record = TtsVoice::query()->updateOrCreate(
                    ['provider_voice_id' => mb_substr($voiceId, 0, 100)],
                    $attributes
                );

                if ($hasMeta && $record->created_at === null) {
                    $record->update(['created_at' => $now]);
                }

                $synced++;
            }

            ActivityLog::query()->create([
                'user_id' => $actor->id,
                'project_id' => null,
                'action' => 'ADMIN_SYNC_RESONA_VOICES',
                'entity_name' => 'tts_voices',
                'entity_id' => 'sync',
                'ip_address' => $ip,
                'meta_json' => ['synced_count' => $synced],
            ]);
        });

        return $synced;
    }

    private function buildPersistPayload(array $data, bool $isCreate): array
    {
        $payload = [
            'provider_voice_id' => $data['provider_voice_id'],
            'label' => $data['label'],
            'gender' => $data['gender'] ?? null,
            'language' => $data['language'],
            'preview_url' => $data['preview_url'] ?? null,
            'sort_order' => (int) $data['sort_order'],
            'is_active' => (bool) $data['is_active'],
        ];

        if (TtsVoice::hasMetadataColumns()) {
            $payload['provider'] = $data['provider'] ?? 'resona';
            $payload['description'] = $data['description'] ?? null;
            $payload['updated_at'] = now();
            if ($isCreate) {
                $payload['created_at'] = now();
            }
        }

        return $payload;
    }

    private function countVoiceUsage(TtsVoice $voice): int
    {
        return $voice->projects()->withTrashed()->count()
            + $voice->assets()->count()
            + $voice->shotAudios()->count();
    }

    private function inferLanguage(array $remote): string
    {
        $haystack = mb_strtolower(
            implode(' ', array_filter([
                (string) ($remote['accent'] ?? ''),
                (string) ($remote['name'] ?? ''),
                is_array($remote['tags'] ?? null) ? implode(' ', $remote['tags']) : '',
            ])),
            'UTF-8'
        );

        foreach (['vietnam', 'vietnamese', 'tiếng việt', 'hà nội', 'sài gòn', 'miền bắc', 'miền nam', 'miền trung'] as $kw) {
            if (str_contains($haystack, $kw)) {
                return 'vi';
            }
        }

        if (str_contains($haystack, 'american') || str_contains($haystack, 'british') || str_contains($haystack, 'english')) {
            return 'en';
        }

        return (string) config('services.resona.default_language', 'vi');
    }

    private function recordAudit(User $actor, TtsVoice $voice, string $action, ?string $ip, array $meta = []): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'project_id' => null,
            'action' => $action,
            'entity_name' => 'tts_voices',
            'entity_id' => (string) $voice->id,
            'ip_address' => $ip,
            'meta_json' => $meta,
        ]);
    }
}

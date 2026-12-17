<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Quản lý trạng thái hoạt động trực tuyến (Online Presence) của người dùng.
 * Kết hợp Redis/Cache (TTL 5 phút) với cập nhật có tiết lưu (throttle 60s) vào `users.last_seen_at`
 * để vừa truy vấn/lọc SQL chính xác vừa tránh quá tải ghi MySQL trên mỗi request.
 */
class UserPresenceService
{
    public const ONLINE_WINDOW_MINUTES = User::ONLINE_WINDOW_MINUTES;

    private const DB_THROTTLE_SECONDS = 60;

    public function touch(User $user, bool $forceDb = false): void
    {
        if ($user->trashed() || ! $user->isActive()) {
            return;
        }

        $ttl = now()->addMinutes(self::ONLINE_WINDOW_MINUTES);
        Cache::put($this->onlineCacheKey($user->id), now()->timestamp, $ttl);

        $throttleKey = $this->dbThrottleCacheKey($user->id);
        if (! $forceDb && ! Cache::add($throttleKey, 1, self::DB_THROTTLE_SECONDS)) {
            return;
        }

        if ($forceDb) {
            Cache::put($throttleKey, 1, self::DB_THROTTLE_SECONDS);
        }

        if (! User::hasLastSeenColumn()) {
            return;
        }

        $now = now();
        DB::table('users')
            ->where('id', $user->id)
            ->update(['last_seen_at' => $now]);

        $user->setAttribute('last_seen_at', $now);
    }

    public function clearIfNoActiveTokens(User $user): void
    {
        if (! $user->activeAccessTokens()->exists()) {
            Cache::forget($this->onlineCacheKey($user->id));
            Cache::forget($this->dbThrottleCacheKey($user->id));
        }
    }

    public function forceOffline(User $user): void
    {
        Cache::forget($this->onlineCacheKey($user->id));
        Cache::forget($this->dbThrottleCacheKey($user->id));
    }

    public function isOnline(User $user): bool
    {
        return $user->isOnline();
    }

    private function onlineCacheKey(int $userId): string
    {
        return "user:online:{$userId}";
    }

    private function dbThrottleCacheKey(int $userId): string
    {
        return "user:seen_throttle:{$userId}";
    }
}

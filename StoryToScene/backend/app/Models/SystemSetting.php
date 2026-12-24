<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    public const CACHE_KEY = 'system_settings:current';

    public const DEFAULT_MAINTENANCE_MESSAGE = 'Hệ thống AI đang bảo trì, vui lòng quay lại sau.';

    protected $table = 'system_settings';

    protected $fillable = [
        'app_ai_enabled',
        'maintenance_message',
        'credit_face_value_vnd',
        'default_margin_pct',
    ];

    protected function casts(): array
    {
        return [
            'app_ai_enabled' => 'boolean',
            'credit_face_value_vnd' => 'decimal:2',
            'default_margin_pct' => 'decimal:4',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    public static function current(): self
    {
        if (! Schema::hasTable('system_settings')) {
            return new self([
                'app_ai_enabled' => true,
                'maintenance_message' => null,
                'credit_face_value_vnd' => 10.00,
                'default_margin_pct' => 0.1000,
            ]);
        }

        $cached = Cache::get(self::CACHE_KEY);
        if ($cached !== null && ! is_array($cached)) {
            Cache::forget(self::CACHE_KEY);
            $cached = null;
        }

        if (! is_array($cached)) {
            $cached = Cache::remember(self::CACHE_KEY, now()->addSeconds(60), static function (): array {
                $existing = self::query()->orderBy('id')->first();
                if ($existing !== null) {
                    return $existing->getAttributes();
                }

                return self::create([
                    'app_ai_enabled' => true,
                    'maintenance_message' => null,
                    'credit_face_value_vnd' => 10.00,
                    'default_margin_pct' => 0.1000,
                ])->getAttributes();
            });
        }

        return (new self)->newFromBuilder($cached);
    }
}

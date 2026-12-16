<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Slug URL thân thiện SEO cho tiếng Việt: "Kỹ thuật Đạo diễn" → "ky-thuat-dao-dien".
 */
final class Slug
{
    public static function make(string $value, int $maxLength = 120): string
    {
        // Str::slug đã chuyển "đ/Đ" và các dấu tiếng Việt về ASCII.
        $slug = Str::slug(str_replace(['đ', 'Đ'], ['d', 'D'], $value), '-', 'vi');

        if (mb_strlen($slug) > $maxLength) {
            $slug = rtrim(mb_substr($slug, 0, $maxLength), '-');
            // Cắt ở ranh giới từ cho gọn
            $cut = strrpos($slug, '-');
            if ($cut !== false && $cut > $maxLength * 0.6) {
                $slug = substr($slug, 0, $cut);
            }
        }

        return $slug;
    }

    /**
     * @param  callable(string): bool  $exists
     */
    public static function unique(string $source, callable $exists, string $fallback = 'muc'): string
    {
        $base = self::make($source) ?: $fallback;
        $slug = $base;
        $i = 2;

        while ($exists($slug)) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}

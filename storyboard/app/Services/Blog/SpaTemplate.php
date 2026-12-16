<?php

namespace App\Services\Blog;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lấy index.html của SPA (React) và chèn thẻ SEO + nội dung render sẵn.
 * Nhờ vậy crawler / Facebook / X nhận đúng meta và nội dung ngay trong HTML,
 * còn người dùng vẫn chạy ứng dụng React như bình thường.
 */
class SpaTemplate
{
    public function render(string $headHtml, string $bodyHtml): string
    {
        $template = $this->template();

        if ($template === null) {
            return $this->standalone($headHtml, $bodyHtml);
        }

        // Bỏ <title> và meta description mặc định của SPA, thay bằng thẻ của trang.
        $template = preg_replace('#<title>.*?</title>#is', '', $template, 1) ?? $template;
        $template = preg_replace('#<meta\s+name="description"[^>]*>#is', '', $template, 1) ?? $template;
        $template = preg_replace('#<head>#i', "<head>\n    ".$this->escapeReplacement($headHtml), $template, 1) ?? $template;

        // Nội dung render sẵn đặt trong #root: React (createRoot) sẽ thay thế khi khởi động.
        return preg_replace(
            '#<div id="root">\s*</div>#i',
            '<div id="root">'.$this->escapeReplacement($bodyHtml).'</div>',
            $template,
            1,
        ) ?? $template;
    }

    private function template(): ?string
    {
        $source = (string) config('blog.spa_index');
        $ttl = (int) config('blog.spa_index_cache');

        $load = function () use ($source): ?string {
            try {
                if (preg_match('#^https?://#i', $source)) {
                    $response = Http::timeout(3)->accept('text/html')->get($source);

                    return $response->successful() ? $response->body() : null;
                }

                return is_file($source) ? (string) file_get_contents($source) : null;
            } catch (Throwable $e) {
                Log::warning('Không tải được template SPA cho trang Blog', ['source' => $source, 'error' => $e->getMessage()]);

                return null;
            }
        };

        $html = $ttl > 0 ? Cache::remember('blog:spa-template', $ttl, $load) : $load();

        return is_string($html) && str_contains($html, 'id="root"') ? $html : null;
    }

    /** Dự phòng khi không lấy được template SPA: trang HTML tĩnh vẫn đầy đủ SEO và nội dung. */
    private function standalone(string $headHtml, string $bodyHtml): string
    {
        return <<<HTML
<!doctype html>
<html lang="vi">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/png" href="/favicon.png" />
    {$headHtml}
    <style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;max-width:760px;margin:0 auto;padding:24px 16px;line-height:1.7;color:#0f172a}img{max-width:100%;height:auto}a{color:#007d54}</style>
  </head>
  <body>
    <div id="root">{$bodyHtml}</div>
  </body>
</html>
HTML;
    }

    /** preg_replace coi "$1", "\\1" trong chuỗi thay thế là tham chiếu nhóm → escape. */
    private function escapeReplacement(string $value): string
    {
        return str_replace(['\\', '$'], ['\\\\', '\\$'], $value);
    }
}

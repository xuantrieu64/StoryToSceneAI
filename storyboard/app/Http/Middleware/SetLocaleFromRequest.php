<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Đặt ngôn ngữ cho request API theo header Accept-Language do frontend gửi (vi | en).
 * Mặc định tiếng Việt. Thông báo lỗi / validation / email dùng __() nên tự trả đúng ngôn ngữ;
 * bản dịch tiếng Anh nằm ở lang/en.json (khóa = câu tiếng Việt gốc).
 */
class SetLocaleFromRequest
{
    public const SUPPORTED = ['vi', 'en'];

    public const DEFAULT = 'vi';

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::resolve($request));

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }

    public static function resolve(Request $request): string
    {
        $preferred = $request->getPreferredLanguage(self::SUPPORTED);

        // getPreferredLanguage trả ngôn ngữ đầu danh sách khi không khớp → chỉ nhận khi header thật sự có.
        if ($preferred !== null && $request->headers->has('Accept-Language')) {
            $primary = strtolower(substr((string) $request->headers->get('Accept-Language'), 0, 2));
            if (in_array($primary, self::SUPPORTED, true)) {
                return $primary;
            }
        }

        return self::DEFAULT;
    }
}

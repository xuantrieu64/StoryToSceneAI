<?php

use App\Http\Controllers\Web\BlogPageController;
use Illuminate\Support\Facades\Route;

/*
| Trang Blog có SEO render phía server + sitemap.xml + robots.txt.
| nginx chuyển các đường dẫn này về Laravel; các trang khác của SPA do nginx/Vite phục vụ.
|
| Đăng ký NGOÀI nhóm "web" (bootstrap/app.php): nội dung công khai, không cần session,
| cookie hay CSRF → không gửi Set-Cookie, cache được ở trình duyệt / CDN.
*/
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/blog', [BlogPageController::class, 'index'])->name('blog.index');
    Route::get('/blog/{slug}', [BlogPageController::class, 'show'])->where('slug', '[A-Za-z0-9-]+')->name('blog.show');
    Route::get('/sitemap.xml', [BlogPageController::class, 'sitemap'])->name('sitemap');
    Route::get('/robots.txt', [BlogPageController::class, 'robots'])->name('robots');
});

<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Trang Blog (SEO), sitemap.xml, robots.txt: xem routes/seo.php (không dùng session/cookie).

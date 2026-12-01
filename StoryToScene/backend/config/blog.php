<?php

return [

    /*
    | URL công khai của website (nơi người đọc truy cập), KHÔNG có dấu "/" cuối.
    | Dùng cho canonical, Open Graph, sitemap, JSON-LD. Mặc định = APP_URL.
    */
    'site_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),

    'site_name' => env('BLOG_SITE_NAME', 'StoryToScene'),

    'locale' => 'vi_VN',

    /** Tiêu đề / mô tả trang danh sách /blog. */
    'index_title' => 'Góc điện ảnh & Kinh nghiệm chuyển thể',
    'index_description' => 'Mẹo viết kịch bản, kỹ thuật phân rã nhịp truyện, phong cách hình ảnh và ứng dụng AI trong tiền kỳ sản xuất phim ngắn – từ đội ngũ StoryToScene.',

    /** Ảnh chia sẻ mặc định (1200×630) khi bài chưa có OG image / thumbnail. Đường dẫn tương đối theo site_url. */
    'default_og_image' => '/og-default.png',

    /** Logo nhà xuất bản cho Schema.org (Article.publisher.logo). */
    'publisher_logo' => '/apple-touch-icon.png',

    /** Tài khoản X/Twitter của trang (vd. "@storytoscene"); để trống nếu chưa có. */
    'twitter_site' => env('BLOG_TWITTER_SITE'),

    /*
    | Template HTML của SPA (index.html) để Laravel chèn thẻ SEO + nội dung render sẵn
    | cho các trang /blog. Có thể là URL (dev: Vite dev server; prod: container web)
    | hoặc đường dẫn file. Xem README phần "Blog & SEO".
    */
    'spa_index' => env('SPA_INDEX_URL', 'http://frontend:5173/'),

    /** Số giây cache template SPA (0 = không cache, nên dùng 0 khi dev). */
    'spa_index_cache' => (int) env('SPA_INDEX_CACHE', env('APP_ENV') === 'production' ? 300 : 0),

    'per_page' => 9,

    /** Upload ảnh: dung lượng tối đa (KB) và chiều rộng tối đa sau khi nén. */
    'upload_max_kb' => 8192,
    'upload_max_width' => 1920,
];

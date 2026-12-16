# Blog "Góc điện ảnh" – hướng dẫn vận hành

Hệ thống Blog gồm: API Laravel (MySQL), trang đọc bài trong SPA React, khu quản trị `/admin`, và SEO render phía server.

## Kiến trúc

| Thành phần | Vị trí |
| --- | --- |
| Bảng dữ liệu | `blog_posts`, `blog_categories`, `blog_tags`, `blog_post_tag`; cột `users.role` |
| API công khai (chỉ bài đã xuất bản) | `GET /api/blog/posts`, `/api/blog/posts/{slug}`, `/api/blog/categories`, `/api/blog/tags` |
| API quản trị (`auth:sanctum` + `admin`) | `/api/admin/blog/posts` (CRUD + `/preview`), `/categories`, `/tags`, `/uploads` |
| Đăng nhập | `POST /api/auth/login` (token Bearer 7 ngày, giới hạn 5 lần sai/phút), `GET /api/auth/me`, `POST /api/auth/logout` |
| Trang SEO (server) | `GET /blog`, `/blog/{slug}`, `/sitemap.xml`, `/robots.txt` – `routes/seo.php`, không dùng session/cookie |
| Giao diện | `frontend/src/Page/BlogList.tsx`, `BlogPost.tsx`, `Page/admin/*`, `features/blog`, `features/admin` |

**Nội dung** lưu dạng Markdown. Khi hiển thị, `BlogContentRenderer` chuyển sang HTML an toàn: loại HTML thô, chặn link `javascript:`, hạ H1 thành H2, gắn id cho H2/H3 (mục lục), lazy-load ảnh, ảnh có chú thích → `<figure>`, bảng có khung cuộn, và **tự chèn tối đa 3 internal link** tới bài khác theo *focus keyword* của bài đó.

**SEO phía server:** SPA render bằng JavaScript nên Facebook/X và một số bot không thấy meta. nginx chuyển `/blog*` về Laravel; Laravel lấy `index.html` của SPA (`SPA_INDEX_URL`), chèn `title`, `description`, `canonical`, `robots`, Open Graph, Twitter Card, JSON-LD `BlogPosting` + `BreadcrumbList` (hoặc `Blog` cho trang danh sách) và nội dung bài render sẵn. React khởi động bình thường và tự cập nhật `<head>` khi điều hướng (`useSeo`).

## Cài đặt / cập nhật

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=BlogSeeder   # 6 bài mẫu + danh mục, thẻ, ảnh (chạy lại an toàn)
docker compose exec app php artisan storage:link
docker compose exec app php artisan blog:create-admin ban-bien-tap@example.com --name="Ban biên tập"
```

`blog:create-admin` hỏi mật khẩu (tối thiểu 10 ký tự); chạy không tương tác thì tự sinh và in ra một lần. Dùng lại lệnh với email có sẵn để nâng quyền tài khoản đó. Vai trò `role` không thể gán qua API.

Đăng nhập quản trị tại `/admin/login`.

## Biến môi trường (`backend/.env`)

| Biến | Ý nghĩa |
| --- | --- |
| `FRONTEND_URL` | URL công khai (canonical, OG, sitemap). Mặc định `APP_URL`. **Production phải là domain thật, https.** |
| `SPA_INDEX_URL` | Dev: `http://frontend:5173/` · Prod: `http://web/index.html` |
| `SPA_INDEX_CACHE` | Giây cache template SPA (prod mặc định 300) |
| `BLOG_TWITTER_SITE` | Tài khoản X của trang, vd. `@storytoscene` (tùy chọn) |

## Production

- `docker/nginx/prod.conf` đã chuyển `/blog`, `/sitemap.xml`, `/robots.txt` về Laravel và phục vụ `/storage/` (ảnh upload).
- `docker-compose.prod.yml` dùng volume `public_storage` chung giữa `app` (ghi) và `web` (chỉ đọc).
- Sau khi deploy: khai báo `https://<domain>/sitemap.xml` trong Google Search Console.

## Kiểm thử

```bash
docker compose exec app php artisan test --filter=Blog
```

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Blog\BlogPageData;
use App\Services\Blog\BlogSeo;
use App\Services\Blog\BlogService;
use App\Services\Blog\SpaTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;

/**
 * Trang HTML của Blog cho trình duyệt & bot tìm kiếm:
 * SPA + thẻ SEO (title, meta, canonical, OG, Twitter, JSON-LD) + nội dung render sẵn.
 */
class BlogPageController extends Controller
{
    public function __construct(
        private readonly BlogPageData $pages,
        private readonly BlogService $blog,
        private readonly BlogSeo $seo,
        private readonly SpaTemplate $spa,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'category' => is_string($request->query('danh-muc')) ? $request->query('danh-muc') : null,
            'tag' => is_string($request->query('the')) ? $request->query('the') : null,
            'page' => (int) $request->query('trang', 1),
        ];

        $result = $this->pages->index($filters);
        if ($result === null) {
            return $this->notFound();
        }

        $body = View::make('blog.index', [
            'posts' => $result['posts'],
            'category' => $result['category'],
            'seo' => $result['seo'],
            'title' => $result['category']?->name ?? config('blog.index_title'),
        ])->render();

        return $this->html($this->spa->render($this->seo->toHeadHtml($result['seo']), $body));
    }

    public function show(Request $request, string $slug): Response|RedirectResponse
    {
        $post = $this->blog->findPublishedBySlug($slug);
        if (! $post) {
            // "/blog/{slug-danh-muc}" → URL chuẩn của trang danh mục (301, tránh trùng lặp nội dung).
            $category = BlogCategory::query()->where('slug', $slug)->first();

            return $category
                ? redirect('/blog?danh-muc='.$category->slug, 301)
                : $this->notFound();
        }

        $page = $this->pages->post($post, $request);
        $body = View::make('blog.show', ['post' => $page])->render();

        return $this->html($this->spa->render($this->seo->toHeadHtml($page['seo']), $body));
    }

    public function sitemap(): Response
    {
        $posts = BlogPost::query()->published()->latest('published_at')->get(['slug', 'canonical_url', 'updated_at', 'published_at', 'thumbnail_url', 'title']);
        $latest = $posts->max('updated_at');

        $xml = View::make('blog.sitemap', [
            'blog' => $this->blog,
            'posts' => $posts,
            'latest' => $latest,
        ])->render();

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /dashboard',
            'Disallow: /projects/',
            'Disallow: /dev/',
            '',
            'Sitemap: '.$this->blog->siteUrl('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function html(string $html, int $status = 200): Response
    {
        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age=60',
        ]);
    }

    /** 404 thật (không phải soft-404) nhưng vẫn chạy SPA để người dùng thấy trang lỗi thân thiện. */
    private function notFound(): Response
    {
        $head = '<title data-seo="server">Không tìm thấy trang | '.e(config('blog.site_name')).'</title>'
            .'<meta data-seo="server" name="robots" content="noindex, follow">';
        $body = '<main style="padding:48px 16px;text-align:center"><h1>Không tìm thấy bài viết</h1><p><a href="/blog">Quay lại Blog</a></p></main>';

        return $this->html($this->spa->render($head, $body), 404);
    }
}

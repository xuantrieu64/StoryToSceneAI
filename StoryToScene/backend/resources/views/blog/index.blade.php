{{-- Danh sách bài viết render sẵn cho bot / trình duyệt chưa chạy JS. React thay thế khi khởi động. --}}
<main>
  <h1>{{ $title }}</h1>
  <p>{{ $seo['description'] }}</p>

  <ul>
    @foreach ($posts as $post)
      <li>
        <article>
          <h2><a href="/blog/{{ $post->slug }}">{{ $post->title }}</a></h2>
          <p>
            @if ($post->category) <span>{{ $post->category->name }}</span> · @endif
            <time datetime="{{ $post->published_at?->toAtomString() }}">{{ $post->published_at?->format('d/m/Y') }}</time>
          </p>
          <p>{{ $post->excerpt }}</p>
        </article>
      </li>
    @endforeach
  </ul>

  @if ($posts->lastPage() > 1)
    <nav aria-label="Phân trang">
      @if ($posts->currentPage() > 1)
        <a rel="prev" href="/blog?{{ http_build_query(array_filter(['danh-muc' => $category?->slug, 'trang' => $posts->currentPage() - 1 > 1 ? $posts->currentPage() - 1 : null])) }}">Trang trước</a>
      @endif
      @if ($posts->hasMorePages())
        <a rel="next" href="/blog?{{ http_build_query(array_filter(['danh-muc' => $category?->slug, 'trang' => $posts->currentPage() + 1])) }}">Trang sau</a>
      @endif
    </nav>
  @endif
</main>

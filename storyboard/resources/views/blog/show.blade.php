{{-- Nội dung bài viết render sẵn cho bot / trình duyệt chưa chạy JS. React thay thế khi khởi động. --}}
<main>
  <nav aria-label="Breadcrumb">
    <ol>
      @foreach ($post['seo']['breadcrumbs'] as $crumb)
        <li>
          @if ($loop->last)
            <span aria-current="page">{{ $crumb['name'] }}</span>
          @else
            <a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a>
          @endif
        </li>
      @endforeach
    </ol>
  </nav>

  <article>
    <header>
      @if ($post['category'])
        <p><a href="/blog?danh-muc={{ $post['category']['slug'] }}">{{ $post['category']['name'] }}</a></p>
      @endif
      <h1>{{ $post['title'] }}</h1>
      <p>{{ $post['excerpt'] }}</p>
      <p>
        @if ($post['author']) <span>{{ $post['author']['name'] }}</span> · @endif
        <time datetime="{{ $post['published_at'] }}">{{ \Illuminate\Support\Carbon::parse($post['published_at'])->format('d/m/Y') }}</time>
        · {{ $post['reading_minutes'] }} phút đọc
      </p>
      @if ($post['thumbnail_url'])
        <img src="{{ $post['thumbnail_url'] }}" alt="{{ $post['thumbnail_alt'] }}">
      @endif
    </header>

    @if (count($post['toc']) > 1)
      <nav aria-label="Mục lục">
        <h2>Mục lục</h2>
        <ol>
          @foreach ($post['toc'] as $item)
            <li><a href="#{{ $item['id'] }}">{{ $item['text'] }}</a></li>
          @endforeach
        </ol>
      </nav>
    @endif

    {{-- HTML đã được BlogContentRenderer lọc an toàn (loại HTML thô, chặn link nguy hiểm). --}}
    <div>{!! $post['content_html'] !!}</div>

    @if (count($post['tags']))
      <ul aria-label="Thẻ">
        @foreach ($post['tags'] as $tag)
          <li><a href="/blog?the={{ $tag['slug'] }}">#{{ $tag['name'] }}</a></li>
        @endforeach
      </ul>
    @endif
  </article>

  @if (count($post['related']))
    <aside aria-label="Bài viết liên quan">
      <h2>Bài viết liên quan</h2>
      <ul>
        @foreach ($post['related'] as $item)
          <li><a href="{{ $item['url'] }}">{{ $item['title'] }}</a> – {{ $item['excerpt'] }}</li>
        @endforeach
      </ul>
    </aside>
  @endif

  <p><a href="/blog">← Tất cả bài viết</a></p>
</main>

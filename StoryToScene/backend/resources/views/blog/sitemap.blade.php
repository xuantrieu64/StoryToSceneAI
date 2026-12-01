{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <url>
    <loc>{{ $blog->siteUrl('/') }}</loc>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>{{ $blog->siteUrl('/blog') }}</loc>
    @if ($latest)<lastmod>{{ $latest->toAtomString() }}</lastmod>@endif
    <changefreq>daily</changefreq>
    <priority>0.8</priority>
  </url>
  <url>
    <loc>{{ $blog->siteUrl('/tutorials') }}</loc>
    <changefreq>monthly</changefreq>
    <priority>0.6</priority>
  </url>
@foreach ($posts as $post)
@php($loc = $blog->canonicalUrl($post))
@continue(! str_starts_with($loc, $blog->siteUrl('/')))
  <url>
    <loc>{{ $loc }}</loc>
    <lastmod>{{ ($post->updated_at ?? $post->published_at)->toAtomString() }}</lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.7</priority>
    @if ($post->thumbnail_url)
    <image:image>
      <image:loc>{{ $blog->absoluteImage($post->thumbnail_url) }}</image:loc>
      <image:title>{{ $post->title }}</image:title>
    </image:image>
    @endif
  </url>
@endforeach
</urlset>

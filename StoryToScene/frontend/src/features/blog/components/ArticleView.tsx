import { ArrowLeft, CalendarDays, Clock3 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Container } from '@/features/home/components/shared/Container'
import type { BlogPostDetail } from '../api/blog-api'
import { blogListPath, formatBlogDate } from '../lib/format'
import { ArticleContent } from './ArticleContent'
import { BlogCard } from './BlogCard'
import { Breadcrumbs } from './Breadcrumbs'
import { ShareButtons } from './ShareButtons'
import { TableOfContents } from './TableOfContents'

/** Thân trang bài viết (dùng cho trang công khai và chế độ xem trước trong quản trị). */
export function Article({ post, preview = false }: { post: BlogPostDetail; preview?: boolean }) {
  const modified = post.updated_at && post.published_at && new Date(post.updated_at).getTime() - new Date(post.published_at).getTime() > 86_400_000
  const shareUrl = post.seo?.canonical || (typeof window !== 'undefined' ? window.location.href : '')

  return (
    <>
      <article>
        <Container className="pt-6 lg:pt-10">
          <div className="mx-auto max-w-5xl">
            <Breadcrumbs
              items={[
                { name: 'Trang chủ', to: '/' },
                { name: 'Blog', to: '/blog' },
                ...(post.category ? [{ name: post.category.name, to: blogListPath({ category: post.category.slug }) }] : []),
                { name: post.title },
              ]}
            />

            <header className="mt-6 max-w-3xl lg:mt-8">
              {post.category && (
                <Link
                  to={blogListPath({ category: post.category.slug })}
                  className="inline-flex rounded-full bg-jade-50 px-3 py-1 text-xs leading-4 font-semibold text-jade-700 ring-1 ring-jade-100 hover:bg-jade-100"
                >
                  {post.category.name}
                </Link>
              )}
              <h1 className="mt-4 text-[clamp(1.75rem,5.5vw,2.75rem)] leading-[1.18] font-bold tracking-[-0.025em] text-slate-900">{post.title}</h1>
              <p className="mt-4 text-lg leading-8 text-slate-600 max-sm:text-base max-sm:leading-7">{post.excerpt}</p>

              <div className="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 text-sm leading-5 text-slate-500">
                {post.author && (
                  <span className="flex items-center gap-2.5">
                    <span aria-hidden="true" className="grid size-9 place-items-center rounded-full bg-jade-100 text-sm font-bold text-jade-700">
                      {post.author.name.trim().charAt(0).toUpperCase()}
                    </span>
                    <span className="font-semibold text-slate-800">{post.author.name}</span>
                  </span>
                )}
                <span className="flex items-center gap-1.5">
                  <CalendarDays aria-hidden="true" className="size-4 text-slate-400" />
                  <time dateTime={post.published_at}>{formatBlogDate(post.published_at)}</time>
                </span>
                <span className="flex items-center gap-1.5">
                  <Clock3 aria-hidden="true" className="size-4 text-slate-400" />
                  {post.reading_minutes} phút đọc
                </span>
                {modified && (
                  <span className="text-xs text-slate-400">
                    Cập nhật <time dateTime={post.updated_at}>{formatBlogDate(post.updated_at)}</time>
                  </span>
                )}
              </div>
            </header>

            {post.thumbnail_url && (
              <figure className="mt-8 lg:mt-10">
                <img
                  src={post.thumbnail_url}
                  alt={post.thumbnail_alt}
                  width={1280}
                  height={720}
                  fetchPriority="high"
                  decoding="async"
                  className="aspect-[16/9] w-full rounded-2xl bg-slate-100 object-cover shadow-[0_30px_60px_-35px_rgb(15_23_42/0.45)] sm:rounded-3xl"
                />
              </figure>
            )}

            <div className="mt-8 grid grid-cols-1 gap-10 lg:mt-12 lg:grid-cols-[minmax(0,1fr)_240px] lg:gap-14">
              <div className="min-w-0">
                <div className="mb-8 lg:hidden">
                  <TableOfContents items={post.toc} variant="inline" />
                </div>

                <ArticleContent html={post.content_html} className="max-w-[720px]" />

                {post.tags.length > 0 && (
                  <ul aria-label="Thẻ" className="mt-10 flex max-w-[720px] flex-wrap gap-2">
                    {post.tags.map((tag) => (
                      <li key={tag.id}>
                        <Link to={blogListPath({ tag: tag.slug })} className="inline-flex rounded-full bg-slate-100 px-3 py-1.5 text-[13px] leading-4 font-medium text-slate-600 hover:bg-jade-50 hover:text-jade-700">
                          #{tag.name}
                        </Link>
                      </li>
                    ))}
                  </ul>
                )}

                <div className="mt-8 flex max-w-[720px] flex-col-reverse gap-5 border-t border-slate-100 pt-6 sm:flex-row sm:items-center sm:justify-between">
                  <Link to="/blog" className="inline-flex w-fit items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold text-jade-700 ring-1 ring-jade-200 transition-colors hover:bg-jade-50">
                    <ArrowLeft aria-hidden="true" className="size-4" /> Danh sách bài viết
                  </Link>
                  {!preview && <ShareButtons url={shareUrl} title={post.title} />}
                </div>
              </div>

              <aside className="hidden lg:block">
                <div className="sticky top-24 flex flex-col gap-8">
                  <TableOfContents items={post.toc} variant="sidebar" />
                  {!preview && <ShareButtons url={shareUrl} title={post.title} className="border-t border-slate-100 pt-6" />}
                </div>
              </aside>
            </div>
          </div>
        </Container>
      </article>

      {post.related.length > 0 && (
        <section aria-labelledby="related-title" className="mt-16 border-t border-slate-100 bg-slate-50/70 py-14 lg:mt-20 lg:py-20">
          <Container>
            <div className="flex flex-wrap items-end justify-between gap-4">
              <h2 id="related-title" className="text-2xl leading-8 font-bold tracking-[-0.02em] text-slate-900 sm:text-[28px] sm:leading-9">
                Bài viết liên quan
              </h2>
              <Link to="/blog" className="text-sm font-semibold text-jade-700 hover:underline">
                Xem tất cả
              </Link>
            </div>
            <ul className="mt-8 grid grid-cols-1 gap-5 md:grid-cols-3 lg:gap-8">
              {post.related.map((item) => (
                <li key={item.id}>
                  <BlogCard post={item} />
                </li>
              ))}
            </ul>
          </Container>
        </section>
      )}
    </>
  )
}

export function ArticleSkeleton() {
  return (
    <Container className="pt-6 lg:pt-10">
      <div aria-hidden="true" className="mx-auto max-w-5xl animate-pulse">
        <div className="h-4 w-56 rounded bg-slate-100" />
        <div className="mt-8 h-6 w-28 rounded-full bg-slate-100" />
        <div className="mt-5 h-10 w-11/12 max-w-3xl rounded bg-slate-100" />
        <div className="mt-3 h-10 w-2/3 max-w-2xl rounded bg-slate-100" />
        <div className="mt-6 h-5 w-full max-w-2xl rounded bg-slate-100" />
        <div className="mt-10 aspect-[16/9] w-full rounded-3xl bg-slate-100" />
        <div className="mt-10 flex max-w-[720px] flex-col gap-3">
          {Array.from({ length: 6 }, (_, i) => (
            <div key={i} className="h-4 rounded bg-slate-100" style={{ width: `${90 - (i % 3) * 12}%` }} />
          ))}
        </div>
      </div>
    </Container>
  )
}


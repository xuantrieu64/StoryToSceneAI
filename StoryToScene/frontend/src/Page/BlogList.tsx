import type { ReactNode } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, RotateCw, X } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import { cn } from '@/lib/utils'
import { blogKeys, fetchBlogCategories, fetchBlogPosts, isApiNotFound, shouldRetryBlogQuery, type BlogListParams } from '@/features/blog/api/blog-api'
import { BlogCard, BlogCardSkeleton } from '@/features/blog/components/BlogCard'
import { Breadcrumbs } from '@/features/blog/components/Breadcrumbs'
import { blogListPath } from '@/features/blog/lib/format'
import { useT } from '@/i18n'
import { useSeo } from '@/features/blog/lib/use-seo'
import { Container } from '@/features/home/components/shared/Container'
import { SiteFooter } from '@/features/home/components/SiteFooter'
import { SiteHeader } from '@/features/home/components/SiteHeader'

const PER_PAGE = 9

/** Trang danh sách bài viết – /blog (?danh-muc=…&the=…&trang=…). */
function BlogList() {
  const [searchParams] = useSearchParams()
  const t = useT()
  const b = t.blog
  const category = searchParams.get('danh-muc') || undefined
  const tag = searchParams.get('the') || undefined
  const page = Math.max(1, Number(searchParams.get('trang')) || 1)

  const params: BlogListParams = { category, tag, page, per_page: PER_PAGE }
  const posts = useQuery({
    queryKey: blogKeys.list(params),
    queryFn: ({ signal }) => fetchBlogPosts(params, signal),
    placeholderData: keepPreviousData,
    staleTime: 60_000,
    // 4xx (vd. danh mục/thẻ không tồn tại) không thử lại; lỗi mạng/5xx thử lại 1 lần rồi hiện nút "Thử lại".
    retry: shouldRetryBlogQuery,
  })
  const categories = useQuery({ queryKey: blogKeys.categories, queryFn: fetchBlogCategories, staleTime: 5 * 60_000 })

  useSeo(posts.data?.seo)

  // Chỉ là "không tìm thấy" khi ĐANG lọc và API xác nhận danh mục/thẻ không tồn tại.
  // /blog không lọc thì mọi lỗi đều là lỗi tải dữ liệu (kết nối, máy chủ…), không phải lỗi danh mục.
  const filtering = Boolean(category || tag)
  const notFound = filtering && isApiNotFound(posts.error)
  const title = posts.data?.category?.name ?? b.defaultTitle
  const description =
    posts.data?.category?.description ??
    b.defaultDescription
  const visibleCategories = (categories.data ?? []).filter((c) => c.posts_count > 0)
  const meta = posts.data?.meta

  return (
    <div className="flex min-h-svh flex-col bg-white font-sans text-slate-900">
      <SiteHeader page="blog" />
      <main id="main-content" className="flex-1">
        <section className="border-b border-slate-100 bg-gradient-to-b from-jade-50/70 to-white pt-8 pb-10 lg:pt-12 lg:pb-14">
          <Container>
            <Breadcrumbs
              items={[{ name: b.home, to: '/' }, { name: b.blog, to: category || tag ? '/blog' : undefined }, ...(posts.data?.category ? [{ name: posts.data.category.name }] : [])]}
            />
            <p className="mt-6 text-xs leading-4 font-semibold tracking-[0.12em] text-jade-600 uppercase">{b.eyebrow}</p>
            <h1 className="mt-3 max-w-3xl text-[clamp(1.875rem,6vw,2.75rem)] leading-[1.15] font-bold tracking-[-0.03em] text-slate-900">{title}</h1>
            <p className="mt-4 max-w-2xl text-base leading-7 text-slate-600">{description}</p>

            {visibleCategories.length > 0 && (
              <nav aria-label={b.categoriesNav} className="-mx-4 mt-8 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden">
                <ul className="flex w-max gap-2 sm:w-auto sm:flex-wrap">
                  <li>
                    <CategoryChip to="/blog" active={!category}>
                      {b.all}
                    </CategoryChip>
                  </li>
                  {visibleCategories.map((c) => (
                    <li key={c.id}>
                      <CategoryChip to={blogListPath({ category: c.slug })} active={category === c.slug}>
                        {c.name} <span className="tabular-nums opacity-60">({c.posts_count})</span>
                      </CategoryChip>
                    </li>
                  ))}
                </ul>
              </nav>
            )}

            {posts.data?.tag && (
              <p className="mt-4 inline-flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-sm leading-5 text-slate-700 ring-1 ring-slate-200">
                {b.tagLabel} <strong className="font-semibold text-jade-700">#{posts.data.tag.name}</strong>
                <Link to={blogListPath({ category })} aria-label={b.clearTag} className="rounded-full p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                  <X aria-hidden="true" className="size-3.5" />
                </Link>
              </p>
            )}
          </Container>
        </section>

        <Container className="py-10 lg:py-14">
          {notFound ? (
            <EmptyState
              title={category ? b.categoryNotFound : b.tagNotFound}
              description={b.filterMissing(Boolean(category), category ?? tag ?? '')}
              action={
                <Link to="/blog" className="inline-flex items-center gap-2 rounded-full bg-jade-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-jade-700">
                  <ChevronLeft aria-hidden="true" className="size-4" /> {b.viewAll}
                </Link>
              }
            />
          ) : posts.isError ? (
            <EmptyState
              title={b.loadFailedTitle}
              description={b.loadFailedBody}
              action={
                <button
                  type="button"
                  onClick={() => posts.refetch()}
                  disabled={posts.isFetching}
                  aria-busy={posts.isFetching}
                  className="inline-flex items-center gap-2 rounded-full bg-jade-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-jade-700 disabled:cursor-wait disabled:opacity-70"
                >
                  <RotateCw aria-hidden="true" className={cn('size-4', posts.isFetching && 'animate-spin')} /> {posts.isFetching ? t.common.retrying : t.common.retry}
                </button>
              }
            />
          ) : posts.data && posts.data.data.length === 0 ? (
            <EmptyState title={b.emptyTitle} description={b.emptyBody} />
          ) : (
            <>
              <ul className={cn('grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3 lg:gap-8', posts.isPlaceholderData && 'opacity-60 transition-opacity')} aria-busy={posts.isPending || posts.isFetching}>
                {posts.isPending
                  ? Array.from({ length: 6 }, (_, i) => (
                      <li key={i}>
                        <BlogCardSkeleton />
                      </li>
                    ))
                  : posts.data.data.map((post, index) => (
                      <li key={post.id}>
                        <BlogCard post={post} headingLevel="h2" eager={index < 3 && page === 1} />
                      </li>
                    ))}
              </ul>

              {meta && meta.last_page > 1 && (
                <nav aria-label={b.pagination} className="mt-12 flex items-center justify-center gap-2">
                  <PageLink to={meta.current_page > 1 ? blogListPath({ category, tag, page: meta.current_page - 1 }) : undefined} label={b.prevPage}>
                    <ChevronLeft aria-hidden="true" className="size-4" />
                  </PageLink>
                  {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((n) => (
                    <PageLink key={n} to={blogListPath({ category, tag, page: n })} label={b.page(n)} current={n === meta.current_page}>
                      {n}
                    </PageLink>
                  ))}
                  <PageLink to={meta.current_page < meta.last_page ? blogListPath({ category, tag, page: meta.current_page + 1 }) : undefined} label={b.nextPage}>
                    <ChevronRight aria-hidden="true" className="size-4" />
                  </PageLink>
                </nav>
              )}
            </>
          )}
        </Container>
      </main>
      <SiteFooter onHomePage={false} />
    </div>
  )
}

function CategoryChip({ to, active, children }: { to: string; active: boolean; children: ReactNode }) {
  return (
    <Link
      to={to}
      aria-current={active ? 'page' : undefined}
      className={cn(
        'inline-flex h-9 items-center gap-1 rounded-full px-4 text-sm leading-5 font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none',
        active ? 'bg-jade-600 text-white shadow-[0_6px_16px_-8px_rgb(0_152_101/0.7)]' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-jade-50 hover:text-jade-700',
      )}
    >
      {children}
    </Link>
  )
}

function PageLink({ to, label, current, children }: { to?: string; label: string; current?: boolean; children: ReactNode }) {
  const className = cn(
    'inline-flex size-10 items-center justify-center rounded-full text-sm font-semibold tabular-nums transition-colors',
    current ? 'bg-jade-600 text-white' : 'text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50',
    !to && 'pointer-events-none opacity-40',
  )
  if (!to) {
    return (
      <span aria-disabled="true" aria-label={label} className={className}>
        {children}
      </span>
    )
  }
  return (
    <Link to={to} aria-label={label} aria-current={current ? 'page' : undefined} className={className} onClick={() => window.scrollTo({ top: 0 })}>
      {children}
    </Link>
  )
}

function EmptyState({ title, description, action }: { title: string; description: string; action?: ReactNode }) {
  const viewAll = useT().blog.viewAll
  return (
    <div className="mx-auto flex max-w-md flex-col items-center rounded-2xl border border-dashed border-slate-200 px-6 py-14 text-center">
      <h2 className="text-lg leading-7 font-bold text-slate-900">{title}</h2>
      <p className="mt-2 text-sm leading-6 text-slate-500">{description}</p>
      <div className="mt-6">
        {action ?? (
          <Link to="/blog" className="text-sm font-semibold text-jade-700 hover:underline">
            {viewAll}
          </Link>
        )}
      </div>
    </div>
  )
}

export default BlogList

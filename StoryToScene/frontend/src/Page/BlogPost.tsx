import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, RefreshCw } from 'lucide-react'
import { Link, Navigate, useParams } from 'react-router-dom'
import { blogKeys, fetchBlogCategories, fetchBlogPost, isApiNotFound, shouldRetryBlogQuery } from '@/features/blog/api/blog-api'
import { Article, ArticleSkeleton } from '@/features/blog/components/ArticleView'
import { blogListPath } from '@/features/blog/lib/format'
import { cn } from '@/lib/utils'
import { useSeo } from '@/features/blog/lib/use-seo'
import { Container } from '@/features/home/components/shared/Container'
import { SiteFooter } from '@/features/home/components/SiteFooter'
import { SiteHeader } from '@/features/home/components/SiteHeader'
import { useT } from '@/i18n'

/** Trang chi tiết bài viết – /blog/:slug */
function BlogPost() {
  const t = useT()
  const { slug = '' } = useParams()
  // "/blog/{slug-danh-muc}" là slug danh mục chứ không phải bài → chuyển sang trang lọc danh mục,
  // không gọi API bài viết (tránh 404 thừa). Danh sách danh mục thường đã có sẵn trong cache từ trang /blog.
  const categories = useQuery({ queryKey: blogKeys.categories, queryFn: fetchBlogCategories, staleTime: 5 * 60_000 })
  const categoryMatch = categories.data?.find((c) => c.slug === slug)
  const { data: post, error, isPending, isFetching, refetch } = useQuery({
    queryKey: blogKeys.post(slug),
    queryFn: ({ signal }) => fetchBlogPost(slug, signal),
    enabled: !categories.isPending && !categoryMatch,
    staleTime: 5 * 60_000,
    retry: shouldRetryBlogQuery,
  })
  const notFound = isApiNotFound(error)

  useSeo(post?.seo)

  if (categoryMatch) return <Navigate to={blogListPath({ category: categoryMatch.slug })} replace />

  return (
    <div className="flex min-h-svh flex-col bg-white font-sans text-slate-900">
      <SiteHeader page="blog" />
      <main id="main-content" className="flex-1">
        {post ? (
          <Article post={post} />
        ) : isPending ? (
          <ArticleSkeleton />
        ) : (
          <Container className="py-20">
            <div className="mx-auto flex max-w-md flex-col items-center text-center">
              <h1 className="text-2xl leading-8 font-bold text-slate-900">{notFound ? t.blog.postNotFoundTitle : t.blog.loadFailedTitle}</h1>
              <p className="mt-3 text-sm leading-6 text-slate-500">
                {notFound ? t.blog.postNotFoundBody : t.blog.loadFailedBody}
              </p>
              <div className="mt-6 flex flex-wrap justify-center gap-3">
                {!notFound && (
                  <button
                    type="button"
                    onClick={() => refetch()}
                    disabled={isFetching}
                    aria-busy={isFetching}
                    className="inline-flex items-center gap-2 rounded-full bg-jade-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-jade-700 disabled:cursor-wait disabled:opacity-70"
                  >
                    <RefreshCw aria-hidden="true" className={cn('size-4', isFetching && 'animate-spin')} /> {isFetching ? t.common.retrying : t.common.retry}
                  </button>
                )}
                <Link to="/blog" className="inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold text-jade-700 ring-1 ring-jade-200 hover:bg-jade-50">
                  <ArrowLeft aria-hidden="true" className="size-4" /> {t.blog.backToList}
                </Link>
              </div>
            </div>
          </Container>
        )}
      </main>
      <SiteFooter onHomePage={false} />
    </div>
  )
}

export default BlogPost

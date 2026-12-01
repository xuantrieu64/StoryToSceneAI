import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, RefreshCw } from 'lucide-react'
import { Link, Navigate, useParams } from 'react-router-dom'
import { blogKeys, fetchBlogCategories, fetchBlogPost, isApiNotFound } from '@/features/blog/api/blog-api'
import { Article, ArticleSkeleton } from '@/features/blog/components/ArticleView'
import { blogListPath } from '@/features/blog/lib/format'
import { useSeo } from '@/features/blog/lib/use-seo'
import { Container } from '@/features/home/components/shared/Container'
import { SiteFooter } from '@/features/home/components/SiteFooter'
import { SiteHeader } from '@/features/home/components/SiteHeader'

/** Trang chi tiết bài viết – /blog/:slug */
function BlogPost() {
  const { slug = '' } = useParams()
  // "/blog/{slug-danh-muc}" là slug danh mục chứ không phải bài → chuyển sang trang lọc danh mục,
  // không gọi API bài viết (tránh 404 thừa). Danh sách danh mục thường đã có sẵn trong cache từ trang /blog.
  const categories = useQuery({ queryKey: blogKeys.categories, queryFn: fetchBlogCategories, staleTime: 5 * 60_000 })
  const categoryMatch = categories.data?.find((c) => c.slug === slug)
  const { data: post, error, isPending, refetch } = useQuery({
    queryKey: blogKeys.post(slug),
    queryFn: () => fetchBlogPost(slug),
    enabled: !categories.isPending && !categoryMatch,
    staleTime: 5 * 60_000,
    retry: (count, err) => !isApiNotFound(err) && count < 2,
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
              <h1 className="text-2xl leading-8 font-bold text-slate-900">{notFound ? 'Không tìm thấy bài viết' : 'Chưa tải được bài viết'}</h1>
              <p className="mt-3 text-sm leading-6 text-slate-500">
                {notFound ? 'Bài viết có thể đã bị gỡ hoặc đường dẫn không chính xác.' : 'Kết nối tới máy chủ gặp sự cố. Vui lòng thử lại.'}
              </p>
              <div className="mt-6 flex flex-wrap justify-center gap-3">
                {!notFound && (
                  <button type="button" onClick={() => refetch()} className="inline-flex items-center gap-2 rounded-full bg-jade-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-jade-700">
                    <RefreshCw aria-hidden="true" className="size-4" /> Thử lại
                  </button>
                )}
                <Link to="/blog" className="inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold text-jade-700 ring-1 ring-jade-200 hover:bg-jade-50">
                  <ArrowLeft aria-hidden="true" className="size-4" /> Danh sách bài viết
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

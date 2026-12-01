import { useQuery } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { sectionIds } from '@/config/site-links'
import { blogKeys, fetchBlogPosts } from '@/features/blog/api/blog-api'
import { BlogCard, BlogCardSkeleton } from '@/features/blog/components/BlogCard'
import { homeButton } from './shared/button-styles'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'

const HOME_POST_COUNT = 3

/** Khối "Góc điện ảnh & Kinh nghiệm chuyển thể" – 3 bài mới nhất đã xuất bản. */
export function BlogSection() {
  const params = { per_page: HOME_POST_COUNT }
  const { data, isPending, isError } = useQuery({
    queryKey: blogKeys.list(params),
    queryFn: () => fetchBlogPosts(params),
    staleTime: 5 * 60_000,
  })

  // Không có bài (hoặc lỗi tải) thì ẩn cả khối thay vì để vùng trống trên trang chủ.
  if (isError || (data && data.data.length === 0)) return null

  const total = data?.meta.total ?? 0

  return (
    <section id={sectionIds.blog} aria-labelledby="blog-title" className="border-t border-slate-100 bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="blog-title"
          layout="split"
          eyebrow="Học viện biên kịch & điện ảnh AI"
          title="Góc điện ảnh & Kinh nghiệm chuyển thể"
          description="Cập nhật mẹo viết kịch bản, kỹ thuật phân rã nhịp truyện và xu hướng ứng dụng AI trong quy trình tiền kỳ sản xuất phim."
        />
        <ul className="mt-10 grid grid-cols-1 gap-5 md:grid-cols-3 lg:mt-12 lg:gap-8" aria-busy={isPending}>
          {isPending
            ? Array.from({ length: HOME_POST_COUNT }, (_, i) => (
                <li key={i}>
                  <BlogCardSkeleton />
                </li>
              ))
            : data.data.map((post) => (
                <li key={post.id}>
                  <BlogCard post={post} />
                </li>
              ))}
        </ul>
        <div className="mt-10 flex justify-center">
          <Link to="/blog" className={homeButton({ variant: 'soft', size: 'sm', className: 'rounded-full px-6 text-xs' })}>
            {total > HOME_POST_COUNT ? `Xem toàn bộ ${total} bài viết chuyên sâu` : 'Xem tất cả bài viết'}
            <ArrowRight aria-hidden="true" className="!size-3.5" />
          </Link>
        </div>
      </Container>
    </section>
  )
}

import { ArrowRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import type { BlogPostCard } from '../api/blog-api'
import { useT } from '@/i18n'
import { cardLabel, formatBlogDate } from '../lib/format'

type BlogCardProps = {
  post: BlogPostCard
  /** Cấp heading của tiêu đề thẻ (h3 trong section trang chủ, h2 ở trang danh sách). */
  headingLevel?: 'h2' | 'h3'
  /** Ảnh đầu tiên trên trang danh sách nên tải sớm (cải thiện LCP). */
  eager?: boolean
}

/** Thẻ bài viết – giữ nguyên thiết kế khối "Góc điện ảnh" trên trang chủ. */
export function BlogCard({ post, headingLevel: Heading = 'h3', eager = false }: BlogCardProps) {
  const readMore = useT().blog.readMore
  return (
    <article className="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs transition-shadow focus-within:ring-2 focus-within:ring-jade-500/40 hover:shadow-lg">
      <div className="relative aspect-[16/9] overflow-hidden bg-slate-900">
        {post.thumbnail_url && (
          <img
            src={post.thumbnail_url}
            alt={post.thumbnail_alt}
            width={640}
            height={360}
            loading={eager ? 'eager' : 'lazy'}
            decoding="async"
            {...(eager ? { fetchPriority: 'high' as const } : {})}
            className="size-full object-cover transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none"
          />
        )}
        <span className="absolute top-3 left-3 rounded-md bg-black/60 px-2 py-1 text-[11px] leading-4 font-medium text-jade-100 backdrop-blur-sm">
          {cardLabel(post.category?.name, post.reading_minutes)}
        </span>
      </div>
      <div className="flex flex-1 flex-col p-5 lg:p-6">
        <p className="text-[11px] leading-4 font-medium tracking-[0.06em] text-slate-400 uppercase">
          <time dateTime={post.published_at}>{formatBlogDate(post.published_at)}</time>
        </p>
        <Heading className="mt-2 text-[17px] leading-6 font-bold text-slate-900">
          {/* Link phủ toàn thẻ: bấm vào ảnh/tiêu đề đều mở bài */}
          <Link to={post.url} className="outline-none after:absolute after:inset-0 after:content-['']">
            {post.title}
          </Link>
        </Heading>
        <p className="mt-2 flex-1 text-[13px] leading-5 text-slate-500">{post.excerpt}</p>
        <span aria-hidden="true" className="mt-6 inline-flex w-fit items-center gap-1 text-xs leading-4 font-semibold text-jade-600 group-hover:underline">
          {readMore} <ArrowRight className="size-3" />
        </span>
      </div>
    </article>
  )
}

/** Khung chờ khi đang tải (giữ đúng kích thước thẻ để không nhảy bố cục). */
export function BlogCardSkeleton() {
  return (
    <div aria-hidden="true" className="flex h-full animate-pulse flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white">
      <div className="aspect-[16/9] bg-slate-100" />
      <div className="flex flex-1 flex-col gap-3 p-5 lg:p-6">
        <div className="h-3 w-24 rounded bg-slate-100" />
        <div className="h-5 w-11/12 rounded bg-slate-100" />
        <div className="h-5 w-2/3 rounded bg-slate-100" />
        <div className="h-3 w-full rounded bg-slate-100" />
        <div className="h-3 w-4/5 rounded bg-slate-100" />
      </div>
    </div>
  )
}

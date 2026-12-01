import type { MouseEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { cn } from '@/lib/utils'
import './article-content.css'

type ArticleContentProps = {
  /** HTML đã được server lọc an toàn (BlogContentRenderer: loại HTML thô, chặn link nguy hiểm). */
  html: string
  className?: string
}

/** Nội dung bài viết. Link nội bộ (/blog/...) điều hướng trong SPA, không tải lại trang. */
export function ArticleContent({ html, className }: ArticleContentProps) {
  const navigate = useNavigate()

  const onClick = (event: MouseEvent<HTMLDivElement>) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    const anchor = (event.target as HTMLElement).closest('a')
    const href = anchor?.getAttribute('href')
    if (!anchor || !href || anchor.target === '_blank') return

    if (href.startsWith('#')) {
      // Neo trong bài: cuộn mượt và cập nhật URL, không đẩy lịch sử mới mỗi lần bấm.
      const target = document.getElementById(decodeURIComponent(href.slice(1)))
      if (target) {
        event.preventDefault()
        target.scrollIntoView({ behavior: 'smooth', block: 'start' })
        window.history.replaceState(null, '', href)
      }
      return
    }
    if (href.startsWith('/') && !href.startsWith('//') && !href.startsWith('/storage/')) {
      event.preventDefault()
      navigate(href)
    }
  }

  return (
    // onClick chỉ ủy quyền click của các thẻ <a> bên trong (bàn phím vẫn dùng Enter trên link như thường).
    <div className={cn('article-content', className)} onClick={onClick} dangerouslySetInnerHTML={{ __html: html }} />
  )
}

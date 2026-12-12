import { Star } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'

/** Avatar chữ cái đầu (chưa có ảnh chân dung thật từ Figma). */
function InitialsAvatar({ name }: { name: string }) {
  const parts = name.trim().split(/\s+/)
  const initials = (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  return (
    <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-full bg-slate-800 text-sm font-semibold text-white ring-2 ring-white">
      {initials}
    </span>
  )
}

export function TestimonialsSection() {
  return (
    <section id={sectionIds.testimonials} aria-labelledby="testimonials-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="testimonials-title"
          eyebrow="Đánh giá từ cộng đồng sáng tạo"
          title="Được tin dùng bởi hơn 4.200+ tác giả & nhà làm phim độc lập"
          description="Lắng nghe chia sẻ từ những người đã biến trang sách thành những thước phim điện ảnh đầu tay cùng StoryToScene."
          className="max-w-3xl"
        />
        <ul className="mt-10 grid grid-cols-1 gap-5 md:grid-cols-3 lg:mt-14 lg:gap-8">
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label="Đánh giá 5 trên 5 sao">
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">"Trước đây tiền kỳ một kịch bản phim ngắn 15 phút tốn của tôi ít nhất 3 tuần bóc tách từng chi tiết. Với StoryToScene, tôi chỉ cần dán chương truyện vào là có ngay phân cảnh với góc máy gợi ý chính xác đến kinh ngạc. Tiết kiệm cả tuần làm việc với DOP!"</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Trần Hoàng Nam" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Trần Hoàng Nam</span>
                  <span className="text-xs leading-4 text-slate-500">Đạo diễn độc lập • Phim ngắn <em className="not-italic">Đêm Mất Tích</em></span>
                </span>
              </figcaption>
            </figure>
          </li>
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label="Đánh giá 5 trên 5 sao">
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">"Viết tiểu thuyết mạng quen lối miêu tả nội tâm dài dòng, tôi từng rất chật vật khi chuyển thể sang kịch bản thoại. Thuật toán Auteur AI giữ được trọn vẹn hồn cốt của nhân vật nhưng lọc thoại cực kỳ sắc bén, súc tích chuẩn nhịp phim."</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Lê Mai Chi" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Lê Mai Chi</span>
                  <span className="text-xs leading-4 text-slate-500">Tác giả tiểu thuyết • Webtoon <em className="not-italic">Hẹn Ước Mùa Hạ</em></span>
                </span>
              </figcaption>
            </figure>
          </li>
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label="Đánh giá 5 trên 5 sao">
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">"Điều khiến cả team sản xuất bất ngờ là khả năng xuất trực tiếp file Final Draft (.fdx) chuẩn công nghiệp. Các thông số lens, ánh sáng và phân cảnh được nạp thẳng vào workflow quay mà không phải format lại dòng nào."</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Vũ Đức Huy" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Vũ Đức Huy</span>
                  <span className="text-xs leading-4 text-slate-500">Trưởng nhóm VFX & Sản xuất • Sài Gòn Studio</span>
                </span>
              </figcaption>
            </figure>
          </li>
        </ul>
      </Container>
    </section>
  )
}

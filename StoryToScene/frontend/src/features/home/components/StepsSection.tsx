import { Download, FileCheck2, Video } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'

export function StepsSection() {
  return (
    <section id={sectionIds.steps} aria-labelledby="steps-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading id="steps-title" layout="left" eyebrow="Tối ưu hóa thời gian sản xuất" title="Từ truyện đến kịch bản trong 3 bước" />
        <ol className="mt-10 grid grid-cols-1 gap-5 md:grid-cols-3 lg:mt-12 lg:gap-8">
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-slate-300 transition-colors group-hover:text-jade-500">01</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">Dán văn bản truyện gốc</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">Nhập trực tiếp đường link chương truyện, dán văn bản thô hoặc tải lên tập tin docx/txt với dung lượng xử lý lên tới 50.000 từ mỗi phiên làm việc.</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><FileCheck2 aria-hidden="true" className="size-3.5" />Hỗ trợ mọi định dạng chữ</p>
          </li>
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-jade-500 transition-colors">02</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">AI rà soát &amp; trích sự kiện</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">Thuật toán Auteur lọc bỏ những đoạn miêu tả nội tâm lan man, phân bổ lại nhịp xung đột, gán thẻ góc máy và xác định thời lượng dự kiến cho từng cảnh quay.</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><Video aria-hidden="true" className="size-3.5" />Gợi ý ống kính &amp; ánh sáng</p>
          </li>
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-slate-300 transition-colors group-hover:text-jade-500">03</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">Xuất kịch bản &amp; phân cảnh</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">Tải về bản thảo chuẩn Hollywood hoàn thiện để gửi ngay cho đạo diễn hình ảnh (DOP), diễn viên và ban chủ nhiệm sản xuất mà không cần chỉnh sửa lại font chữ.</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><Download aria-hidden="true" className="size-3.5" />Sẵn sàng quay ngay trên phim trường</p>
          </li>
        </ol>
      </Container>
    </section>
  )
}

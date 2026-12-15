import type { ReactNode } from 'react'
import { ArrowRight } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { cn } from '@/lib/utils'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'

const stepLabel = 'text-[11px] leading-4 font-semibold tracking-[0.06em] uppercase'

type StageCardProps = {
  label: string
  tag: ReactNode
  footer: ReactNode
  highlighted?: boolean
  children: ReactNode
}

function StageCard({ label, tag, footer, highlighted, children }: StageCardProps) {
  return (
    <article
      className={cn(
        'flex h-full flex-col rounded-2xl border p-5 sm:p-6',
        highlighted ? 'border-jade-200 bg-jade-50/60 shadow-[0_10px_30px_-12px_rgb(0_176_116/0.35)]' : 'border-slate-200/80 bg-white',
      )}
    >
      <header className="flex items-center justify-between gap-3 border-b border-slate-200/70 pb-4">
        <h3 className={cn(stepLabel, highlighted ? 'text-jade-600' : 'text-slate-500')}>{label}</h3>
        {tag}
      </header>
      <div className="flex-1 py-5">{children}</div>
      <footer className="flex items-center justify-between gap-3 border-t border-slate-200/70 pt-4">{footer}</footer>
    </article>
  )
}

/**
 * Mũi tên nối giữa các card. Bản thân phần tử này là khoảng cách 24px giữa 2 card
 * (desktop: cột rộng 24px, mobile: hàng cao 24px) và nút tròn nằm chính giữa,
 * nên không đè lên viền hay nội dung card.
 */
function Connector() {
  return (
    <div aria-hidden="true" className="flex h-6 shrink-0 items-center justify-center lg:h-auto lg:w-6">
      <span className="flex size-5 rotate-90 items-center justify-center rounded-full bg-jade-500 text-white shadow-sm lg:rotate-0">
        <ArrowRight className="size-3" strokeWidth={2.5} />
      </span>
    </div>
  )
}

export function PipelineSection() {
  return (
    <section id={sectionIds.pipeline} aria-labelledby="pipeline-title" className="border-y border-slate-100 bg-slate-50 py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="pipeline-title"
          eyebrow="Quy trình biến đổi thông minh"
          title="Dán truyện vào, nhận lại kịch bản"
          description="Hệ thống phân tách ngữ nghĩa sâu sắc: nhận diện xung đột kịch bản, chuyển hóa đoạn văn miêu tả rườm rà thành chỉ dẫn máy quay súc tích."
        />

        <div className="mt-10 flex flex-col lg:mt-14 lg:flex-row lg:items-stretch">
          {/* Bước 1 */}
          <div className="min-w-0 lg:flex-1">
            <StageCard
              label="Bước 01 • Văn bản gốc"
              tag={<span className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] leading-4 text-slate-500">Truyện chữ</span>}
              footer={
                <>
                  <span className="text-xs leading-4 text-slate-500">Độ dài: 248 từ</span>
                  <span className="text-xs leading-4 font-semibold text-jade-600">100% đã nạp</span>
                </>
              }
            >
              <blockquote className="space-y-3 rounded-xl border border-slate-200/70 bg-slate-50 p-4 text-[13px] leading-6 text-slate-600 italic">
                <p>"Thành phố lúc nửa đêm chìm trong cơn giông âm ướt. Tiếng còi xe cảnh sát từ xa vọng lại qua các hẻm vắng. Nhật bước chân vội vã, chiếc áo măng tô sũng nước bám chặt lấy vai anh."</p>
                <p>"Anh dừng lại dưới bóng cột đèn cao áp duy nhất còn nhấp nháy, bàn tay run rẩy rút chiếc phong bì niêm phong đỏ từ túi trong. Anh tự nhủ không được quay đầu lại, nhưng tiếng bước chân phía sau ngày một dồn dập..."</p>
              </blockquote>
            </StageCard>
          </div>

          <Connector />

          {/* Bước 2 */}
          <div className="min-w-0 lg:flex-1">
            <StageCard
              highlighted
              label="Bước 02 • Phân tích nhịp"
              tag={<span className="rounded-md bg-jade-100 px-2 py-0.5 text-[11px] leading-4 font-semibold text-jade-700">Auteur AI</span>}
              footer={
                <p className="w-full text-center text-xs leading-4 font-semibold tracking-[0.04em] text-jade-700 uppercase">
                  Sẵn sàng render kịch bản
                </p>
              }
            >
              <dl className="flex flex-col gap-2.5">
                <div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200/70 bg-white px-3.5 py-2.5"><dt className={cn(stepLabel, 'text-slate-500')}>Bối cảnh:</dt><dd className="text-right text-[11px] leading-5 font-semibold text-slate-900">NGOẠI - ĐÊM MƯA</dd></div>
                <div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200/70 bg-white px-3.5 py-2.5"><dt className={cn(stepLabel, 'text-slate-500')}>Nhân vật:</dt><dd className="text-right text-[11px] leading-5 font-semibold text-jade-600">NHẬT (30s) + KẺ BÁM ĐUÔI</dd></div>
                <div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200/70 bg-white px-3.5 py-2.5"><dt className={cn(stepLabel, 'text-slate-500')}>Cường độ:</dt><dd className="rounded bg-rose-100 px-1.5 text-right text-[11px] leading-5 font-semibold text-rose-600">CAO ĐỘ (BẬC 4)</dd></div>
                <div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200/70 bg-white px-3.5 py-2.5"><dt className={cn(stepLabel, 'text-slate-500')}>Đạo cụ chính:</dt><dd className="text-right text-[11px] leading-5 font-semibold text-slate-900">PHONG BÌ ĐỎ</dd></div>
                <div className="rounded-lg border border-slate-200/70 bg-white px-3.5 py-2.5">
                  <div className="flex items-center justify-between gap-3">
                    <dt className={cn(stepLabel, 'text-slate-500')}>Rà lọc thoại thừa:</dt>
                    <dd className="text-[11px] leading-5 font-semibold text-jade-600">ĐẠT 94%</dd>
                  </div>
                  <div aria-hidden="true" className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div className="h-full rounded-full bg-jade-500" style={{ width: '94%' }} />
                  </div>
                </div>
              </dl>
            </StageCard>
          </div>

          <Connector />

          {/* Bước 3 */}
          <div className="min-w-0 lg:flex-1">
            <StageCard
              label="Bước 03 • Kịch bản phân cảnh"
              tag={<span className="rounded-md bg-jade-500 px-2 py-0.5 text-[11px] leading-4 font-bold text-white uppercase">Format Hollywood</span>}
              footer={
                <>
                  <span className="text-xs leading-4 text-slate-500">Xuất định dạng:</span>
                  <ul className="flex gap-1.5">
                    <li className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] leading-4 font-semibold text-slate-600">.FDX</li>
                    <li className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] leading-4 font-semibold text-slate-600">.PDF</li>
                    <li className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] leading-4 font-semibold text-slate-600">.DOCX</li>
                  </ul>
                </>
              }
            >
              <div lang="vi" className="rounded-xl bg-slate-900 p-4 text-xs leading-5 text-slate-300">
                <p className="font-semibold text-jade-500">CẢNH 1. NGOẠI. CON HẺM ƯỚT SŨNG - ĐÊM</p>
                <p className="mt-2.5 text-[11px] text-slate-500">[GÓC MÁY CẬN CẢNH (CLOSE-UP) - THEO CHÂN]</p>
                <p className="mt-2.5 text-slate-200">Đôi giày da của NHẬT nện mạnh lên vũng nước đọng, bắn bọt trắng xóa. Hơi thở phả ra thành luồng khói trắng dưới làn mưa xối xả.</p>
                <p className="mt-2.5 text-[11px] text-slate-500">[GÓC MÁY TRUNG CẢNH - TỪ PHÍA SAU]</p>
                <p className="mt-2.5 text-slate-200">Đèn đường chập tắt liên hồi [SFX: TIẾNG TẠCH ĐIỆN]. Nhật đột ngột khựng lại. Tay run rẩy ghì chặt chiếc phong bì đỏ trước lồng ngực.</p>
                <div className="mt-3 text-center">
                  <p className="font-bold tracking-[0.08em] text-jade-500">NHẬT</p>
                  <p className="text-[11px] leading-4 text-slate-500 italic">(thở dốc, quay phắt lại vào bóng tối)</p>
                  <p className="mt-1 font-medium text-white">"Ai đó?! Xuất đầu lộ diện đi!"</p>
                </div>
              </div>
            </StageCard>
          </div>
        </div>
      </Container>
    </section>
  )
}

import { Check, Minus } from 'lucide-react'
import { sectionIds, siteLinks } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'
import { usePlans } from '@/hooks/usePlans'
import { formatNumberVN } from '@/lib/format'
import { PlanCTA } from './shared/PlanCTA'

export function PricingSection() {

  const { data, isLoading, isError, error } = usePlans()
  return (
    <section id={sectionIds.pricing} aria-labelledby="pricing-title" className="border-y border-slate-100 bg-slate-50 py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="pricing-title"
          eyebrow="Chi phí linh hoạt • Không phí ẩn"
          title="Chọn gói phù hợp với bạn"
          description="Dành cho tác giả tiểu thuyết độc lập, nhà sáng tạo nội dung YouTube/TikTok và các đội ngũ sản xuất phim ngắn chuyên nghiệp."
        />

        {isLoading && <p className="mt-8 text-center text-sm text-slate-500" role="status">Đang tải các gói dịch vụ…</p>}
        {isError && (
          <p className="mx-auto mt-8 max-w-2xl rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
            Không thể tải các gói dịch vụ: {error instanceof Error ? error.message : 'Lỗi không xác định.'}
          </p>
        )}
        {!isLoading && !isError && data?.length === 0 && <p className="mt-8 text-center text-sm text-slate-500">Hiện chưa có gói dịch vụ nào.</p>}

        {data && data.length > 0 && <div className="mx-auto mt-12 grid max-w-md grid-cols-1 gap-8 lg:mt-16 lg:max-w-none lg:grid-cols-3 lg:items-center lg:gap-6">
          {data?.map((plan) => (
            <article
              key={plan.id}
              aria-labelledby={`plan-${plan.id}`}
              className="relative flex flex-col rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-8"
            >
              <h3 id={`plan-${plan.id}`} className="mt-2 text-2xl leading-8 font-semibold text-slate-900">
                {plan.name}
              </h3>
              <p className="mt-4 flex items-baseline gap-1.5">
                <span className="text-[40px] leading-[48px] font-bold tracking-[-0.03em] text-slate-900 tabular-nums">{formatNumberVN(plan.price_vnd)} đ</span>
                {plan.code !== 'free' && (
                  <span className="text-[11px] leading-4 font-semibold text-slate-500"> / 30 ngày</span>
                )}
              </p>

              <p className="mt-3 border-b border-slate-100 pb-6 text-xs leading-5 text-slate-500">
                {plan.code !== 'free' ? 'Trải nghiệm khả năng làm video chất lượng cao' : 'Miễn phí hằng ngày'}
              </p>

              <ul className="mt-6 flex flex-1 flex-col gap-3.5">
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">
                      {formatNumberVN(plan.included_video_credits)} Điểm tạo video
                      {plan.code === 'free' ? ' (tặng 1 lần)' : ' / tháng'}
                    </span>
                    <span className="text-xs leading-5 text-slate-500">
                      Khoảng {Math.floor(plan.included_video_credits / 10)} cú máy ({Math.floor(plan.included_video_credits / 10) * 5} giây phim)
                    </span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{plan.max_active_projects} dự án</span>
                    <span className="text-xs leading-5 text-slate-500">Số dự án mở cùng lúc</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">Truyện tối đa {formatNumberVN(plan.max_story_words)} từ</span>
                    <span className="text-xs leading-5 text-slate-500">Số từ trong mỗi truyện</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">Lượt AI biên tập</span>
                    <span className="text-xs leading-5 text-slate-500">{plan.daily_ai_chats_limit}/ngày</span>
                    <span className="text-xs leading-5 text-slate-500">Không giới hạn theo tháng</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">Ảnh thường</span>
                    <span className="text-xs leading-5 text-slate-500">{plan.daily_std_images_limit} ảnh/ngày</span>
                    <span className="text-xs leading-5 text-slate-500">Không giới hạn theo tháng</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  {plan.code === 'free' ? (
                    <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />
                  ) : (
                    <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25}
                    />
                  )}
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">Ảnh cao cấp</span>
                    <span className="text-xs leading-5 text-slate-500">
                      {plan.code === 'free' ? 'Không có' : `${plan.daily_prem_images_limit} ảnh/ngày`}
                    </span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  {plan.voice_chars_per_cycle <= 0 ? (
                    <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />
                  ) : (
                    <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25}
                    />
                  )}
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">
                      Ký tự lồng tiếng
                    </span>
                    <span className="text-xs leading-5 text-slate-500">
                      {plan.voice_chars_per_cycle <= 0
                        ? 'Không có'
                        : plan.code === 'free'
                          ? `${Number(plan.voice_chars_per_cycle).toLocaleString('vi-VN')} ký tự trải nghiệm`
                          : `${Number(plan.voice_chars_per_cycle).toLocaleString('vi-VN')} ký tự/tháng`}
                    </span>
                  </span>
                </li>
              </ul>

              <PlanCTA
                planCode={plan.code}
                href={
                  plan.code === 'free'
                    ? siteLinks.register
                    : undefined
                }
              />
            </article>

          ))}



        </div>}

        <div className="mt-10 flex flex-col gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3.5 lg:mt-14 lg:flex-row lg:items-center lg:justify-between">
          <p className="flex items-center gap-3 text-xs leading-5 text-slate-500">
            <span aria-hidden="true" className="flex size-7 shrink-0 items-center justify-center rounded-md bg-jade-50 text-[10px] font-bold text-jade-600">
              QR
            </span>
            Thanh toán quét mã VietQR tự động kích hoạt tài khoản trong 30 giây. Hỗ trợ doanh nghiệp xuất hóa đơn VAT điện tử.
          </p>
          <p className="flex shrink-0 items-center gap-3 pl-10 text-xs leading-5 font-medium text-slate-700 lg:pl-0">
            Cam kết hoàn tiền trong 7 ngày
            <span aria-hidden="true" className="size-1 rounded-full bg-slate-400" />
            Bảo mật dữ liệu 100%
          </p>
        </div>
      </Container>
    </section>
  )
}
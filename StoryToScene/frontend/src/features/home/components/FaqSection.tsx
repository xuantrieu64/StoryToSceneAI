import { Accordion as AccordionPrimitive } from '@base-ui/react/accordion'
import { Triangle } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'

export function FaqSection() {
  return (
    <section id={sectionIds.faq} aria-labelledby="faq-title" className="border-t border-slate-100 bg-white py-16 lg:py-24">
      <Container className="max-w-4xl">
        <SectionHeading id="faq-title" eyebrow="Giải đáp thắc mắc" title="Câu hỏi thường gặp" />
        {/* Mặc định mở câu hỏi đầu tiên như trong thiết kế */}
        <AccordionPrimitive.Root defaultValue={[0]} className="mt-10 flex flex-col gap-3 lg:mt-12">
          <AccordionPrimitive.Item value={0} className="rounded-xl border border-slate-200/80 bg-slate-50">
              <AccordionPrimitive.Header>
                <AccordionPrimitive.Trigger className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-5 py-4 text-left text-sm leading-6 font-semibold text-slate-900 outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40 sm:px-6">
                  Bản quyền của kịch bản sau khi tạo ra sẽ thuộc về ai?
                  <Triangle
                    aria-hidden="true"
                    className="size-2.5 shrink-0 rotate-180 fill-jade-500 text-jade-500 transition-transform group-data-[panel-open]:rotate-0"
                  />
                </AccordionPrimitive.Trigger>
              </AccordionPrimitive.Header>
              <AccordionPrimitive.Panel className="h-(--accordion-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-[ending-style]:h-0 data-[starting-style]:h-0 motion-reduce:transition-none">
                <p className="px-5 pb-5 text-[13px] leading-6 text-slate-500 sm:px-6">100% bản quyền kịch bản, các ý tưởng phân cảnh và cấu trúc kịch tính do AI tạo ra đều thuộc sở hữu hoàn toàn của bạn. Bạn có toàn quyền sử dụng để bấm máy, bán kịch bản, tham dự liên hoan phim hoặc thương mại hóa mà không phải chia sẻ bản quyền với StoryToScene.</p>
              </AccordionPrimitive.Panel>
          </AccordionPrimitive.Item>
          <AccordionPrimitive.Item value={1} className="rounded-xl border border-slate-200/80 bg-slate-50">
            <AccordionPrimitive.Header>
              <AccordionPrimitive.Trigger className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-5 py-4 text-left text-sm leading-6 font-semibold text-slate-900 outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40 sm:px-6">
                Kịch bản có tương thích với các phần mềm viết kịch bản chuyên dụng không?
                <Triangle aria-hidden="true" className="size-2.5 shrink-0 rotate-180 fill-jade-500 text-jade-500 transition-transform group-data-[panel-open]:rotate-0" />
              </AccordionPrimitive.Trigger>
            </AccordionPrimitive.Header>
            <AccordionPrimitive.Panel className="h-(--accordion-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-[ending-style]:h-0 data-[starting-style]:h-0 motion-reduce:transition-none">
              <p className="px-5 pb-5 text-[13px] leading-6 text-slate-500 sm:px-6">Có. Kịch bản được xuất theo chuẩn Hollywood ở định dạng Final Draft (.fdx), PDF và DOCX, nên có thể mở tiếp trong các phần mềm viết kịch bản chuyên dụng mà không phải định dạng lại.</p>
            </AccordionPrimitive.Panel>
          </AccordionPrimitive.Item>
          <AccordionPrimitive.Item value={2} className="rounded-xl border border-slate-200/80 bg-slate-50">
            <AccordionPrimitive.Header>
              <AccordionPrimitive.Trigger className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-5 py-4 text-left text-sm leading-6 font-semibold text-slate-900 outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40 sm:px-6">
                Tôi có cần phải tự cung cấp OpenAI API Key riêng không?
                <Triangle aria-hidden="true" className="size-2.5 shrink-0 rotate-180 fill-jade-500 text-jade-500 transition-transform group-data-[panel-open]:rotate-0" />
              </AccordionPrimitive.Trigger>
            </AccordionPrimitive.Header>
            <AccordionPrimitive.Panel className="h-(--accordion-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-[ending-style]:h-0 data-[starting-style]:h-0 motion-reduce:transition-none">
              <p className="px-5 pb-5 text-[13px] leading-6 text-slate-500 sm:px-6">Không. Toàn bộ xử lý AI đã được tích hợp sẵn trong từng gói dịch vụ, bạn không cần đăng ký hay nhập API key riêng.</p>
            </AccordionPrimitive.Panel>
          </AccordionPrimitive.Item>
          <AccordionPrimitive.Item value={3} className="rounded-xl border border-slate-200/80 bg-slate-50">
            <AccordionPrimitive.Header>
              <AccordionPrimitive.Trigger className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-5 py-4 text-left text-sm leading-6 font-semibold text-slate-900 outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40 sm:px-6">
                Nếu một chương truyện có quá nhiều nhân vật thì AI xử lý ra sao?
                <Triangle aria-hidden="true" className="size-2.5 shrink-0 rotate-180 fill-jade-500 text-jade-500 transition-transform group-data-[panel-open]:rotate-0" />
              </AccordionPrimitive.Trigger>
            </AccordionPrimitive.Header>
            <AccordionPrimitive.Panel className="h-(--accordion-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-[ending-style]:h-0 data-[starting-style]:h-0 motion-reduce:transition-none">
              <p className="px-5 pb-5 text-[13px] leading-6 text-slate-500 sm:px-6">Ở bước phân tích nhịp, AI nhận diện từng nhân vật và gán họ vào đúng cảnh, lời thoại tương ứng. Bạn có thể xem và chỉnh lại danh sách nhân vật trước khi xuất kịch bản.</p>
            </AccordionPrimitive.Panel>
          </AccordionPrimitive.Item>
        </AccordionPrimitive.Root>
      </Container>
    </section>
  )
}

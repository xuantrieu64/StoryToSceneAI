import { FileText, PackageOpen } from 'lucide-react'

/** Khung kết quả tĩnh của trợ lý kịch bản. */
export function OutputPanel() {
  return (
    <section aria-label="Kết quả" className="flex min-h-0 flex-1 flex-col">
      <div className="flex items-end justify-between gap-4 border-b border-[#eceef1]">
        <div aria-label="Nội dung kết quả" className="-mb-px flex gap-10 overflow-x-auto max-[1100px]:gap-6" role="tablist">
          <span aria-selected="true" className="shrink-0 whitespace-nowrap border-b-[3px] border-[#39b536] pb-3.5 pt-1 text-[15px] leading-6 font-semibold text-[#111827]" role="tab">Khung truyện</span>
          <span aria-selected="false" className="shrink-0 whitespace-nowrap border-b-[3px] border-transparent pb-3.5 pt-1 text-[15px] leading-6 text-[#6b7280]" role="tab">Chiến lược chuyển thể</span>
          <span aria-selected="false" className="shrink-0 whitespace-nowrap border-b-[3px] border-transparent pb-3.5 pt-1 text-[15px] leading-6 text-[#6b7280]" role="tab">Kịch bản</span>
        </div>
        <span className="mb-3 inline-flex h-9 shrink-0 items-center gap-2 rounded-md bg-[#f3f4f6] px-4 text-[13px] font-medium text-[#9ca3af]" aria-disabled="true">
          <FileText aria-hidden="true" className="size-4" /> Chỉnh sửa
        </span>
      </div>
      <div className="grid flex-1 place-items-center py-10" role="tabpanel">
        <div className="flex flex-col items-center text-center">
          <PackageOpen aria-hidden="true" className="size-11 text-[#9ca3af]" strokeWidth={1.3} />
          <p className="m-0 mt-3 text-[13px] leading-5 text-[#9ca3af]">Nội dung được tạo sẽ hiển thị tại đây.</p>
        </div>
      </div>
    </section>
  )
}

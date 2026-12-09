import { Bot, User } from 'lucide-react'
import { OutputPanel } from './OutputPanel'

/** Giao diện tĩnh minh họa khu vực Trợ lý kịch bản; chưa kết nối AI. */
export function ScriptAssistantWorkspace() {
  return (
    <div className="flex h-[calc(100vh-152px)] min-h-[560px] rounded-xl border border-[#eceef1] bg-white max-[900px]:h-auto max-[900px]:flex-col">
      <section aria-label="Trò chuyện với trợ lý" className="flex w-[40%] min-w-[380px] flex-col p-6 pr-8 max-[1100px]:min-w-0 max-[900px]:min-h-[520px] max-[900px]:w-full max-[760px]:p-4">
        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto">
          <div className="flex items-start gap-3">
            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-[#eaf7e9] text-[#39b536]"><Bot aria-hidden="true" className="size-4" /></span>
            <div className="rounded-xl bg-[#f8f9fa] px-4 py-3 text-[13px] leading-5 text-[#374151]">
              <p className="m-0 font-semibold text-[#111827]">Trợ lý kịch bản</p>
              <p className="mb-0 mt-1">Xin chào! Tôi có thể giúp bạn phân tích câu chuyện, xây dựng dàn ý và chuẩn bị kịch bản.</p>
            </div>
          </div>
          <div className="ml-auto flex max-w-[85%] items-start gap-3">
            <div className="rounded-xl bg-[#eaf7e9] px-4 py-3 text-[13px] leading-5 text-[#1f2937]">
              Hãy giúp tôi xác định các bước ngoặt chính của câu chuyện.
            </div>
            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-[#f3f4f6] text-[#6b7280]"><User aria-hidden="true" className="size-4" /></span>
          </div>
          <div className="flex items-start gap-3">
            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-[#eaf7e9] text-[#39b536]"><Bot aria-hidden="true" className="size-4" /></span>
            <div className="rounded-xl bg-[#f8f9fa] px-4 py-3 text-[13px] leading-5 text-[#374151]">
              <p className="m-0">Một dàn ý có thể bắt đầu bằng:</p>
              <ol className="mb-0 mt-2 list-inside list-decimal space-y-1">
                <li>Giới thiệu nhân vật và mục tiêu.</li>
                <li>Biến cố làm thay đổi hướng đi.</li>
                <li>Quyết định dẫn tới cao trào.</li>
              </ol>
            </div>
          </div>
        </div>
        <div className="mt-4 rounded-xl border border-dashed border-[#d1d5db] bg-[#f9fafb] p-3 text-center text-xs leading-5 text-[#9ca3af]">
          Khung nhập tin nhắn sẽ được kết nối khi API trợ lý sẵn sàng.
        </div>
      </section>
      <div className="my-6 flex min-w-0 flex-1 flex-col border-l border-[#eceef1] px-10 max-[1100px]:px-6 max-[900px]:my-0 max-[900px]:border-l-0 max-[900px]:border-t max-[900px]:py-6 max-[760px]:px-4">
        <OutputPanel />
      </div>
    </div>
  )
}

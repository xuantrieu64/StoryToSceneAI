import { useEffect, useRef } from 'react'
import { Clapperboard, RefreshCw, Sparkles } from 'lucide-react'
import type { ApiChatModel } from '@/services/storyboardService'
import { ChatComposer } from '@/features/script-assistant/components/ChatComposer'
import { UserMessage } from '@/features/script-assistant/components/UserMessage'
import { cn } from '@/lib/utils'
import { DIRECTOR_GREETING, type DirectorMessage } from '../lib/director-session'
import { useT } from '@/i18n'

type DirectorChatProps = {
  messages: DirectorMessage[]
  /** Nội dung dòng "đang xử lý" (null = không xử lý gì). */
  processingLabel: string | null
  chatModels?: ApiChatModel[]
  selectedModelCode?: string
  onSelectModel?: (code: string) => void
  onRetryLast?: () => void
  onSwitchModelAndRetry?: () => void
  onSend: (text: string) => void
}

/** Cột giữa: header Trợ lý đạo diễn + bộ chọn Model AI nhanh + hội thoại + ô nhập. */
export function DirectorChat({
  messages,
  processingLabel,
  chatModels = [],
  selectedModelCode = '',
  onSelectModel,
  onRetryLast,
  onSwitchModelAndRetry,
  onSend,
}: DirectorChatProps) {
  const sb = useT().storyboard
  const c = sb.chat
  const listRef = useRef<HTMLDivElement>(null)
  const busy = processingLabel !== null

  useEffect(() => {
    listRef.current?.scrollTo({ top: listRef.current.scrollHeight, behavior: 'smooth' })
  }, [messages.length, busy])

  return (
    <section aria-label={c.label} className="flex min-h-0 min-w-0 flex-col">
      <header className="flex h-[60px] shrink-0 items-center justify-between gap-2 border-b border-[#eceef1] px-5 max-[760px]:px-4">
        <div className="flex min-w-0 items-center gap-2.5">
          <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-[#ecf8eb] text-[#39b536]">
            <Clapperboard aria-hidden="true" className="size-4" strokeWidth={2} />
          </span>
          <div className="min-w-0">
            <h2 className="m-0 truncate text-[15px] font-semibold leading-5 text-[#111827]">{c.title}</h2>
            <span className="inline-flex items-center gap-1.5 text-[11px] text-[#6b7280]" role="status">
              <span className={cn('size-1.5 rounded-full', busy ? 'animate-pulse bg-[#f59e0b]' : 'bg-[#22c55e]')} />
              {busy ? c.busy : c.ready}
            </span>
          </div>
        </div>
        {chatModels.length > 0 && onSelectModel && (
          <select
            aria-label="Chọn model AI Đạo diễn"
            className="h-8 max-w-[165px] cursor-pointer truncate rounded-lg border border-[#e5e7eb] bg-[#f9fafb] px-2 text-xs font-medium text-[#374151] outline-none hover:border-[#39b536] focus:border-[#39b536] disabled:cursor-not-allowed disabled:opacity-60"
            disabled={busy}
            onChange={(e) => onSelectModel(e.target.value)}
            title="Chọn model AI khác nếu model hiện tại đang quá tải"
            value={selectedModelCode}
          >
            {chatModels.map((m) => (
              <option key={m.model_code} value={m.model_code}>
                {m.display_name}
              </option>
            ))}
          </select>
        )}
      </header>

      <div aria-live="polite" className="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-5 max-[760px]:px-4" ref={listRef}>
        {messages.map((message, index) =>
          message.role === 'user' ? (
            <UserMessage key={message.id} text={message.text} />
          ) : (
            <div
              className={cn(
                'max-w-[92%] whitespace-pre-line rounded-2xl rounded-tl-md border px-4 py-3 text-sm leading-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]',
                message.tone === 'error' ? 'border-[#fde2e2] bg-[#fff7f7] text-[#991b1b]' : 'border-[#e5e7eb] bg-white text-[#1f2937]',
              )}
              key={message.id}
            >
              <div>{message.text === DIRECTOR_GREETING ? sb.greeting : message.text}</div>
              {message.tone === 'error' && index === messages.length - 1 && !busy && (onRetryLast || onSwitchModelAndRetry) && (
                <div className="mt-2.5 flex flex-wrap gap-2">
                  {onRetryLast && (
                    <button
                      className="inline-flex h-7 items-center gap-1 rounded-md border border-[#fecaca] bg-white px-2.5 text-xs font-medium text-[#991b1b] hover:bg-[#fef2f2]"
                      onClick={onRetryLast}
                      type="button"
                    >
                      <RefreshCw aria-hidden="true" className="size-3" />
                      Thử lại
                    </button>
                  )}
                  {onSwitchModelAndRetry && chatModels.length > 1 && (
                    <button
                      className="inline-flex h-7 items-center gap-1 rounded-md border border-[#b9e3b6] bg-[#ecf8eb] px-2.5 text-xs font-medium text-[#166534] hover:bg-[#dcfce7]"
                      onClick={onSwitchModelAndRetry}
                      type="button"
                    >
                      <Sparkles aria-hidden="true" className="size-3" />
                      Đổi model &amp; thử lại
                    </button>
                  )}
                </div>
              )}
            </div>
          ),
        )}
        {busy && (
          <p className="m-0 flex items-center gap-2 text-xs text-[#6b7280]">
            <span aria-hidden="true" className="flex gap-1">
              {[0, 150, 300].map((delay) => (
                <span className="size-1.5 animate-bounce rounded-full bg-[#39b536]" key={delay} style={{ animationDelay: `${delay}ms` }} />
              ))}
            </span>
            {processingLabel}
          </p>
        )}
      </div>

      <div className="shrink-0 px-5 pb-5 max-[760px]:px-4">
        <ChatComposer
          disabled={busy}
          inputId="director-assistant-input"
          label={c.composerLabel}
          onSend={onSend}
          placeholder={c.composerPlaceholder}
        />
      </div>
    </section>
  )
}

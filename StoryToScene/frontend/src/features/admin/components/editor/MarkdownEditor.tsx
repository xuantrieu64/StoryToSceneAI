import { useRef, useState, type ReactNode } from 'react'
import { Bold, Heading2, Heading3, ImagePlus, Italic, Link2, List, ListOrdered, LoaderCircle, Quote, Table } from 'lucide-react'
import { toast } from 'sonner'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'
import { uploadImage } from '../../api/admin-api'
import { useT } from '@/i18n'

type ToolId = 'h2' | 'h3' | 'bold' | 'italic' | 'link' | 'ul' | 'ol' | 'quote' | 'table'

const tools: { id: ToolId; label: ToolId; icon: ReactNode }[] = [
  { id: 'h2', label: 'h2' as const, icon: <Heading2 className="size-4" /> },
  { id: 'h3', label: 'h3' as const, icon: <Heading3 className="size-4" /> },
  { id: 'bold', label: 'bold' as const, icon: <Bold className="size-4" /> },
  { id: 'italic', label: 'italic' as const, icon: <Italic className="size-4" /> },
  { id: 'link', label: 'link' as const, icon: <Link2 className="size-4" /> },
  { id: 'ul', label: 'ul' as const, icon: <List className="size-4" /> },
  { id: 'ol', label: 'ol' as const, icon: <ListOrdered className="size-4" /> },
  { id: 'quote', label: 'quote' as const, icon: <Quote className="size-4" /> },
  { id: 'table', label: 'table' as const, icon: <Table className="size-4" /> },
]

type MarkdownEditorProps = {
  id: string
  value: string
  onChange: (value: string) => void
  /** Nội dung tab "Xem trước" (HTML render từ server). */
  preview: ReactNode
  onPreviewOpen?: () => void
  error?: string
}

/** Trình soạn Markdown: thanh công cụ, chèn ảnh (upload), xem trước định dạng thật. */
export function MarkdownEditor({ id, value, onChange, preview, onPreviewOpen, error }: MarkdownEditorProps) {
  const t = useT()
  const m = t.admin.markdown
  const textareaRef = useRef<HTMLTextAreaElement>(null)
  const fileRef = useRef<HTMLInputElement>(null)
  const [tab, setTab] = useState<'write' | 'preview'>('write')
  const [uploading, setUploading] = useState(false)

  /** Thay vùng chọn bằng `before + (chọn hoặc placeholder) + after`, rồi chọn lại phần placeholder. */
  const apply = (before: string, after = '', placeholder = '') => {
    const el = textareaRef.current
    if (!el) return
    const { selectionStart: start, selectionEnd: end } = el
    const selected = value.slice(start, end) || placeholder
    const next = value.slice(0, start) + before + selected + after + value.slice(end)
    onChange(next)
    requestAnimationFrame(() => {
      el.focus()
      el.setSelectionRange(start + before.length, start + before.length + selected.length)
    })
  }

  /** Thêm tiền tố cho đầu mỗi dòng đang chọn (heading, danh sách, trích dẫn). */
  const prefixLines = (prefix: string | ((i: number) => string)) => {
    const el = textareaRef.current
    if (!el) return
    const lineStart = value.lastIndexOf('\n', el.selectionStart - 1) + 1
    const lineEndIndex = value.indexOf('\n', el.selectionEnd)
    const lineEnd = lineEndIndex === -1 ? value.length : lineEndIndex
    const block = value.slice(lineStart, lineEnd)
    const replaced = block
      .split('\n')
      .map((line, i) => (typeof prefix === 'function' ? prefix(i) : prefix) + line.replace(/^(#{1,6}\s|>\s|[-*]\s|\d+\.\s)/, ''))
      .join('\n')
    onChange(value.slice(0, lineStart) + replaced + value.slice(lineEnd))
    requestAnimationFrame(() => {
      el.focus()
      el.setSelectionRange(lineStart, lineStart + replaced.length)
    })
  }

  const insertImage = async (file: File | undefined) => {
    if (!file) return
    setUploading(true)
    try {
      const image = await uploadImage(file)
      const el = textareaRef.current
      const pos = el?.selectionStart ?? value.length
      const snippet = `\n\n![](${image.url} "${m.imageCaption}")\n\n`
      onChange(value.slice(0, pos) + snippet + value.slice(pos))
      // Đặt con trỏ vào ô ALT để người viết nhập mô tả ảnh ngay (SEO + trợ năng).
      requestAnimationFrame(() => {
        el?.focus()
        el?.setSelectionRange(pos + 4, pos + 4)
      })
      toast.info(m.imageInserted)
    } catch (err) {
      toast.error(apiErrorMessage(err, t.admin.image.uploadFailed))
    } finally {
      setUploading(false)
      if (fileRef.current) fileRef.current.value = ''
    }
  }

  const runTool = (tool: ToolId) => {
    switch (tool) {
      case 'h2':
        return prefixLines('## ')
      case 'h3':
        return prefixLines('### ')
      case 'bold':
        return apply('**', '**', m.boldSample)
      case 'italic':
        return apply('*', '*', m.italicSample)
      case 'link':
        return apply('[', '](https://)', m.linkSample)
      case 'ul':
        return prefixLines('- ')
      case 'ol':
        return prefixLines((i) => `${i + 1}. `)
      case 'quote':
        return prefixLines('> ')
      case 'table':
        return apply(`\n\n${m.tableHeader}\n| --- | --- |\n| `, ` | ${m.tableCell} |\n\n`, m.tableCell)
    }
  }

  const tabClass = (active: boolean) =>
    cn('h-9 rounded-lg px-3 text-sm font-medium transition-colors', active ? 'bg-admin-card text-admin-fg shadow-sm ring-1 ring-admin-border' : 'text-admin-muted hover:text-slate-800')

  return (
    <div className={cn('overflow-hidden rounded-xl border bg-admin-card', error ? 'border-red-300' : 'border-admin-border')}>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-admin-border bg-admin-bg px-2 py-1.5">
        <div role="tablist" aria-label={m.modes} className="flex gap-1">
          <button type="button" role="tab" aria-selected={tab === 'write'} onClick={() => setTab('write')} className={tabClass(tab === 'write')}>
            {m.write}
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'preview'}
            onClick={() => {
              setTab('preview')
              onPreviewOpen?.()
            }}
            className={tabClass(tab === 'preview')}
          >
            {m.preview}
          </button>
        </div>
        {tab === 'write' && (
          <div role="toolbar" aria-label={m.toolbar} className="flex flex-wrap items-center gap-0.5">
            {tools.map((tool) => (
              <button key={tool.id} type="button" onClick={() => runTool(tool.id)} aria-label={m[tool.label]} title={m[tool.label]} className="grid size-8 place-items-center rounded-md text-slate-600 hover:bg-admin-card hover:text-admin-fg">
                {tool.icon}
              </button>
            ))}
            <button type="button" onClick={() => fileRef.current?.click()} disabled={uploading} aria-label={m.insertImage} title={m.insertImage} className="grid size-8 place-items-center rounded-md text-slate-600 hover:bg-admin-card hover:text-admin-fg">
              {uploading ? <LoaderCircle className="size-4 animate-spin" /> : <ImagePlus className="size-4" />}
            </button>
            <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp,image/gif" className="sr-only" tabIndex={-1} onChange={(e) => insertImage(e.target.files?.[0])} />
          </div>
        )}
      </div>

      {tab === 'write' ? (
        <textarea
          id={id}
          ref={textareaRef}
          value={value}
          onChange={(e) => onChange(e.target.value)}
          spellCheck
          placeholder={m.placeholder}
          className="block min-h-[520px] w-full resize-y bg-admin-card px-4 py-3 font-mono text-[14px] leading-6 text-slate-800 outline-none"
        />
      ) : (
        <div className="min-h-[520px] px-4 py-5 sm:px-6">{preview}</div>
      )}

      <p className="border-t border-slate-100 px-4 py-2 text-xs leading-4 text-admin-muted">
        Markdown: <code>## H2</code>, <code>### H3</code>, <code>{m.helpBold}</code>, <code>[link](url)</code>, <code>{m.helpImage}</code>. {m.helpTail}
      </p>
    </div>
  )
}

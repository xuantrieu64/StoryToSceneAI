import { BookOpenText, Check, Copy, FolderGit2, ImageOff, Palette, Pencil, Sparkles } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import type { AdminStyle } from '@/features/admin/api/styles-api'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from '@/features/admin/components/plans/AdminDialog'
import { Badge, Button } from '@/features/admin/components/ui'
import { formatDateTime, formatNumber, useT } from '@/i18n'

type StyleDetailDialogProps = {
  style: AdminStyle | null
  onClose: () => void
  onEdit: (style: AdminStyle) => void
}

export function StyleDetailDialog({ style, onClose, onEdit }: StyleDetailDialogProps) {
  const s = useT().admin.styles
  const [copied, setCopied] = useState(false)

  async function handleCopyPrompt(prompt: string) {
    try {
      await navigator.clipboard.writeText(prompt)
      setCopied(true)
      toast.success(s.actions.copiedPrompt)
      window.setTimeout(() => setCopied(false), 1800)
    } catch {
      toast.error(s.toast.actionFailed)
    }
  }

  const isVisual = style?.kind === 'visual'
  const Icon = isVisual ? Palette : BookOpenText

  return (
    <AdminDialog
      open={style !== null}
      size="lg"
      icon={<Icon aria-hidden="true" className="size-5" />}
      title={style?.name ?? ''}
      description={
        style
          ? `${isVisual ? s.tabs.visual.label : s.tabs.storytelling.label} · ID #${style.id}`
          : undefined
      }
      onClose={onClose}
    >
      {style && (
        <>
          <AdminDialogBody>
            <div className="space-y-5">
              {/* Hero banner */}
              <div className="relative overflow-hidden rounded-2xl border border-admin-border bg-slate-950">
                {style.image_url ? (
                  <img
                    src={style.image_url}
                    alt={style.name}
                    className="h-56 w-full object-cover"
                  />
                ) : (
                  <div className="flex h-44 w-full flex-col items-center justify-center gap-2 bg-linear-to-br from-slate-900 via-slate-800 to-emerald-950 text-slate-400">
                    <ImageOff aria-hidden="true" className="size-8 opacity-60" />
                    <span className="text-xs font-medium">{s.badges.noImage}</span>
                  </div>
                )}

                <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-linear-to-t from-slate-950/85 via-slate-950/35 to-transparent p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <span className="rounded-lg bg-white/15 px-2.5 py-1 text-xs font-bold text-white backdrop-blur">
                        {s.badges.sortOrder(style.sort_order)}
                      </span>
                      <Badge tone={style.is_active ? 'success' : 'neutral'}>
                        {style.is_active ? s.badges.active : s.badges.inactive}
                      </Badge>
                    </div>
                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-black/50 px-2.5 py-1 text-xs font-semibold text-white backdrop-blur">
                      <FolderGit2 aria-hidden="true" className="size-3.5 text-emerald-300" />
                      {s.badges.projectsCount(style.projects_count)}
                    </span>
                  </div>
                </div>
              </div>

              {/* Mô tả người dùng */}
              <section className="rounded-xl bg-admin-bg p-4 ring-1 ring-admin-border">
                <h3 className="m-0 text-xs font-semibold tracking-wider text-admin-muted uppercase">
                  {s.detail.descriptionHeading}
                </h3>
                <p className="mt-1.5 mb-0 text-sm leading-6 text-admin-fg">
                  {style.description || <span className="text-slate-400 italic">{s.detail.noDescription}</span>}
                </p>
              </section>

              {/* Khối Prompt AI */}
              <section className="overflow-hidden rounded-xl border border-slate-800 bg-slate-950 text-slate-100">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/80 px-4 py-2.5">
                  <div className="flex items-center gap-2">
                    <Sparkles aria-hidden="true" className="size-4 text-emerald-400" />
                    <span className="text-xs font-semibold text-slate-200">
                      {isVisual ? s.detail.promptHeadingVisual : s.detail.promptHeadingStory}
                    </span>
                  </div>
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => void handleCopyPrompt(style.prompt)}
                    className="h-7 border-slate-700 bg-slate-800 px-2.5 text-xs text-slate-100 hover:bg-slate-700"
                  >
                    {copied ? <Check aria-hidden="true" className="size-3.5 text-emerald-400" /> : <Copy aria-hidden="true" className="size-3.5" />}
                    {s.actions.copyPrompt}
                  </Button>
                </div>
                <pre className="m-0 max-h-60 overflow-y-auto p-4 font-mono text-xs leading-6 whitespace-pre-wrap text-emerald-100">
                  {style.prompt}
                </pre>
              </section>

              {/* Metadata */}
              <dl className="grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-4">
                <div>
                  <dt className="text-xs text-admin-muted">{s.detail.projectsUsing}</dt>
                  <dd className="m-0 mt-0.5 font-semibold text-admin-fg tabular-nums">
                    {formatNumber(style.projects_count)}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-admin-muted">{s.detail.sortOrder}</dt>
                  <dd className="m-0 mt-0.5 font-semibold text-admin-fg tabular-nums">#{style.sort_order}</dd>
                </div>
                <div>
                  <dt className="text-xs text-admin-muted">{s.detail.createdAt}</dt>
                  <dd className="m-0 mt-0.5 font-medium text-slate-700">
                    {style.created_at ? formatDateTime(style.created_at) : '—'}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-admin-muted">{s.detail.updatedAt}</dt>
                  <dd className="m-0 mt-0.5 font-medium text-slate-700">
                    {style.updated_at ? formatDateTime(style.updated_at) : '—'}
                  </dd>
                </div>
              </dl>
            </div>
          </AdminDialogBody>
          <AdminDialogFooter>
            <button type="button" onClick={onClose} className={dialogSecondaryButton}>
              {s.detail.close}
            </button>
            <button type="button" onClick={() => onEdit(style)} className={dialogPrimaryButton}>
              <Pencil aria-hidden="true" className="size-4" />
              {s.detail.edit}
            </button>
          </AdminDialogFooter>
        </>
      )}
    </AdminDialog>
  )
}

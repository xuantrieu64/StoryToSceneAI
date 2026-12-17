import { Dialog } from '@base-ui/react/dialog'
import { Share, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { siteLinks } from '@/config/site-links'
import { useT } from '@/i18n'

type TutorialPanelProps = {
  open: boolean
  onClose: () => void
}

export function TutorialPanel({ open, onClose }: TutorialPanelProps) {
  const p = useT().tutorials.panel
  return (
    <Dialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-40 bg-transparent" />
        <Dialog.Popup className="fixed inset-y-0 right-0 z-50 flex w-[412px] max-w-full flex-col border-l border-[#e5e7eb] bg-white font-sans shadow-[-24px_0_48px_-24px_rgba(15,23,42,0.25)] outline-none transition-transform duration-300 ease-out data-[ending-style]:translate-x-full data-[starting-style]:translate-x-full max-[520px]:w-full max-[520px]:border-l-0">
          <header className="flex shrink-0 items-center justify-between gap-4 border-b border-[#f3f4f6] px-5 py-[18px]">
            <Dialog.Title className="m-0 text-xl font-bold leading-7 tracking-[-0.4px] text-[#111827]">{p.title}</Dialog.Title>
            <Dialog.Close
              aria-label={p.close}
              className="grid size-8 shrink-0 place-items-center rounded-lg text-[#9ca3af] hover:bg-gray-50 hover:text-[#4b5563] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
            >
              <X aria-hidden="true" className="size-5" />
            </Dialog.Close>
          </header>

          <div className="min-h-0 flex-1 overflow-y-auto px-5 pb-6 pt-5">
            <h3 className="m-0 text-xs font-semibold uppercase leading-4 tracking-[0.6px] text-[#4b5563]">{p.startHere}</h3>
            <div className="relative mt-3 grid aspect-[16/9] place-items-center overflow-hidden rounded-2xl bg-[linear-gradient(135deg,#202124_0%,#16171a_55%,#241f26_100%)] ring-1 ring-black/5">
              <span aria-hidden="true" className="text-[26px] font-bold tracking-[-0.5px] text-white">StoryToScene</span>
              <span className="absolute bottom-3 right-3 rounded-md bg-black/60 px-2 py-0.5 text-xs font-medium tabular-nums text-white">2:30</span>
            </div>
            <p className="mb-0 mt-3 text-[15px] font-bold leading-[22px] text-[#111827]">{p.introTitle}</p>
            <p className="mb-0 mt-0.5 text-[13px] leading-5 text-[#6b7280]">{p.introBody}</p>

            <h3 className="m-0 mt-7 text-xs font-semibold uppercase leading-4 tracking-[0.6px] text-[#4b5563]">{p.nextSteps}</h3>
            <ol className="m-0 mt-3 grid list-none gap-3 p-0">
              <li className="rounded-xl border border-[#f3f4f6] p-3">
                <p className="m-0 text-sm font-bold text-[#111827]">{p.steps[0].title}</p>
                <p className="mb-0 mt-1 text-xs leading-5 text-[#6b7280]">{p.steps[0].body}</p>
              </li>
              <li className="rounded-xl border border-[#f3f4f6] p-3">
                <p className="m-0 text-sm font-bold text-[#111827]">{p.steps[1].title}</p>
                <p className="mb-0 mt-1 text-xs leading-5 text-[#6b7280]">{p.steps[1].body}</p>
              </li>
              <li className="rounded-xl border border-[#f3f4f6] p-3">
                <p className="m-0 text-sm font-bold text-[#111827]">{p.steps[2].title}</p>
                <p className="mb-0 mt-1 text-xs leading-5 text-[#6b7280]">{p.steps[2].body}</p>
              </li>
            </ol>
          </div>

          <footer className="shrink-0 border-t border-[#f3f4f6] bg-white px-5 py-4">
            <Link
              className="inline-flex items-center gap-2 rounded-md text-sm font-bold text-[#39b536] hover:text-[#2f9a2d] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
              onClick={onClose}
              to={siteLinks.tutorials ?? '/tutorials'}
            >
              <Share aria-hidden="true" className="size-4" />
              {p.openPage}
            </Link>
          </footer>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

import type { ReactNode } from 'react'

export function MethodHeader({ icon, title, description }: { icon: ReactNode; title: string; description: string }) {
  return (
    <div className="flex items-start gap-3">
      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-jade-50 text-jade-600">{icon}</span>
      <div className="min-w-0">
        <h3 className="m-0 text-base leading-6 font-bold text-slate-900">{title}</h3>
        <p className="mt-0.5 mb-0 text-sm leading-5 text-slate-500">{description}</p>
      </div>
    </div>
  )
}

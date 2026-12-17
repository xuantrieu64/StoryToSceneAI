import { Download, FileCheck2, Video } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'
import { useT } from '@/i18n'

export function StepsSection() {
  const t = useT()
  return (
    <section id={sectionIds.steps} aria-labelledby="steps-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading id="steps-title" layout="left" eyebrow={t.home.steps.eyebrow} title={t.home.steps.title} />
        <ol className="mt-10 grid grid-cols-1 gap-5 md:grid-cols-3 lg:mt-12 lg:gap-8">
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-slate-300 transition-colors group-hover:text-jade-500">01</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">{t.home.steps.items[0].title}</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">{t.home.steps.items[0].description}</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><FileCheck2 aria-hidden="true" className="size-3.5" />{t.home.steps.items[0].note}</p>
          </li>
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-jade-500 transition-colors">02</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">{t.home.steps.items[1].title}</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">{t.home.steps.items[1].description}</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><Video aria-hidden="true" className="size-3.5" />{t.home.steps.items[1].note}</p>
          </li>
          <li className="group flex flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 transition-colors hover:border-jade-200 lg:p-8">
            <span aria-hidden="true" className="text-[32px] leading-10 font-semibold tabular-nums text-slate-300 transition-colors group-hover:text-jade-500">03</span>
            <h3 className="mt-4 text-lg leading-6 font-bold text-slate-900">{t.home.steps.items[2].title}</h3>
            <p className="mt-2 flex-1 text-[13px] leading-6 text-slate-500">{t.home.steps.items[2].description}</p>
            <p className="mt-5 flex items-center gap-2 text-xs leading-4 font-medium text-jade-600"><Download aria-hidden="true" className="size-3.5" />{t.home.steps.items[2].note}</p>
          </li>
        </ol>
      </Container>
    </section>
  )
}

import { Play } from 'lucide-react'
import { Container } from '../features/home/components/shared/Container'
import { SiteHeader } from '../features/home/components/SiteHeader'
import { TutorialsCta } from '../features/tutorials/components/TutorialsCta'
import { useT } from '@/i18n'

function Tutorials() {
  const t = useT().tutorials
  return (
    <div className="min-h-svh bg-white font-sans text-slate-900">
      <SiteHeader page="tutorials" />
      <main>
        <section aria-labelledby="tutorials-title" className="bg-[radial-gradient(ellipse_at_0%_0%,#e6f6ef_0%,transparent_50%)] py-14 sm:py-16">
          <Container className="grid items-center gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:gap-14">
            <div>
              <p className="text-xs leading-4 font-semibold tracking-[0.12em] text-jade-600 uppercase">{t.eyebrow}</p>
              <h1 id="tutorials-title" className="mt-3 text-[clamp(1.875rem,9vw,2.25rem)] leading-[1.12] font-bold tracking-[-0.03em] text-slate-900 sm:text-[44px] lg:text-[48px]">
                {t.titleLead} <span className="sm:block">{t.page.titleCount}</span>
              </h1>
              <p className="mt-5 max-w-[520px] text-base leading-7 text-slate-600 sm:text-[17px]">
                {t.page.description}
              </p>
              <p className="mt-7 inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-sm leading-5 text-slate-600">
                {t.page.summary}
              </p>
            </div>
            <div className="relative grid aspect-[16/10] place-items-center overflow-hidden rounded-2xl bg-[linear-gradient(135deg,#202124_0%,#16171a_55%,#241f26_100%)] shadow-[0_30px_60px_-28px_rgb(15_23_42/0.6)]">
              <div aria-hidden="true" className="text-center">
                <p className="text-2xl font-bold tracking-[-0.02em] text-white sm:text-[28px]">StoryToScene</p>
                <p className="mt-2 text-sm text-slate-300">{t.page.heroTagline}</p>
              </div>
              <span aria-hidden="true" className="absolute bottom-5 left-5 inline-flex h-10 items-center gap-2 rounded-full bg-jade-500 px-4 text-sm font-semibold text-white">
                <Play className="size-3.5 fill-current" /> {t.page.heroBadge}
              </span>
            </div>
          </Container>
        </section>

        <section aria-labelledby="lessons-title" className="pb-16 lg:pb-20">
          <Container>
            <div className="flex items-end justify-between gap-4 border-b border-slate-200 pb-4">
              <h2 id="lessons-title" className="text-xl leading-7 font-bold tracking-[-0.01em] text-slate-900 sm:text-2xl">{t.stepsTitle}</h2>
              <p className="text-sm leading-5 text-slate-500">{t.page.stepsHint}</p>
            </div>
            <ol className="mt-8 grid grid-cols-1 gap-x-6 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
              {t.page.lessons.map((lesson, index) => (
                <li key={lesson.title}><TutorialCard number={String(index + 1).padStart(2, '0')} title={lesson.title} description={lesson.description} /></li>
              ))}
            </ol>
          </Container>
        </section>
        <TutorialsCta />
      </main>
    </div>
  )
}

function TutorialCard({ number, title, description }: { number: string; title: string; description: string }) {
  return (
    <article>
      <div className="relative grid aspect-[696/432] place-items-center overflow-hidden rounded-xl border border-slate-200 bg-[linear-gradient(135deg,#eef8f3,#f8fafc)] shadow-xs">
        <span className="grid size-12 place-items-center rounded-full bg-jade-500 text-white shadow-lg">
          <Play className="ml-0.5 size-5 fill-current" />
        </span>
        <span className="absolute top-2.5 left-2.5 rounded-md border border-slate-200 bg-white px-2 py-0.5 text-xs leading-5 font-bold tabular-nums text-slate-900">{number}</span>
      </div>
      <h3 className="mt-3.5 text-base leading-6 font-semibold text-slate-900">{title}</h3>
      <p className="mt-0.5 text-sm leading-5 text-slate-500">{description}</p>
    </article>
  )
}

export default Tutorials

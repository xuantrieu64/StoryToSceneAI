import { Star } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'
import { useT } from '@/i18n'

/** Avatar chữ cái đầu (chưa có ảnh chân dung thật từ Figma). */
function InitialsAvatar({ name }: { name: string }) {
  const parts = name.trim().split(/\s+/)
  const initials = (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  return (
    <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-full bg-slate-800 text-sm font-semibold text-white ring-2 ring-white">
      {initials}
    </span>
  )
}

export function TestimonialsSection() {
  const t = useT()
  return (
    <section id={sectionIds.testimonials} aria-labelledby="testimonials-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="testimonials-title"
          eyebrow={t.home.testimonials.eyebrow}
          title={t.home.testimonials.title}
          description={t.home.testimonials.description}
          className="max-w-3xl"
        />
        <ul className="mt-10 grid grid-cols-1 gap-5 md:grid-cols-3 lg:mt-14 lg:gap-8">
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label={t.home.testimonials.rating}>
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">{t.home.testimonials.items[0].quote}</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Trần Hoàng Nam" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Trần Hoàng Nam</span>
                  <span className="text-xs leading-4 text-slate-500">{t.home.testimonials.items[0].role}<em className="not-italic">{t.home.ticker.scenes[1].title}</em></span>
                </span>
              </figcaption>
            </figure>
          </li>
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label={t.home.testimonials.rating}>
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">{t.home.testimonials.items[1].quote}</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Lê Mai Chi" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Lê Mai Chi</span>
                  <span className="text-xs leading-4 text-slate-500">{t.home.testimonials.items[1].role}<em className="not-italic">{t.home.ticker.scenes[2].title}</em></span>
                </span>
              </figcaption>
            </figure>
          </li>
          <li>
            <figure className="flex h-full flex-col rounded-2xl border border-slate-200/70 bg-slate-50 p-6 lg:p-8">
              <div className="flex items-center gap-2">
                <span className="flex gap-0.5 text-amber-400" role="img" aria-label={t.home.testimonials.rating}>
                  <Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" /><Star aria-hidden="true" className="size-3.5 fill-current" />
                </span>
                <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">5.0 / 5.0</span>
              </div>
              <blockquote className="mt-4 flex-1 text-sm leading-6 text-slate-600 italic">{t.home.testimonials.items[2].quote}</blockquote>
              <figcaption className="mt-6 flex items-center gap-3 border-t border-slate-200/80 pt-5">
                <InitialsAvatar name="Vũ Đức Huy" />
                <span className="flex flex-col">
                  <span className="text-sm leading-5 font-semibold text-slate-900">Vũ Đức Huy</span>
                  <span className="text-xs leading-4 text-slate-500">{t.home.testimonials.items[2].role}</span>
                </span>
              </figcaption>
            </figure>
          </li>
        </ul>
      </Container>
    </section>
  )
}

import { ArrowRight } from 'lucide-react'
import { sectionIds } from '@/config/site-links'
import genreHaiHuoc from '@/assets/home/genres/hai-huoc.jpg'
import genreThanhXuan from '@/assets/home/genres/thanh-xuan.jpg'
import genreGiaDinh from '@/assets/home/genres/gia-dinh.jpg'
import genreSuThi from '@/assets/home/genres/su-thi.jpg'
import genreKinhDi from '@/assets/home/genres/kinh-di.jpg'
import genreHanhDong from '@/assets/home/genres/hanh-dong.jpg'
import genreTrinhTham from '@/assets/home/genres/trinh-tham.jpg'
import genreTienHiep from '@/assets/home/genres/tien-hiep.jpg'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'
import { useT } from '@/i18n'

function GenreCard({ code, tag, title, description, lens, image }: { code: string; tag: string; title: string; description: string; lens: string; image: string }) {
  return (
    <article className="group flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs transition-shadow hover:shadow-lg">
      <div className="aspect-[16/10] overflow-hidden">
        <img
          src={image}
          alt={title}
          width={512}
          height={279}
          loading="lazy"
          decoding="async"
          className="size-full object-cover transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none"
        />
      </div>
      <div className="flex flex-1 flex-col p-5">
        <p className="text-[11px] leading-4 font-semibold tracking-[0.06em] text-jade-600 uppercase">
          {code} / {tag}
        </p>
        <h3 className="mt-2 text-lg leading-6 font-bold text-slate-900">{title}</h3>
        <p className="mt-2 flex-1 text-[13px] leading-5 text-slate-500">{description}</p>
        <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3.5">
          <span className="text-xs leading-4 text-slate-500">{lens}</span>
          <ArrowRight aria-hidden="true" className="size-3.5 text-jade-500 transition-transform group-hover:translate-x-0.5" />
        </div>
      </div>
    </article>
  )
}

export function GenresSection() {
  const t = useT()
  return (
    <section id={sectionIds.genres} aria-labelledby="genres-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="genres-title"
          layout="split"
          eyebrow={t.home.genres.eyebrow}
          title={t.home.genres.title}
          description={t.home.genres.description}
        />
        <ul className="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:mt-12 lg:grid-cols-4 lg:gap-6">
          <li><GenreCard code="#01" tag={t.home.genres.items[0].tag} title={t.home.genres.items[0].title} description={t.home.genres.items[0].description} lens={t.home.genres.items[0].lens} image={genreHaiHuoc} /></li>
          <li><GenreCard code="#02" tag={t.home.genres.items[1].tag} title={t.home.genres.items[1].title} description={t.home.genres.items[1].description} lens={t.home.genres.items[1].lens} image={genreThanhXuan} /></li>
          <li><GenreCard code="#03" tag={t.home.genres.items[2].tag} title={t.home.genres.items[2].title} description={t.home.genres.items[2].description} lens={t.home.genres.items[2].lens} image={genreGiaDinh} /></li>
          <li><GenreCard code="#04" tag={t.home.genres.items[3].tag} title={t.home.genres.items[3].title} description={t.home.genres.items[3].description} lens={t.home.genres.items[3].lens} image={genreSuThi} /></li>
          <li><GenreCard code="#05" tag={t.home.genres.items[4].tag} title={t.home.genres.items[4].title} description={t.home.genres.items[4].description} lens="Low-Key Chiaroscuro" image={genreKinhDi} /></li>
          <li><GenreCard code="#06" tag={t.home.genres.items[5].tag} title={t.home.genres.items[5].title} description={t.home.genres.items[5].description} lens="Shaky-Cam Dynamic" image={genreHanhDong} /></li>
          <li><GenreCard code="#07" tag="Neo-noir mystery" title={t.home.genres.items[6].title} description={t.home.genres.items[6].description} lens="Noir Shadow & Slits" image={genreTrinhTham} /></li>
          <li><GenreCard code="#08" tag={t.home.genres.items[7].tag} title={t.home.genres.items[7].title} description={t.home.genres.items[7].description} lens="VFX Celestial Light" image={genreTienHiep} /></li>
        </ul>
      </Container>
    </section>
  )
}

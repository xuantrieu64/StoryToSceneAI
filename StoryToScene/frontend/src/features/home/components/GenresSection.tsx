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
  return (
    <section id={sectionIds.genres} aria-labelledby="genres-title" className="bg-white py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="genres-title"
          layout="split"
          eyebrow="Studio presets • 08 thể loại cốt lõi"
          title="Không gian cho mọi cốt truyện điện ảnh"
          description="Chọn phong cách thị giác và định hướng kể chuyện đặc thù. Studio tự động tinh chỉnh góc máy, ánh sáng và thoại phù hợp từng thể loại."
        />
        <ul className="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:mt-12 lg:grid-cols-4 lg:gap-6">
          <li><GenreCard code="#01" tag="Thôn quê hóm hỉnh" title="Hài hước đời sống" description="Tiết tấu nhanh, thoại hóm hỉnh, bắt trọn từng khoảnh khắc bình dị rộn rã tiếng cười." lens="18 phong cách lens" image={genreHaiHuoc} /></li>
          <li><GenreCard code="#02" tag="Học đường nhật ký" title="Thanh xuân hoài niệm" description="Trong trẻo, góc quay đón nắng dịu mát, lột tả trọn vẹn xúc cảm rung động đầu đời." lens="Tone pastel dịu" image={genreThanhXuan} /></li>
          <li><GenreCard code="#03" tag="Tình cảm gia đình" title="Gia đình ấm áp" description="Tình cảm dung dị qua mâm cơm gia đình, nhịp cắt tĩnh lặng giàu chiều sâu rung cảm." lens="Ánh sáng vàng ấm" image={genreGiaDinh} /></li>
          <li><GenreCard code="#04" tag="Sử thi cung đình" title="Sử thi hào hùng" description="Trang phục hoàng triều lộng lẫy, bối cảnh đại diện uy nghiêm với củ máy đại cảnh." lens="Toàn cảnh Anamorphic" image={genreSuThi} /></li>
          <li><GenreCard code="#05" tag="Dân gian rùng rợn" title="Kinh dị tâm linh" description="Huyền bí dân gian, bóng tối u ám bủa vây, nhịp thở ngắt quãng và âm vang rợn người." lens="Low-Key Chiaroscuro" image={genreKinhDi} /></li>
          <li><GenreCard code="#06" tag="Kiếm vũ đêm mưa" title="Hành động nhiệt huyết" description="Chuyển động dồn dập, tia lửa và chạm tóe sáng, củ máy lia góc nghiêng nghẹt thở." lens="Shaky-Cam Dynamic" image={genreHanhDong} /></li>
          <li><GenreCard code="#07" tag="Neo-noir mystery" title="Trinh thám ly kỳ" description="Manh mối mập mờ, ánh đèn ven rèm chớp tắt, những cú twist bẻ lái không thể đoán trước." lens="Noir Shadow & Slits" image={genreTrinhTham} /></li>
          <li><GenreCard code="#08" tag="Huyền huyễn vũ trụ" title="Tiên hiệp kỳ ảo" description="Pháp bảo huyền diệu, tiên cảnh bồng lai rực rỡ và những đại chiến rung chuyển đất trời." lens="VFX Celestial Light" image={genreTienHiep} /></li>
        </ul>
      </Container>
    </section>
  )
}

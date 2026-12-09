import { Play } from 'lucide-react'
import { Container } from '../features/home/components/shared/Container'
import { SiteHeader } from '../features/home/components/SiteHeader'
import { TutorialsCta } from '../features/tutorials/components/TutorialsCta'

function Tutorials() {
  return (
    <div className="min-h-svh bg-white font-sans text-slate-900">
      <SiteHeader page="tutorials" />
      <main>
        <section aria-labelledby="tutorials-title" className="bg-[radial-gradient(ellipse_at_0%_0%,#e6f6ef_0%,transparent_50%)] py-14 sm:py-16">
          <Container className="grid items-center gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:gap-14">
            <div>
              <p className="text-xs leading-4 font-semibold tracking-[0.12em] text-jade-600 uppercase">Hướng dẫn</p>
              <h1 id="tutorials-title" className="mt-3 text-[clamp(1.875rem,9vw,2.25rem)] leading-[1.12] font-bold tracking-[-0.03em] text-slate-900 sm:text-[44px] lg:text-[48px]">
                Học StoryToScene <span className="sm:block">qua 6 video ngắn</span>
              </h1>
              <p className="mt-5 max-w-[520px] text-base leading-7 text-slate-600 sm:text-[17px]">
                Mỗi bài hướng dẫn tập trung vào một bước trong quy trình, từ tạo dự án đến chuẩn bị kịch bản và phân cảnh.
              </p>
              <p className="mt-7 inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-sm leading-5 text-slate-600">
                6 bài học · khoảng 5 phút
              </p>
            </div>
            <div className="relative grid aspect-[16/10] place-items-center overflow-hidden rounded-2xl bg-[linear-gradient(135deg,#202124_0%,#16171a_55%,#241f26_100%)] shadow-[0_30px_60px_-28px_rgb(15_23_42/0.6)]">
              <div aria-hidden="true" className="text-center">
                <p className="text-2xl font-bold tracking-[-0.02em] text-white sm:text-[28px]">StoryToScene</p>
                <p className="mt-2 text-sm text-slate-300">Bắt đầu hành trình sáng tạo của bạn</p>
              </div>
              <span aria-hidden="true" className="absolute bottom-5 left-5 inline-flex h-10 items-center gap-2 rounded-full bg-jade-500 px-4 text-sm font-semibold text-white">
                <Play className="size-3.5 fill-current" /> Giới thiệu nền tảng
              </span>
            </div>
          </Container>
        </section>

        <section aria-labelledby="lessons-title" className="pb-16 lg:pb-20">
          <Container>
            <div className="flex items-end justify-between gap-4 border-b border-slate-200 pb-4">
              <h2 id="lessons-title" className="text-xl leading-7 font-bold tracking-[-0.01em] text-slate-900 sm:text-2xl">Từng bước thực hiện</h2>
              <p className="text-sm leading-5 text-slate-500">Các nội dung hướng dẫn</p>
            </div>
            <ol className="mt-8 grid grid-cols-1 gap-x-6 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
              <li><TutorialCard number="01" title="Tạo dự án đầu tiên" description="Thiết lập thông tin truyện, thể loại và phong cách hình ảnh." /></li>
              <li><TutorialCard number="02" title="Nhập nội dung truyện" description="Dán văn bản hoặc tải lên nội dung để chuẩn bị chuyển thể." /></li>
              <li><TutorialCard number="03" title="Tạo nhân vật" description="Xác định nhân vật chính và những đặc điểm cần giữ nhất quán." /></li>
              <li><TutorialCard number="04" title="Xây dựng kịch bản" description="Biến nội dung truyện thành các tập kịch bản dễ theo dõi." /></li>
              <li><TutorialCard number="05" title="Tạo phân cảnh" description="Chia kịch bản thành cảnh và cú máy theo nhịp câu chuyện." /></li>
              <li><TutorialCard number="06" title="Xuất bản nháp" description="Rà soát nội dung và chuẩn bị tài liệu cho quy trình sản xuất." /></li>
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

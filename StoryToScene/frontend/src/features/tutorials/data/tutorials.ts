/*
 * ============================================================================
 *  DỮ LIỆU TRANG HƯỚNG DẪN (/tutorials)
 * ============================================================================
 *  Cách cập nhật video:
 *   1. Upload video lên kênh YouTube của StoryToScene.
 *   2. Dán link vào trường `youtube` của bài tương ứng (đúng ngôn ngữ `vi` / `en`).
 *      Chấp nhận mọi dạng link: https://www.youtube.com/watch?v=XXXX, https://youtu.be/XXXX,
 *      https://www.youtube.com/shorts/XXXX, hoặc chỉ mã video (11 ký tự).
 *   3. Cập nhật `duration` theo độ dài thật của video (định dạng "m:ss").
 *
 *  ⚠️ PLACEHOLDER: hiện CHƯA có video thật – mọi `youtube` đang là `null`.
 *     Giao diện sẽ hiển thị "Video sắp ra mắt" cho tới khi có link.
 *     Thời lượng tiếng Việt lấy theo thiết kế Figma; bản tiếng Anh chưa có (null).
 *
 *  Tiêu đề / mô tả bài học nằm trong bộ dịch `src/i18n/locales/{vi,en}/tutorials.ts` (cùng thứ tự).
 *
 *  Thumbnail: ảnh minh họa từ thiết kế (src/assets/tutorials). Khi có video,
 *  có thể đặt `thumbnail: 'youtube'` để dùng ảnh bìa tự động của YouTube.
 * ============================================================================
 */
import lesson01 from '@/assets/tutorials/lesson-01.jpg'
import lesson02 from '@/assets/tutorials/lesson-02.jpg'
import lesson03 from '@/assets/tutorials/lesson-03.jpg'
import lesson04 from '@/assets/tutorials/lesson-04.jpg'
import lesson05 from '@/assets/tutorials/lesson-05.jpg'
import lesson06 from '@/assets/tutorials/lesson-06.jpg'
import lesson07 from '@/assets/tutorials/lesson-07.jpg'
import lesson08 from '@/assets/tutorials/lesson-08.jpg'
import lesson09 from '@/assets/tutorials/lesson-09.jpg'
import lesson10 from '@/assets/tutorials/lesson-10.jpg'
import lesson11 from '@/assets/tutorials/lesson-11.jpg'
import lesson12 from '@/assets/tutorials/lesson-12.jpg'
import type { Messages } from '@/i18n'

export type TutorialLanguage = 'vi' | 'en'

export const tutorialLanguages: TutorialLanguage[] = ['vi', 'en']

/** Một video YouTube. `youtube`: link hoặc mã video; `null` = chưa có video. */
export type TutorialVideo = {
  youtube: string | null
  /** Thời lượng hiển thị, dạng "m:ss". `null` nếu chưa biết. */
  duration: string | null
}

export type Tutorial = {
  /** Số thứ tự hiển thị, vd. "01" */
  number: string
  title: string
  description: string
  /** Ảnh thumbnail (import từ assets) hoặc 'youtube' để dùng ảnh bìa của video. */
  thumbnail: string | 'youtube'
  /** Thumbnail nền tối (để chọn màu chữ/khung phù hợp) */
  darkThumbnail?: boolean
  videos: Record<TutorialLanguage, TutorialVideo>
}

const pending = (viDuration: string): Record<TutorialLanguage, TutorialVideo> => ({
  vi: { youtube: null, duration: viDuration },
  en: { youtube: null, duration: null },
})

/** Video giới thiệu tổng quan (Trailer) ở đầu trang. */
const trailerVideos: Record<TutorialLanguage, TutorialVideo> = {
  vi: { youtube: null, duration: '0:42' },
  en: { youtube: null, duration: null },
}

export function getTrailer(t: Messages) {
  return { ...t.tutorials.trailer, videos: trailerVideos }
}

/** Dữ liệu cố định từng bài (thứ tự khớp `t.tutorials.lessons`). */
const lessonMeta: Omit<Tutorial, 'title' | 'description'>[] = [
  { number: '01', thumbnail: lesson01, videos: pending('0:39') },
  { number: '02', thumbnail: lesson02, videos: pending('0:44') },
  { number: '03', thumbnail: lesson03, videos: pending('0:37') },
  { number: '04', thumbnail: lesson04, videos: pending('0:25') },
  { number: '05', thumbnail: lesson05, videos: pending('0:36') },
  { number: '06', thumbnail: lesson06, videos: pending('0:32') },
  { number: '07', thumbnail: lesson07, videos: pending('0:35') },
  { number: '08', thumbnail: lesson08, videos: pending('0:39') },
  { number: '09', thumbnail: lesson09, darkThumbnail: true, videos: pending('0:32') },
  { number: '10', thumbnail: lesson10, videos: pending('0:23') },
  { number: '11', thumbnail: lesson11, videos: pending('0:33') },
  { number: '12', thumbnail: lesson12, videos: pending('0:32') },
]

export function getTutorials(t: Messages): Tutorial[] {
  return lessonMeta.map((meta, i) => ({ ...meta, ...t.tutorials.lessons[i] }))
}

/** Tổng thời lượng các bài tiếng Việt – không phụ thuộc ngôn ngữ giao diện. */
export const lessonVideos = lessonMeta.map((meta) => meta.videos)

import { getGenres } from '@/features/home/data/home-content'
import type { Messages } from '@/i18n'
import type { ProjectSettingKey, StoryGenreId, VisualStyleId } from '../types/project'

/*
 * Danh mục cố định (id + ảnh) dùng cho lưu trữ/kiểm tra hợp lệ – không phụ thuộc ngôn ngữ.
 * Tên & mô tả hiển thị lấy từ bộ dịch qua các hàm `get…(t)`.
 */

export type CatalogOption<Id extends string> = {
  id: Id
  name: string
  description: string
  image: string
}

/* --------------------------- Phong cách hình ảnh --------------------------- */

const visualStyleImages: Record<VisualStyleId, string> = {
  'anime-90s': '/assets/story-styles/anime-90s.png',
  'chinese-classic': '/assets/story-styles/chinese-classic.png',
  'flat-2d': '/assets/story-styles/flat-2d.png',
  'urban-cinema': '/assets/story-styles/urban-cinema.png',
  'traditional-ink': '/assets/story-styles/traditional-ink.png',
  'fantasy-cinema': '/assets/story-styles/fantasy-cinema.png',
}

export const visualStyleIds = Object.keys(visualStyleImages) as VisualStyleId[]

export function getVisualStyles(t: Messages): CatalogOption<VisualStyleId>[] {
  return visualStyleIds.map((id) => ({ id, ...t.dashboard.visualStyles[id], image: visualStyleImages[id] }))
}

export const visualStyleImage = (id: VisualStyleId | null) => (id ? visualStyleImages[id] ?? null : null)

/* ----------------------------- Thể loại truyện ----------------------------- */

/** ID cố định cho 8 thể loại của trang chủ (theo thứ tự `#01`…`#08`). */
export const storyGenreIds: StoryGenreId[] = ['hai-huoc', 'thanh-xuan', 'gia-dinh', 'su-thi', 'kinh-di', 'hanh-dong', 'trinh-tham', 'tien-hiep']

/** Dùng chung tên, mô tả và ảnh với mục "Thể loại" trên trang chủ. */
export function getStoryGenres(t: Messages): CatalogOption<StoryGenreId>[] {
  return getGenres(t).flatMap((genre, i) => {
    const id = storyGenreIds[i]
    return id ? [{ id, name: genre.title, description: genre.description, image: genre.src }] : []
  })
}

/* --------------------------------- Bối cảnh -------------------------------- */

export const settingFieldKeys: ProjectSettingKey[] = ['era', 'location', 'people', 'costume', 'architecture', 'signage', 'dailyLife', 'forbidden']

export function getSettingFields(t: Messages): { key: ProjectSettingKey; label: string; placeholder: string }[] {
  return settingFieldKeys.map((key) => ({ key, ...t.dashboard.settingFields[key] }))
}

export function findOptionName<Id extends string>(options: CatalogOption<Id>[], id: Id | null) {
  return id ? (options.find((option) => option.id === id)?.name ?? null) : null
}

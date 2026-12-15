import type { ProjectSettingKey } from '../types/project'

export const settingFields: { key: ProjectSettingKey; label: string; placeholder: string }[] = [
  { key: 'era', label: 'Thời đại', placeholder: 'vd. Hiện đại, 2020s · Thế kỷ 18 thờ...' },
  { key: 'location', label: 'Nơi chốn', placeholder: 'vd. TP.HCM, Việt Nam · Kinh thành...' },
  { key: 'people', label: 'Con người', placeholder: 'vd. Người Việt; da, tóc, dáng theo ...' },
  { key: 'costume', label: 'Trang phục', placeholder: 'vd. Đồ công sở, áo thun · Áo tứ thâ...' },
  { key: 'architecture', label: 'Kiến trúc, đường phố', placeholder: 'vd. Nhà ống, hẻm, xe máy, cà phê ...' },
  { key: 'signage', label: 'Chữ trên biển hiệu', placeholder: 'vd. Tiếng Việt · Không có chữ đọc ...' },
  { key: 'dailyLife', label: 'Chi tiết đời sống', placeholder: 'vd. Tiền đồng, phở, trà đá · Trầu c...' },
  { key: 'forbidden', label: 'Không được xuất hiện', placeholder: 'vd. Biển hiệu chữ Hán, đèn lồng đỏ...' },
]

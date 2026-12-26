/*
 * Hiểu tin nhắn gửi Trợ lý đạo diễn (mô phỏng bằng từ khóa, chưa có AI):
 *   "Lập bảng phân cảnh cho tập này"       → generate
 *   "cú máy 5 đổi sang toàn cảnh"          → editShot (cỡ cảnh và/hoặc chuyển động máy)
 *   "tạo ảnh cả tập" / "tạo lại ảnh cú máy 3" → frames (bước Khung hình)
 *   còn lại                                 → unknown (trợ lý gợi ý cách nhắn)
 * Hiểu cả lệnh tiếng Anh tương ứng ("shot 5 change to wide shot", "generate images"…).
 * TODO(api): thay bằng phân tích của AI khi backend sẵn sàng.
 */
import type { CameraMove, ShotSize } from './storyboard-storage'

export type DirectorCommand =
  | { kind: 'generate' }
  | { kind: 'frames'; shotNumber?: number }
  | { kind: 'voice' }
  | { kind: 'clips'; shotNumber?: number }
  | { kind: 'export' }
  | { kind: 'editShot'; shotNumber: number; size?: ShotSize; movement?: CameraMove }
  | { kind: 'editShotMissingChange'; shotNumber: number }
  | { kind: 'unknown' }

const normalize = (text: string) => text.normalize('NFC').toLocaleLowerCase('vi').replace(/\s+/g, ' ').trim()

/** Từ khóa → cỡ cảnh / chuyển động (đặt cụm dài trước để "toàn cảnh" không bị "cảnh" nuốt). */
const SIZE_KEYWORDS: [string, ShotSize][] = [
  ['extreme wide', 'Viễn cảnh'],
  ['extreme close', 'Đặc tả'],
  ['over the shoulder', 'Qua vai (OTS)'],
  ['over-the-shoulder', 'Qua vai (OTS)'],
  ['dynamic medium', 'Trung cận động'],
  ['qua vai', 'Qua vai (OTS)'],
  ['ots', 'Qua vai (OTS)'],
  ['trung cận', 'Trung cận động'],
  ['viễn cảnh', 'Viễn cảnh'],
  ['toàn cảnh', 'Toàn cảnh'],
  ['trung cảnh', 'Trung cảnh'],
  ['cận cảnh', 'Cận cảnh'],
  ['cận mặt', 'Cận cảnh'],
  ['đặc tả', 'Đặc tả'],
  ['wide', 'Toàn cảnh'],
  ['medium', 'Trung cảnh'],
  ['close-up', 'Cận cảnh'],
  ['close up', 'Cận cảnh'],
  ['closeup', 'Cận cảnh'],
]
const MOVE_KEYWORDS: [string, CameraMove][] = [
  ['máy tĩnh', 'Đứng yên'],
  ['đứng yên', 'Đứng yên'],
  ['nâng máy', 'Nâng máy chậm'],
  ['crane up', 'Nâng máy chậm'],
  ['bám theo', 'Bám theo nhanh'],
  ['tracking', 'Bám theo nhanh'],
  ['quay vọt', 'Quay vọt'],
  ['whip pan', 'Quay vọt'],
  ['lia', 'Lia máy'],
  ['đẩy', 'Đẩy chậm vào'],
  ['zoom in', 'Đẩy chậm vào'],
  ['kéo', 'Kéo ra'],
  ['zoom out', 'Kéo ra'],
  ['cầm tay', 'Máy cầm tay'],
  ['handheld', 'Máy cầm tay'],
  ['static', 'Đứng yên'],
  ['pan', 'Lia máy'],
  ['push in', 'Đẩy chậm vào'],
  ['pull out', 'Kéo ra'],
]

const findKeyword = <T,>(text: string, keywords: [string, T][]) => keywords.find(([keyword]) => text.includes(keyword))?.[1]

export function parseDirectorCommand(message: string): DirectorCommand {
  const text = normalize(message)

  const shot = text.match(/(?:cú máy|cú|shot)\s*(?:số\s*)?#?(\d{1,3})/u)

  // Xuất phim / tạo video (clip)
  if (/(xuất phim|xuất video|render phim|export (?:the )?(?:film|movie|video))/u.test(text)) return { kind: 'export' }
  if (/(video|clip)/u.test(text) && /(tạo|dựng|làm lại|sinh|render|create|generate|make|regenerate|redo)/u.test(text)) {
    return shot ? { kind: 'clips', shotNumber: Number(shot[1]) } : { kind: 'clips' }
  }

  // Lồng tiếng cả tập
  if (/(lồng tiếng|đọc thoại|đọc lời|thu giọng|voice|dub|narrat)/u.test(text)) return { kind: 'voice' }

  // Tạo / tạo lại ảnh (khung hình) – xét trước để "tạo lại ảnh cú máy 3" không bị hiểu là sửa cú máy
  if (/(ảnh|khung hình|hình minh họa|image|frame|picture)/u.test(text) && /(tạo|vẽ|sinh|làm lại|render|create|generate|draw|make|regenerate|redo)/u.test(text)) {
    return shot ? { kind: 'frames', shotNumber: Number(shot[1]) } : { kind: 'frames' }
  }

  if (shot) {
    const shotNumber = Number(shot[1])
    // Chỉ xét phần sau số cú máy để "cú máy 5 …" không bị chính chữ "máy" làm lệch
    const rest = text.slice((shot.index ?? 0) + shot[0].length)
    const size = findKeyword(rest, SIZE_KEYWORDS)
    const movement = findKeyword(rest, MOVE_KEYWORDS)
    if (!size && !movement) return { kind: 'editShotMissingChange', shotNumber }
    return { kind: 'editShot', shotNumber, ...(size ? { size } : {}), ...(movement ? { movement } : {}) }
  }

  const wantsBoard =
    /(lập|tạo|chia|làm|viết|lên|build|create|make|generate)/u.test(text) && /(phân cảnh|bảng|cú máy|storyboard|shot list|board)/u.test(text)
  if (wantsBoard || text.includes('storyboard')) return { kind: 'generate' }

  return { kind: 'unknown' }
}

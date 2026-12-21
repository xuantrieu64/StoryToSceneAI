/*
 * Phiên làm việc với Trợ lý đạo diễn theo dự án (bộ nhớ trong trang, không lưu localStorage):
 * hội thoại, tập đang chọn, các tập đang lập phân cảnh.
 * Mục 5 (Phân cảnh) và mục 6 (Khung hình) dùng chung phiên này → chuyển qua lại không mất
 * hội thoại hay tiến trình, kể cả khi màn hình được dựng lại. Tải lại trang thì bắt đầu phiên mới.
 * TODO(api): lưu hội thoại ở backend.
 */
import { useSyncExternalStore } from 'react'

export type DirectorMessage = { id: number; role: 'assistant' | 'user'; text: string; tone?: 'error' }

export type DirectorSession = {
  messages: DirectorMessage[]
  nextId: number
  episodeId: string | null
  /** Tập đang được lập bảng phân cảnh. */
  generating: Record<string, true>
}

/** Lời chào lưu bằng khóa này; khi hiển thị đổi sang `t.storyboard.greeting` theo ngôn ngữ hiện tại. */
export const DIRECTOR_GREETING = '__director_greeting__'

const sessions = new Map<string, DirectorSession>()
const listeners = new Map<string, Set<() => void>>()

const freshSession = (): DirectorSession => ({ messages: [{ id: 0, role: 'assistant', text: DIRECTOR_GREETING }], nextId: 1, episodeId: null, generating: {} })

function getSession(projectId: string) {
  let session = sessions.get(projectId)
  if (!session) {
    session = freshSession()
    sessions.set(projectId, session)
  }
  return session
}

export function updateSession(projectId: string, update: (session: DirectorSession) => Partial<DirectorSession>) {
  const current = getSession(projectId)
  sessions.set(projectId, { ...current, ...update(current) })
  listeners.get(projectId)?.forEach((listener) => listener())
}

export function pushMessage(projectId: string, role: DirectorMessage['role'], text: string, tone?: 'error') {
  updateSession(projectId, (session) => ({
    messages: [...session.messages, { id: session.nextId, role, text, ...(tone ? { tone } : {}) }],
    nextId: session.nextId + 1,
  }))
}

export function hydrateMessages(
  projectId: string,
  serverMessages: Array<{ sender: string; message_text: string }>,
) {
  if (!Array.isArray(serverMessages) || serverMessages.length === 0) return

  updateSession(projectId, (session) => {
    let nextId = session.nextId
    const mapped: DirectorMessage[] = [
      { id: 0, role: 'assistant', text: DIRECTOR_GREETING },
      ...serverMessages.map((msg) => ({
        id: nextId++,
        role: (msg.sender === 'user' ? 'user' : 'assistant') as DirectorMessage['role'],
        text: msg.message_text,
      })),
    ]

    return { messages: mapped, nextId }
  })
}

export function resetConversation(projectId: string) {
  updateSession(projectId, (session) => ({ messages: [{ id: session.nextId, role: 'assistant', text: DIRECTOR_GREETING }], nextId: session.nextId + 1 }))
}

export function useDirectorSession(projectId: string) {
  return useSyncExternalStore(
    (listener) => {
      const set = listeners.get(projectId) ?? new Set()
      set.add(listener)
      listeners.set(projectId, set)
      return () => set.delete(listener)
    },
    () => getSession(projectId),
  )
}

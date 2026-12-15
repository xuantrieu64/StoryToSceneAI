import type { AiChatQuota } from '@/types/auth'

const EVENT_NAME = 'storytoscene:ai-quota-updated'

let latestQuota: AiChatQuota | null = null

export function publishAiChatQuota(quota: AiChatQuota | null | undefined) {
  if (!quota) return
  latestQuota = quota
  window.dispatchEvent(new CustomEvent<AiChatQuota | null>(EVENT_NAME, { detail: quota }))
}

export function clearAiChatQuota() {
  latestQuota = null
  window.dispatchEvent(new CustomEvent<AiChatQuota | null>(EVENT_NAME, { detail: null }))
}

export function getLatestAiChatQuota(): AiChatQuota | null {
  return latestQuota
}

export function subscribeAiChatQuota(listener: (quota: AiChatQuota | null) => void): () => void {
  const handler = (event: Event) => {
    const custom = event as CustomEvent<AiChatQuota | null>
    listener(custom.detail ?? null)
  }
  window.addEventListener(EVENT_NAME, handler)
  return () => window.removeEventListener(EVENT_NAME, handler)
}

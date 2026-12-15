import type { AiChatQuota } from '@/types/auth'

const EVENT_NAME = 'storytoscene:ai-quota-updated'

let latestQuota: AiChatQuota | null = null

export function publishAiChatQuota(quota: AiChatQuota | null | undefined) {
  if (!quota) return
  latestQuota = quota
  window.dispatchEvent(new CustomEvent<AiChatQuota>(EVENT_NAME, { detail: quota }))
}

export function getLatestAiChatQuota(): AiChatQuota | null {
  return latestQuota
}

export function subscribeAiChatQuota(listener: (quota: AiChatQuota) => void): () => void {
  const handler = (event: Event) => {
    const custom = event as CustomEvent<AiChatQuota>
    if (custom.detail) listener(custom.detail)
  }
  window.addEventListener(EVENT_NAME, handler)
  return () => window.removeEventListener(EVENT_NAME, handler)
}

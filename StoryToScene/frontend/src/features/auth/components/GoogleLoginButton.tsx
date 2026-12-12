import { useEffect, useRef, type ComponentProps } from 'react'
import { cn } from '@/lib/utils'
import { getT, useLocale, useT } from '@/i18n'

declare global {
  interface Window {
    google?: {
      accounts: {
        id: {
          initialize: (config: { client_id: string; callback: (response: { credential?: string }) => void }) => void
          renderButton: (parent: HTMLElement, options: Record<string, unknown>) => void
          disableAutoSelect: () => void
        }
      }
    }
    __storyToSceneGoogleLogin?: {
      clientId: string | null
      onCredential: Props['onCredential'] | null
      onFailure: Props['onFailure'] | null
    }
  }
}

type Props = ComponentProps<'div'> & {
  onCredential: (credential: string) => void
  onFailure: (message: string) => void
}

let googleScriptPromise: Promise<void> | null = null

function getGoogleLoginState() {
  window.__storyToSceneGoogleLogin ??= {
    clientId: null,
    onCredential: null,
    onFailure: null,
  }
  return window.__storyToSceneGoogleLogin
}

function loadGoogleScript(): Promise<void> {
  if (window.google) return Promise.resolve()
  if (googleScriptPromise) return googleScriptPromise

  googleScriptPromise = new Promise((resolve, reject) => {
    const existing = document.querySelector<HTMLScriptElement>('script[data-google-identity]')
    if (existing) {
      existing.addEventListener('load', () => resolve(), { once: true })
      existing.addEventListener('error', () => reject(new Error(getT().auth.google.loadFailed)), { once: true })
      return
    }
    const script = document.createElement('script')
    script.src = 'https://accounts.google.com/gsi/client'
    script.async = true
    script.defer = true
    script.dataset.googleIdentity = 'true'
    script.onload = () => resolve()
    script.onerror = () => reject(new Error(getT().auth.google.loadFailed))
    document.head.appendChild(script)
  })

  return googleScriptPromise
}

export function GoogleLoginButton({ onCredential, onFailure, className, ...props }: Props) {
  const t = useT()
  const locale = useLocale()
  const containerRef = useRef<HTMLDivElement>(null)
  const callbacksRef = useRef({ onCredential, onFailure })

  useEffect(() => {
    callbacksRef.current = { onCredential, onFailure }
    const state = getGoogleLoginState()
    state.onCredential = onCredential
    state.onFailure = onFailure
  }, [onCredential, onFailure])

  useEffect(() => {
    const state = getGoogleLoginState()
    return () => {
      if (state.onCredential === callbacksRef.current.onCredential) state.onCredential = null
      if (state.onFailure === callbacksRef.current.onFailure) state.onFailure = null
    }
  }, [])

  useEffect(() => {
    const clientId = import.meta.env.VITE_GOOGLE_CLIENT_ID
    if (!clientId) {
      callbacksRef.current.onFailure(getT().auth.google.notConfigured)
      return
    }

    let active = true
    void loadGoogleScript()
      .then(() => {
        if (!active || !containerRef.current || !window.google) return

        const state = getGoogleLoginState()
        if (state.clientId !== clientId) {
          window.google.accounts.id.disableAutoSelect()
          window.google.accounts.id.initialize({
            client_id: clientId,
            callback: ({ credential }) => {
              const callbacks = getGoogleLoginState()
              if (!credential) {
                callbacks.onFailure?.(getT().auth.google.noCredential)
                return
              }
              callbacks.onCredential?.(credential)
            },
          })
          state.clientId = clientId
        }
        window.google.accounts.id.renderButton(containerRef.current, {
          type: 'standard',
          theme: 'outline',
          size: 'large',
          text: 'continue_with',
          shape: 'rectangular',
          logo_alignment: 'left',
          width: containerRef.current.clientWidth || 360,
          // Nút do Google vẽ trong iframe → truyền ngôn ngữ giao diện; đổi ngôn ngữ thì vẽ lại.
          locale,
        })
      })
      .catch((error) => {
        if (active) {
          callbacksRef.current.onFailure(error instanceof Error ? error.message : getT().auth.google.signInLoadFailed)
        }
      })

    return () => {
      active = false
    }
  }, [locale])

  return (
    <div
      ref={containerRef}
      aria-label={t.auth.google.buttonLabel}
      className={cn('flex min-h-12 w-full items-center justify-center overflow-hidden [&>div]:!w-full', className)}
      {...props}
    />
  )
}

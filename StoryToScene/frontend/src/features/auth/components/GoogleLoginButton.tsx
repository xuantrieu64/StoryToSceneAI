import { useEffect, useRef, type ComponentProps } from 'react'
import { cn } from '@/lib/utils'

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
  }
}

type Props = ComponentProps<'div'> & {
  onCredential: (credential: string) => void
  onFailure: (message: string) => void
}

let googleScriptPromise: Promise<void> | null = null

function loadGoogleScript(): Promise<void> {
  if (window.google) return Promise.resolve()
  if (googleScriptPromise) return googleScriptPromise

  googleScriptPromise = new Promise((resolve, reject) => {
    const existing = document.querySelector<HTMLScriptElement>('script[data-google-identity]')
    if (existing) {
      existing.addEventListener('load', () => resolve(), { once: true })
      existing.addEventListener('error', () => reject(new Error('Không thể tải Google Identity Services.')), { once: true })
      return
    }
    const script = document.createElement('script')
    script.src = 'https://accounts.google.com/gsi/client'
    script.async = true
    script.defer = true
    script.dataset.googleIdentity = 'true'
    script.onload = () => resolve()
    script.onerror = () => reject(new Error('Không thể tải Google Identity Services.'))
    document.head.appendChild(script)
  })

  return googleScriptPromise
}

export function GoogleLoginButton({ onCredential, onFailure, className, ...props }: Props) {
  const containerRef = useRef<HTMLDivElement>(null)
  const initializedRef = useRef(false)

  useEffect(() => {
    const clientId = import.meta.env.VITE_GOOGLE_CLIENT_ID
    if (!clientId) {
      onFailure('Google OAuth chưa được cấu hình.')
      return
    }

    let active = true
    void loadGoogleScript()
      .then(() => {
        if (!active || initializedRef.current || !containerRef.current || !window.google) return

        initializedRef.current = true
        window.google.accounts.id.disableAutoSelect()
        window.google.accounts.id.initialize({
          client_id: clientId,
          callback: ({ credential }) => {
            if (!credential) {
              onFailure('Google không cung cấp thông tin đăng nhập.')
              return
            }
            onCredential(credential)
          },
        })
        window.google.accounts.id.renderButton(containerRef.current, {
          type: 'standard',
          theme: 'outline',
          size: 'large',
          text: 'continue_with',
          shape: 'rectangular',
          logo_alignment: 'left',
          width: containerRef.current.clientWidth || 360,
          locale: 'vi',
        })
      })
      .catch((error) => {
        if (active) onFailure(error instanceof Error ? error.message : 'Không thể tải Google Sign-In.')
      })

    return () => {
      active = false
    }
  }, [onCredential, onFailure])

  return (
    <div
      ref={containerRef}
      aria-label="Đăng nhập bằng Google"
      className={cn('flex min-h-12 w-full items-center justify-center overflow-hidden [&>div]:!w-full', className)}
      {...props}
    />
  )
}

import axios, { AxiosError, type AxiosRequestConfig, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import { getAccessToken, setAccessToken } from '@/auth/tokenStorage'
import type { ApiError, ApiFieldErrors, SessionResponse } from '@/types/auth'

const configuredBaseUrl = (import.meta.env.VITE_API_URL as string | undefined)?.trim().replace(/\/+$/, '')
const apiRootUrl = configuredBaseUrl
  ? configuredBaseUrl.replace(/\/v1$/i, '')
  : '/api'
const apiBaseUrl = configuredBaseUrl
  ? (/\/v1$/i.test(configuredBaseUrl) ? configuredBaseUrl : `${configuredBaseUrl}/v1`)
  : '/api/v1'

export const REFRESH_REQUEST_CONFIG = {
  requestedWith: 'XMLHttpRequest',
} as const

export const api = axios.create({
  baseURL: apiBaseUrl,
  timeout: 15_000,
  withCredentials: true,
  headers: {
    Accept: 'application/json',
  },
})

let refreshPromise: Promise<string> | null = null
let refreshSessionPromise: Promise<SessionResponse> | null = null
let loginRedirectStarted = false

function normalizeApiError(error: unknown): ApiError {
  if (error instanceof AxiosError) {
    const data = error.response?.data
    const record = typeof data === 'object' && data !== null
      ? data as Record<string, unknown>
      : {}
    const rawFieldErrors = record.errors
    let fieldErrors: ApiFieldErrors | undefined

    if (typeof rawFieldErrors === 'object' && rawFieldErrors !== null) {
      fieldErrors = {}
      for (const [field, value] of Object.entries(rawFieldErrors)) {
        if (Array.isArray(value)) {
          fieldErrors[field] = value.filter((item): item is string => typeof item === 'string')
        }
      }
    }

    return {
      code: typeof record.code === 'string' ? record.code : 'unknown_error',
      message: typeof record.message === 'string'
        ? record.message
        : error.response
          ? 'Không thể hoàn tất yêu cầu. Vui lòng thử lại.'
          : 'Không thể kết nối máy chủ. Vui lòng thử lại.',
      status: error.response?.status ?? 0,
      fieldErrors,
    }
  }

  return {
    code: 'network_error',
    message: 'Không thể kết nối máy chủ. Vui lòng thử lại.',
    status: 0,
  }
}

function shouldSkipRefresh(url: string | undefined): boolean {
  if (! url) return false
  return /\/auth\/(?:login|register|verify-email|resend-otp|google|refresh|2fa\/(?:verify|resend))(?:[/?]|$)/.test(url)
}

function redirectToLoginOnce(): void {
  if (loginRedirectStarted) return
  loginRedirectStarted = true
  setAccessToken(null)
  window.location.replace('/login')
}

export function refreshSession(): Promise<SessionResponse> {
  if (refreshSessionPromise) return refreshSessionPromise

  refreshSessionPromise = api.post<SessionResponse>(
    '/auth/refresh',
    undefined,
    {
      headers: {
        'X-Requested-With': REFRESH_REQUEST_CONFIG.requestedWith,
      },
    },
  ).then((response) => {
    setAccessToken(response.data.access_token)
    return response.data
  }).finally(() => {
    refreshSessionPromise = null
  })

  return refreshSessionPromise
}

async function refreshAccessToken(): Promise<string> {
  if (refreshPromise) return refreshPromise

  refreshPromise = refreshSession().then((session) => session.access_token).finally(() => {
    refreshPromise = null
  })

  return refreshPromise
}

export function isApiError(error: unknown): error is ApiError {
  if (typeof error !== 'object' || error === null) return false
  const record = error as Record<string, unknown>
  return typeof record.code === 'string'
    && typeof record.message === 'string'
    && typeof record.status === 'number'
}

api.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  const token = getAccessToken()
  if (token) config.headers.set('Authorization', `Bearer ${token}`)
  return config
})

type RetryableRequestConfig = AxiosRequestConfig & { _authRetry?: boolean }

api.interceptors.response.use(
  (response: AxiosResponse) => response,
  async (error: unknown) => {
    const axiosError = error instanceof AxiosError ? error : null
    const status = axiosError?.response?.status
    const originalRequest = axiosError?.config as RetryableRequestConfig | undefined

    if (
      status === 401
      && originalRequest
      && ! originalRequest._authRetry
      && ! shouldSkipRefresh(originalRequest.url)
    ) {
      originalRequest._authRetry = true

      try {
        const token = await refreshAccessToken()
        originalRequest.headers = originalRequest.headers ?? {}
        if ('set' in originalRequest.headers && typeof originalRequest.headers.set === 'function') {
          originalRequest.headers.set('Authorization', `Bearer ${token}`)
        } else {
          originalRequest.headers.Authorization = `Bearer ${token}`
        }
        return api.request(originalRequest)
      } catch {
        redirectToLoginOnce()
      }
    }

    return Promise.reject(normalizeApiError(error))
  },
)

export async function getBackendHealth(): Promise<unknown> {
  const response = await axios.get(`${apiRootUrl}/health`, {
    timeout: 15_000,
    headers: { Accept: 'application/json' },
  })
  return response.data
}
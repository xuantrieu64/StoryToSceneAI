import axios, { AxiosError, type AxiosRequestConfig, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import { getAccessToken, setAccessToken } from '@/auth/tokenStorage'
import { getLocale, getT } from '@/i18n'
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
          ? getT().common.genericError
          : error.code === 'ECONNABORTED'
            ? getT().common.timeoutError
            : getT().common.networkError,
      status: error.response?.status ?? 0,
      fieldErrors,
    }
  }

  return {
    code: 'network_error',
    message: getT().common.networkError,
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

/** Báo ngôn ngữ giao diện cho backend để thông báo lỗi / email trả về đúng ngôn ngữ. */
function withLocale(config: InternalAxiosRequestConfig) {
  config.headers.set('Accept-Language', getLocale())
  return config
}

api.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  withLocale(config)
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
    headers: { Accept: 'application/json', 'Accept-Language': getLocale() },
  })
  return response.data
}

/* ------------------------------------------------------------------------- */
/* Blog & Quản trị: API gốc /api (không /v1), xác thực bằng token Sanctum     */
/* riêng, tách khỏi phiên JWT của người dùng ở trên.                          */
/* ------------------------------------------------------------------------- */

/** Khóa lưu token đăng nhập quản trị (Sanctum Bearer token). */
export const AUTH_TOKEN_KEY = 'storytoscene.auth.token'

export function getAuthToken(): string | null {
  try {
    return window.localStorage.getItem(AUTH_TOKEN_KEY)
  } catch {
    return null
  }
}

export function setAuthToken(token: string | null) {
  try {
    if (token) window.localStorage.setItem(AUTH_TOKEN_KEY, token)
    else window.localStorage.removeItem(AUTH_TOKEN_KEY)
  } catch {
    /* localStorage bị chặn: phiên chỉ tồn tại trong tab hiện tại */
  }
}

export const rootApi = axios.create({
  // Mặc định đi qua nginx cùng origin (/api → Laravel).
  baseURL: apiRootUrl,
  headers: {
    Accept: 'application/json',
  },
  withCredentials: true,
})

rootApi.interceptors.request.use((config) => {
  withLocale(config)
  const token = getAuthToken()
  if (token) config.headers.set('Authorization', `Bearer ${token}`)
  return config
})

// Token hết hạn / bị thu hồi khi đang ở khu quản trị → về trang đăng nhập, giữ lại trang đang mở.
rootApi.interceptors.response.use(undefined, (error: unknown) => {
  if (error instanceof AxiosError && error.response?.status === 401 && getAuthToken()) {
    setAuthToken(null)
    const { pathname, search } = window.location
    if (pathname.startsWith('/admin') && pathname !== '/admin/login') {
      window.location.assign(`/admin/login?next=${encodeURIComponent(pathname + search)}`)
    }
  }
  return Promise.reject(error)
})

/** Thông báo lỗi dễ đọc từ phản hồi Laravel (validation 422, 403, 404…). */
export function apiErrorMessage(error: unknown, fallback = getT().common.genericError): string {
  if (error instanceof AxiosError) {
    const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined
    const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
    if (firstFieldError) return firstFieldError
    if (data?.message) return data.message
    if (!error.response) return error.code === 'ECONNABORTED' ? getT().common.timeoutError : getT().common.networkError
  }
  if (isApiError(error)) {
    const firstFieldError = error.fieldErrors ? Object.values(error.fieldErrors)[0]?.[0] : undefined
    return firstFieldError || error.message || fallback
  }
  return fallback
}

/** Lỗi validation theo từng trường (422). */
export function apiFieldErrors(error: unknown): Record<string, string> {
  if (error instanceof AxiosError && error.response?.status === 422) {
    const errors = (error.response.data as { errors?: Record<string, string[]> }).errors ?? {}
    return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0] ?? '']))
  }
  if (isApiError(error) && error.status === 422 && error.fieldErrors) {
    return Object.fromEntries(Object.entries(error.fieldErrors).map(([field, messages]) => [field, messages[0] ?? '']))
  }
  return {}
}

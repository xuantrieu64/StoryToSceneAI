import axios, { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import type { ApiError, ApiFieldErrors } from '@/types/auth'
import { getLocale, getT } from '@/i18n'
import { clearToken, getToken } from './auth-token'

/** Báo ngôn ngữ giao diện cho backend (middleware SetLocaleFromRequest) để thông báo lỗi / email trả về đúng ngôn ngữ. */
function withLocale(config: InternalAxiosRequestConfig) {
  config.headers.set('Accept-Language', getLocale())
  return config
}

const configuredBaseUrl = (import.meta.env.VITE_API_URL as string | undefined)?.trim().replace(/\/+$/, '')
const apiRootUrl = configuredBaseUrl
  ? configuredBaseUrl.replace(/\/v1$/i, '')
  : '/api'
const apiBaseUrl = configuredBaseUrl
  ? (/\/v1$/i.test(configuredBaseUrl) ? configuredBaseUrl : `${configuredBaseUrl}/v1`)
  : '/api/v1'

const ADMIN_TOKEN_KEY = 'admin_auth_token'

export function getAuthToken(): string | null {
  try {
    return localStorage.getItem(ADMIN_TOKEN_KEY)
  } catch {
    return null
  }
}

export function setAuthToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(ADMIN_TOKEN_KEY, token)
    else localStorage.removeItem(ADMIN_TOKEN_KEY)
  } catch {
    // Bỏ qua khi storage bị chặn
  }
}

export const rootApi = axios.create({
  baseURL: apiRootUrl,
  timeout: 30_000,
  withCredentials: false,
  headers: {
    Accept: 'application/json',
  },
})

rootApi.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  withLocale(config)
  if (!config.headers.has('Authorization')) {
    const token = getAuthToken()
    if (token) {
      config.headers.set('Authorization', `Bearer ${token}`)
    }
  }
  return config
})

export const api = axios.create({
  baseURL: apiBaseUrl,
  timeout: 30_000,
  withCredentials: false,
  withXSRFToken: false,
  headers: {
    Accept: 'application/json',
  },
})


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

    const firstFieldError = fieldErrors
      ? Object.values(fieldErrors).flat().find((msg) => msg.trim().length > 0)
      : undefined

    const status = error.response?.status ?? 0
    if (status >= 500) {
      return {
        code: 'server_error',
        message: getT().common.genericError,
        status,
      }
    }

    return {
      code: typeof record.code === 'string' ? record.code : 'unknown_error',
      message: firstFieldError
        ? firstFieldError
        : typeof record.message === 'string'
          ? record.message
          : error.response
            ? getT().common.genericError
            : getT().common.networkError,
      status,
      fieldErrors,
    }
  }

  return {
    code: 'network_error',
    message: getT().common.networkError,
    status: 0,
  }
}

export function isApiError(error: unknown): error is ApiError {
  if (typeof error !== 'object' || error === null) return false
  const record = error as Record<string, unknown>
  return typeof record.code === 'string'
    && typeof record.message === 'string'
    && typeof record.status === 'number'
}

export function apiFieldErrors(error: unknown): Record<string, string> {
  const raw: ApiFieldErrors = isApiError(error)
    ? (error.fieldErrors ?? {})
    : error instanceof AxiosError
      ? (normalizeApiError(error).fieldErrors ?? {})
      : {}

  const mapped: Record<string, string> = {}
  for (const [field, messages] of Object.entries(raw)) {
    const first = messages.find((m) => m.trim().length > 0)
    if (first) mapped[field] = first
  }
  return mapped
}

export function apiErrorMessage(
  error: unknown,
  fallback = getT().common.genericError,
): string {
  if (isApiError(error)) {
    const fieldMsg = Object.values(error.fieldErrors ?? {}).flat().find((m) => m.trim().length > 0)
    return fieldMsg ?? (error.message || fallback)
  }
  if (error instanceof AxiosError) {
    return normalizeApiError(error).message || fallback
  }
  if (error instanceof Error && error.message.trim().length > 0) {
    return error.message
  }
  return fallback
}

// src/lib/api.ts — ĐOẠN MỚI
api.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  withLocale(config)
  // Chỉ set nếu chưa có Authorization được set thủ công từ call site
  if (!config.headers.has('Authorization')) {
    const token = getToken()
    if (token) {
      config.headers.set('Authorization', `Bearer ${token}`)
    }
  }
  return config
})


api.interceptors.response.use(
  (response: AxiosResponse) => response,
  (error: unknown) => {
    if (error instanceof AxiosError && error.response?.status === 401) {
      const url = error.config?.url ?? ''
      // Không clear token nếu 401 là trong luồng auth (login sai, challenge invalid, xác nhận mật khẩu 2FA sai...)
      const isAuthFlow = /\/auth\/(login|google|register|verify-email|resend-otp|2fa(\/|$))/.test(url)
      if (!isAuthFlow) {
        clearToken()
        window.dispatchEvent(new Event('auth:session-expired'))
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

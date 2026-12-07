import axios, { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import type { ApiError, ApiFieldErrors } from '@/types/auth'

const configuredBaseUrl = (import.meta.env.VITE_API_URL as string | undefined)?.trim().replace(/\/+$/, '')
const apiRootUrl = configuredBaseUrl
  ? configuredBaseUrl.replace(/\/v1$/i, '')
  : '/api'
const apiBaseUrl = configuredBaseUrl
  ? (/\/v1$/i.test(configuredBaseUrl) ? configuredBaseUrl : `${configuredBaseUrl}/v1`)
  : '/api/v1'

export const api = axios.create({
  baseURL: apiBaseUrl,
  timeout: 15_000,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
  },
})

let csrfCookiePromise: Promise<void> | null = null

export function initializeCsrfCookie(): Promise<void> {
  if (!csrfCookiePromise) {
    csrfCookiePromise = api.get('/auth/csrf').then(() => undefined).catch((error: unknown) => {
      csrfCookiePromise = null
      throw error
    })
  }

  return csrfCookiePromise
}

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

export function isApiError(error: unknown): error is ApiError {
  if (typeof error !== 'object' || error === null) return false
  const record = error as Record<string, unknown>
  return typeof record.code === 'string'
    && typeof record.message === 'string'
    && typeof record.status === 'number'
}

api.interceptors.request.use(async (config: InternalAxiosRequestConfig) => {
  if (['post', 'put', 'patch', 'delete'].includes(config.method?.toLowerCase() ?? '')) {
    await initializeCsrfCookie()
  }

  return config
})

api.interceptors.response.use(
  (response: AxiosResponse) => response,
  (error: unknown) => {
    if (
      error instanceof AxiosError
      && error.response?.status === 401
      && !error.config?.url?.includes('/auth/')
    ) {
      window.dispatchEvent(new Event('auth:session-expired'))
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

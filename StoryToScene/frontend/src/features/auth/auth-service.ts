import { api, getBackendOrigin } from '@/lib/api'
import type { AuthUser } from './types'

export type LoginRequest = {
  email: string
  password: string
  remember: boolean
}

export type RegisterRequest = {
  full_name: string
  email: string
  password: string
}

async function ensureCsrfCookie(): Promise<void> {
  await api.get(`${getBackendOrigin()}/sanctum/csrf-cookie`, { withCredentials: true })
}

export const authService = {
  async login(payload: LoginRequest): Promise<AuthUser> {
    await ensureCsrfCookie()
    const response = await api.post('/v1/auth/login', payload)
    return response.data.user
  },

  async register(payload: RegisterRequest): Promise<AuthUser> {
    await ensureCsrfCookie()
    const response = await api.post('/v1/auth/register', payload)
    return response.data.user
  },

  async googleLogin(credential: string): Promise<AuthUser> {
    await ensureCsrfCookie()
    const response = await api.post('/v1/auth/google', { credential })
    return response.data.user
  },

  async me(): Promise<AuthUser | null> {
    try {
      const response = await api.get('/v1/auth/me')
      return response.data.user
    } catch (error) {
      if (typeof error === 'object' && error !== null && 'response' in error) {
        const status = (error as { response?: { status?: number } }).response?.status
        if (status === 401) return null
      }
      throw error
    }
  },

  async logout(): Promise<void> {
    await ensureCsrfCookie()
    await api.post('/v1/auth/logout')
  },
}

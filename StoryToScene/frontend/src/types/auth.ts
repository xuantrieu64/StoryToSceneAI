import type { ProjectQuota } from './project'

export type CreditWallet = {
  id: number
  plan_credits: number
  held_plan_credits: number
  usable_credits: number
  held_credits: number
  available_credits: number
  total_balance: number
  video_credits_per_shot: number
  updated_at: string | null
}

export type AiChatQuota = {
  plan_code: string
  plan_name: string
  daily_ai_chats_limit: number
  used_ai_chats: number
  remaining_ai_chats: number
}

export type ActiveSubscription = {
  plan_code: string
  plan_name: string
  price_vnd: number
  start_date: string | null
  end_date: string | null
}

export type User = {
  id: number
  name: string
  email: string
  avatar_url: string | null
  role: string
  has_password?: boolean
  two_factor_enabled: boolean
  two_factor_recovery_codes_remaining: number
  wallet?: CreditWallet | null
  active_subscription?: ActiveSubscription | null
  ai_quota?: AiChatQuota | null
  project_quota?: ProjectQuota | null
  last_login_at: string | null
  created_at: string | null
}

//Đối tượng các kiểu dữ liệu gửi đi
export type RegisterPayload = {
  name: string
  email: string
  password: string
  password_confirmation: string
}

export type RegisterResponse = {
  message: string
  email: string
}

export type VerifyEmailPayload = {
  email: string
  otp: string
}

export type LoginPayload = {
  email: string
  password: string
  remember: boolean
}

export type SessionResponse = {
  user: User
  token: string
  token_type: 'Bearer'
  expires_at: string
}

export type TwoFactorChallenge = {
  requires_2fa: true
  challenge_token: string
  expires_at: string
}

export type LoginResponse = SessionResponse | TwoFactorChallenge

export type DisableTwoFactorResponse = {
  message: string
  user: User
}

export type TwoFactorVerification =
  | { otp: string }
  | { recovery_code: string }

export type MessageResponse = {
  message: string
}

export type RecoveryCodesResponse = MessageResponse & {
  recovery_codes: string[]
}

export type TwoFactorRequestPayload = {
  password?: string
}

export type CurrentUserResponse = {
  user: User
}

export type GoogleLoginPayload = {
  credential: string
  remember?: boolean
}

export type ApiFieldErrors = Record<string, string[]>

export type ApiError = {
  code: string
  message: string
  status: number
  fieldErrors?: ApiFieldErrors
}

export type VerifyEmailResponse = {
  message: string
}
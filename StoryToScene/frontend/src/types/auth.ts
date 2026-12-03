export type User = {
  id: number
  name: string
  email: string
  avatar_url: string | null
  role: string
  two_factor_enabled: boolean
  two_factor_recovery_codes_remaining: number
  wallet?: {
    usable_credits: number
    held_credits: number
  } | null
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
}

export type SessionResponse = {
  access_token: string
  expires_in: number
  user: User
}

export type TwoFactorChallenge = {
  requires_2fa: true
  two_factor_token: string
}

export type LoginResponse = SessionResponse | TwoFactorChallenge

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
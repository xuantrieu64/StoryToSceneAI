const TOKEN_KEY = 'auth_token'
const CHALLENGE_KEY = 'auth_challenge'
const CHALLENGE_REMEMBER_KEY = 'auth_challenge_remember'

export function saveToken(token: string, remember: boolean): void {
  localStorage.removeItem(TOKEN_KEY)
  sessionStorage.removeItem(TOKEN_KEY)
  ;(remember ? localStorage : sessionStorage).setItem(TOKEN_KEY, token)
}

export function getToken(): string | null {
  return sessionStorage.getItem(TOKEN_KEY) ?? localStorage.getItem(TOKEN_KEY)
}

export function clearToken(): void {
  localStorage.removeItem(TOKEN_KEY)
  sessionStorage.removeItem(TOKEN_KEY)
}

export function saveChallenge(token: string, remember: boolean): void {
  sessionStorage.setItem(CHALLENGE_KEY, token)
  sessionStorage.setItem(CHALLENGE_REMEMBER_KEY, remember ? '1' : '0')
}

export function getChallenge(): string | null {
  return sessionStorage.getItem(CHALLENGE_KEY)
}

export function getChallengeRemember(): boolean {
  return sessionStorage.getItem(CHALLENGE_REMEMBER_KEY) === '1'
}

export function clearChallenge(): void {
  sessionStorage.removeItem(CHALLENGE_KEY)
  sessionStorage.removeItem(CHALLENGE_REMEMBER_KEY)
}
/*
 * Quản trị – Gói cước (bảng `plans` / Model App\Models\Plan).
 *
 * ⚠ Backend CHƯA có API quản trị gói cước → các hàm dưới đây chạy trên MOCK DATA
 * trong bộ nhớ (mất khi tải lại trang), chỉ để demo giao diện.
 *
 * Khi backend có API (gợi ý: /admin/plans, middleware auth:sanctum + admin), chỉ cần
 * thay phần thân các hàm bằng lời gọi `rootApi` (xem admin-api.ts). Chữ ký hàm, kiểu
 * dữ liệu và dạng lỗi (ApiError 422 + fieldErrors) đã khớp kiểu Laravel nên giao diện
 * không phải sửa.
 */
import { getT } from '@/i18n'
import type { ApiError } from '@/types/auth'
import { mockPlans } from '../data/plans.mock'

export type AdminPlan = {
  id: number
  code: string
  name: string
  /** decimal(12,2) – Laravel trả về chuỗi "99000.00"; khi nối API thật nhớ ép về number. */
  price_vnd: number
  duration_days: number
  max_active_projects: number
  max_story_words: number
  max_ai_chats_per_cycle: number
  daily_std_images_limit: number
  daily_prem_images_limit: number
  monthly_voice_chars_limit: number
  is_active: boolean
  created_at: string
}

export type PlanInput = Omit<AdminPlan, 'id' | 'created_at'>

export const planKeys = {
  all: ['admin', 'plans'] as const,
}

/* ------------------------------ Mock in-memory ------------------------------ */

let store: AdminPlan[] = mockPlans.map((plan) => ({ ...plan }))
let nextId = Math.max(0, ...store.map((plan) => plan.id)) + 1

const LATENCY_MS = 450
const delay = () => new Promise((resolve) => setTimeout(resolve, LATENCY_MS))

function apiError(status: number, message: string, fieldErrors?: Record<string, string[]>): ApiError {
  return { code: status === 422 ? 'validation_error' : 'not_found', status, message, fieldErrors }
}

function findOrFail(id: number): AdminPlan {
  const plan = store.find((item) => item.id === id)
  if (!plan) throw apiError(404, getT().admin.plans.api.notFound)
  return plan
}

function assertUniqueCode(code: string, ignoreId?: number) {
  if (store.some((plan) => plan.code === code && plan.id !== ignoreId)) {
    throw apiError(422, getT().admin.plans.api.codeTaken, { code: [getT().admin.plans.api.codeTaken] })
  }
}

/* --------------------------------- API ---------------------------------- */

export async function fetchAdminPlans(): Promise<AdminPlan[]> {
  await delay()
  return store.map((plan) => ({ ...plan }))
}

export async function createPlan(input: PlanInput): Promise<AdminPlan> {
  await delay()
  assertUniqueCode(input.code)
  const plan: AdminPlan = { ...input, id: nextId++, created_at: new Date().toISOString() }
  store = [...store, plan]
  return { ...plan }
}

export async function updatePlan(id: number, input: PlanInput): Promise<AdminPlan> {
  await delay()
  const current = findOrFail(id)
  assertUniqueCode(input.code, id)
  const plan: AdminPlan = { ...current, ...input }
  store = store.map((item) => (item.id === id ? plan : item))
  return { ...plan }
}

export async function setPlanActive(id: number, isActive: boolean): Promise<AdminPlan> {
  await delay()
  const plan: AdminPlan = { ...findOrFail(id), is_active: isActive }
  store = store.map((item) => (item.id === id ? plan : item))
  return { ...plan }
}

export async function deletePlan(id: number): Promise<void> {
  await delay()
  findOrFail(id)
  // Thực tế: gói đang có user_subscriptions / user_quotas tham chiếu (FK) sẽ không xóa được → backend nên trả 409/422.
  store = store.filter((item) => item.id !== id)
}

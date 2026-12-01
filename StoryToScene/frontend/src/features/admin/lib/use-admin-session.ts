import { useQuery } from '@tanstack/react-query'
import { AxiosError } from 'axios'
import { getAuthToken } from '@/lib/api'
import { adminKeys, fetchMe } from '../api/admin-api'

/** Phiên đăng nhập quản trị hiện tại (null nếu chưa đăng nhập / token hết hạn). */
export function useAdminSession() {
  const hasToken = Boolean(getAuthToken())
  return useQuery({
    queryKey: adminKeys.me,
    queryFn: fetchMe,
    enabled: hasToken,
    retry: (count, err) => !(err instanceof AxiosError && [401, 403].includes(err.response?.status ?? 0)) && count < 2,
    staleTime: 5 * 60_000,
  })
}

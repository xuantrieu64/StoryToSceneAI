/**
 * Bộ component của khu quản trị – đồng bộ spacing (4px grid), bo góc (lg 8px / xl 12px),
 * màu (token `admin-*` – primary xanh lá thương hiệu jade, slate chữ/viền, green/amber/red trạng thái) và typography (Be Vietnam Pro).
 * Bảng dữ liệu: dùng `@/components/ui/table`. Hộp thoại (Modal): `AdminDialog`.
 */
export { adminButton } from './button-variants'
export { Button } from './Button'
export { Card, CardBody, CardHeader } from './Card'
export { Badge } from './Badge'
export { Dropdown, DropdownItem, DropdownLabel, DropdownLinkItem, DropdownSeparator } from './Dropdown'
export { EmptyState, ErrorState, LoadingState, Skeleton } from './States'
export { Pagination } from './Pagination'
export { SearchInput } from './SearchInput'
export { Tooltip } from './Tooltip'
export { AdminDialog as Modal, AdminDialogBody as ModalBody, AdminDialogFooter as ModalFooter } from '../plans/AdminDialog'

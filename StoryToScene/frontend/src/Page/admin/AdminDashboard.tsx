import type { ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Coins, CreditCard, ExternalLink, FileText, FolderTree, PenSquare, Tags, Users, type LucideIcon } from 'lucide-react'
import { Link } from 'react-router-dom'
import { adminKeys, fetchAdminCategories, fetchAdminPosts } from '@/features/admin/api/admin-api'
import { fetchAdminUserStats, userKeys } from '@/features/admin/api/users-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { PostStatusBadge } from '@/features/admin/components/PostStatusBadge'
import { Badge, Card, CardBody, CardHeader, EmptyState, ErrorState, Skeleton, adminButton } from '@/features/admin/components/ui'
import { absoluteDateTime, relativeTime } from '@/features/admin/lib/admin-format'
import { useAdminSession } from '@/features/admin/lib/use-admin-session'
import { usePlans } from '@/hooks/usePlans'
import { apiErrorMessage } from '@/lib/api'
import { formatNumber, useT } from '@/i18n'
import { cn } from '@/lib/utils'

const MAX_BARS = 8
const RECENT_COUNT = 6

/**
 * Quản trị – Dashboard (/admin).
 * Chỉ dùng dữ liệu thật từ API hiện có; chỉ số chưa có API hiển thị "Chưa triển khai" (không có số liệu giả).
 */
function AdminDashboard() {
  const a = useT().admin
  const d = a.dashboard
  const session = useAdminSession()

  const allPosts = useQuery({ queryKey: adminKeys.posts({ page: 1 }), queryFn: () => fetchAdminPosts({ page: 1 }) })
  const published = useQuery({
    queryKey: adminKeys.posts({ status: 'published', page: 1 }),
    queryFn: () => fetchAdminPosts({ status: 'published', page: 1 }),
  })
  const categories = useQuery({ queryKey: adminKeys.categories, queryFn: fetchAdminCategories })
  const plans = usePlans()
  const userStats = useQuery({ queryKey: userKeys.stats, queryFn: fetchAdminUserStats })

  const total = allPosts.data?.meta.total
  const publishedTotal = published.data?.meta.total
  const postsDetail = total !== undefined && publishedTotal !== undefined ? d.kpi.postsDetail(formatNumber(publishedTotal), formatNumber(total - publishedTotal)) : undefined
  const usersDetail = userStats.data
    ? d.kpi.usersDetail(formatNumber(userStats.data.active.count), formatNumber(userStats.data.online_count))
    : undefined

  return (
    <AdminPage
      title={d.title}
      description={session.data?.name ? `${d.greeting(session.data.name)} · ${d.description}` : d.description}
      actions={
        <Link to="/admin/blog/new" className={adminButton({ size: 'lg' })}>
          <PenSquare aria-hidden="true" /> {d.quick.newPost}
        </Link>
      }
    >
      {/* Chỉ số chính */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatTile
          icon={Users}
          label={d.kpi.users}
          to="/admin/users"
          loading={userStats.isPending}
          error={userStats.isError ? () => userStats.refetch() : undefined}
          value={userStats.data?.total.count}
          detail={usersDetail}
        />
        <StatTile
          icon={FileText}
          label={d.kpi.posts}
          to="/admin/blog"
          loading={allPosts.isPending}
          error={allPosts.isError ? () => allPosts.refetch() : undefined}
          value={total}
          detail={postsDetail}
        />
        <StatTile
          icon={CreditCard}
          label={d.kpi.plans}
          to="/admin/plans"
          loading={plans.isPending}
          error={plans.isError ? () => plans.refetch() : undefined}
          value={plans.data?.length}
          detail={d.kpi.plansDetail}
        />
        <StatTile icon={Coins} label={d.kpi.credits} unavailable />
      </div>

      <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        {/* Biểu đồ */}
        <Card className="flex flex-col xl:col-span-2">
          <CardHeader title={d.chart.title} description={d.chart.description} />
          <CardBody className="flex flex-1 flex-col">
            {categories.isPending || allPosts.isPending ? (
              <div className="space-y-4 py-1">
                {Array.from({ length: 5 }, (_, i) => (
                  <Skeleton key={i} className="h-5" />
                ))}
              </div>
            ) : categories.isError ? (
              <ErrorState description={apiErrorMessage(categories.error, d.loadFailed)} onRetry={() => categories.refetch()} />
            ) : (
              <CategoryChart categories={categories.data} totalPosts={total} />
            )}
            <p className="mt-auto border-t border-slate-100 pt-3 text-xs leading-5 text-admin-muted">{d.chart.timeSeriesNote}</p>
          </CardBody>
        </Card>

        {/* Thao tác nhanh */}
        <Card>
          <CardHeader title={d.quick.title} />
          <CardBody className="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-1">
            <QuickAction to="/admin/blog/new" icon={PenSquare} label={d.quick.newPost} />
            <QuickAction to="/admin/users" icon={Users} label={d.quick.users} />
            <QuickAction to="/admin/blog/categories" icon={FolderTree} label={d.quick.categories} />
            <QuickAction to="/admin/blog/tags" icon={Tags} label={d.quick.tags} />
            <QuickAction to="/admin/plans" icon={CreditCard} label={d.quick.plans} />
            <QuickAction href="/blog" icon={ExternalLink} label={d.quick.viewBlog} />
          </CardBody>
        </Card>
      </div>

      {/* Hoạt động gần đây */}
      <Card className="mt-6">
        <CardHeader
          title={d.recent.title}
          description={d.recent.description}
          actions={
            <Link to="/admin/blog" className={adminButton({ variant: 'ghost', size: 'sm' })}>
              {d.recent.viewAll} <ArrowRight aria-hidden="true" />
            </Link>
          }
        />
        {allPosts.isPending ? (
          <div className="space-y-3 px-5 py-4">
            {Array.from({ length: 4 }, (_, i) => (
              <Skeleton key={i} className="h-10" />
            ))}
          </div>
        ) : allPosts.isError ? (
          <ErrorState description={apiErrorMessage(allPosts.error, d.loadFailed)} onRetry={() => allPosts.refetch()} />
        ) : allPosts.data.data.length === 0 ? (
          <EmptyState title={d.recent.empty} />
        ) : (
          <ul className="divide-y divide-slate-100">
            {allPosts.data.data.slice(0, RECENT_COUNT).map((post) => (
              <li key={post.id} className="flex items-center gap-3 px-5 py-3">
                <span aria-hidden="true" className="grid size-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-admin-muted">
                  <FileText className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                  <Link to={`/admin/blog/${post.id}/edit`} className="block truncate text-sm font-medium text-admin-fg hover:text-admin-primary-strong">
                    {post.title}
                  </Link>
                  <p className="mt-0.5 truncate text-xs text-admin-muted">
                    <time dateTime={post.updated_at} title={absoluteDateTime(post.updated_at)}>
                      {relativeTime(post.updated_at)}
                    </time>
                    {post.author && <> · {d.recent.updatedBy(post.author.name)}</>}
                    {post.category && <> · {post.category.name}</>}
                  </p>
                </div>
                <PostStatusBadge post={post} />
              </li>
            ))}
          </ul>
        )}
      </Card>
    </AdminPage>
  )
}

type StatTileProps = {
  icon: LucideIcon
  label: string
  value?: number
  detail?: ReactNode
  to?: string
  loading?: boolean
  error?: () => void
  /** Backend chưa có API cho chỉ số này. */
  unavailable?: boolean
}

function StatTile({ icon: Icon, label, value, detail, to, loading, error, unavailable }: StatTileProps) {
  const d = useT().admin.dashboard
  const body = (
    <>
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm font-medium text-admin-muted">{label}</p>
        <span aria-hidden="true" className={cn('grid size-9 shrink-0 place-items-center rounded-lg', unavailable ? 'bg-slate-100 text-slate-400' : 'bg-admin-primary-light text-admin-primary-strong')}>
          <Icon className="size-[18px]" />
        </span>
      </div>
      {unavailable ? (
        <>
          <p className="mt-2 text-2xl leading-8 font-semibold text-slate-300">—</p>
          <div className="mt-1 flex flex-wrap items-center gap-1.5">
            <Badge>{d.notImplemented}</Badge>
            <span className="text-xs text-admin-muted">{d.noStatsApi}</span>
          </div>
        </>
      ) : loading ? (
        <>
          <Skeleton className="mt-2 h-8 w-20" />
          <Skeleton className="mt-2 h-4 w-36" />
        </>
      ) : error ? (
        <div className="mt-2">
          <p className="text-sm text-admin-danger">{d.loadFailed}</p>
          <button type="button" onClick={error} className="mt-1 text-xs font-semibold text-admin-primary-strong hover:underline">
            {d.retry}
          </button>
        </div>
      ) : (
        <>
          <p className="mt-2 text-[28px] leading-8 font-semibold tracking-[-0.02em] text-admin-fg tabular-nums">{formatNumber(value ?? 0)}</p>
          {detail && <p className="mt-1 truncate text-xs text-admin-muted">{detail}</p>}
        </>
      )}
    </>
  )

  const tileClass = 'block rounded-xl border border-admin-border bg-admin-card p-5 shadow-[0_1px_2px_rgb(15_23_42/0.04)]'
  return to && !unavailable && !error ? (
    <Link to={to} className={cn(tileClass, 'transition-colors hover:border-slate-300 focus-visible:ring-2 focus-visible:ring-admin-primary/30 focus-visible:outline-none')}>
      {body}
    </Link>
  ) : (
    <div className={tileClass}>{body}</div>
  )
}

/** Biểu đồ thanh ngang một chuỗi: số bài viết theo danh mục (dữ liệu từ /admin/blog/categories). */
function CategoryChart({ categories, totalPosts }: { categories: { id: number; name: string; posts_count: number }[]; totalPosts?: number }) {
  const a = useT().admin
  const d = a.dashboard.chart
  const assigned = categories.reduce((sum, category) => sum + category.posts_count, 0)
  const uncategorized = totalPosts !== undefined ? Math.max(0, totalPosts - assigned) : 0

  const rows = [...categories]
    .sort((x, y) => y.posts_count - x.posts_count || x.name.localeCompare(y.name))
    .map((category) => ({ key: String(category.id), name: category.name, count: category.posts_count, muted: false }))
  if (uncategorized > 0) rows.push({ key: 'uncategorized', name: a.posts.uncategorized, count: uncategorized, muted: true })

  if (rows.length === 0) return <EmptyState icon={FolderTree} title={d.empty} className="py-6" />

  const visible = rows.slice(0, MAX_BARS)
  const max = Math.max(1, ...visible.map((row) => row.count))

  return (
    <div className="mb-4">
      <table className="w-full table-fixed border-separate border-spacing-y-2 text-sm">
        <caption className="sr-only">{d.title}</caption>
        <thead className="sr-only">
          <tr>
            <th scope="col">{d.tableName}</th>
            <th scope="col">{d.tableCount}</th>
          </tr>
        </thead>
        <tbody>
          {visible.map((row) => (
            <tr key={row.key} className="group" title={`${row.name}: ${d.count(formatNumber(row.count))}`}>
              <th scope="row" className="w-32 truncate pr-3 text-left font-normal text-slate-600 sm:w-44">
                {row.name}
              </th>
              <td>
                <div className="flex items-center gap-3">
                  <div className="h-2.5 flex-1 overflow-hidden rounded-r bg-slate-100">
                    <div
                      className={cn('h-full rounded-r transition-[width,opacity] duration-500 group-hover:opacity-80', row.muted ? 'bg-slate-400' : 'bg-admin-primary')}
                      style={{ width: `${(row.count / max) * 100}%` }}
                    />
                  </div>
                  <span className="w-14 shrink-0 text-right text-[13px] font-medium text-admin-fg tabular-nums">{formatNumber(row.count)}</span>
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {rows.length > MAX_BARS && (
        <Link to="/admin/blog/categories" className="mt-1 inline-flex text-xs font-semibold text-admin-primary-strong hover:underline">
          +{rows.length - MAX_BARS} · {a.menu.items.categories.label}
        </Link>
      )}
    </div>
  )
}

function QuickAction({ icon: Icon, label, to, href }: { icon: LucideIcon; label: string; to?: string; href?: string }) {
  const className =
    'group flex items-center gap-3 rounded-lg border border-admin-border px-3 py-2.5 text-sm font-medium text-slate-700 transition-colors hover:border-admin-primary-border hover:bg-admin-primary-light/50 hover:text-admin-fg focus-visible:ring-2 focus-visible:ring-admin-primary/30 focus-visible:outline-none'
  const content = (
    <>
      <span aria-hidden="true" className="grid size-8 shrink-0 place-items-center rounded-md bg-slate-100 text-admin-muted transition-colors group-hover:bg-admin-primary group-hover:text-admin-primary-foreground">
        <Icon className="size-4" />
      </span>
      <span className="min-w-0 flex-1 truncate">{label}</span>
      <ArrowRight aria-hidden="true" className="size-4 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-admin-primary-strong" />
    </>
  )
  return href ? (
    <a href={href} target="_blank" rel="noopener" className={className}>
      {content}
    </a>
  ) : (
    <Link to={to ?? '/admin'} className={className}>
      {content}
    </Link>
  )
}

export default AdminDashboard

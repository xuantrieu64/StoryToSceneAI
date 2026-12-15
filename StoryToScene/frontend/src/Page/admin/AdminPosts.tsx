import { useState, type FormEvent } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, Pencil, Plus, Search, Trash2 } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { adminKeys, deletePost, fetchAdminPosts, type AdminPost } from '@/features/admin/api/admin-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { PostStatusBadge } from '@/features/admin/components/PostStatusBadge'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'
import { intlLocale, useT } from '@/i18n'

const dateTime = (iso: string | null) =>
  iso ? new Intl.DateTimeFormat(intlLocale(), { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date(iso)) : '—'

const statusTabs = [
  { value: '', label: 'filterAll' as const },
  { value: 'published', label: 'filterPublished' as const },
  { value: 'draft', label: 'filterDraft' as const },
]

/** Quản trị – danh sách bài viết (/admin/blog). */
function AdminPosts() {
  const t = useT()
  const p = t.admin.posts
  const queryClient = useQueryClient()
  const [searchParams, setSearchParams] = useSearchParams()
  const q = searchParams.get('q') ?? ''
  const status = searchParams.get('status') ?? ''
  const page = Math.max(1, Number(searchParams.get('page')) || 1)
  const [search, setSearch] = useState(q)
  const [toDelete, setToDelete] = useState<AdminPost | null>(null)

  const params = { q: q || undefined, status: status || undefined, page }
  const posts = useQuery({ queryKey: adminKeys.posts(params), queryFn: () => fetchAdminPosts(params), placeholderData: keepPreviousData })

  const remove = useMutation({
    mutationFn: (post: AdminPost) => deletePost(post.id),
    onSuccess: (_, post) => {
      toast.success(p.deleted(post.title))
      queryClient.invalidateQueries({ queryKey: ['admin', 'posts'] })
      queryClient.invalidateQueries({ queryKey: ['blog'] })
    },
    onError: (err) => toast.error(apiErrorMessage(err, p.deleteFailed)),
  })

  const update = (next: Record<string, string | undefined>) => {
    const merged = new URLSearchParams(searchParams)
    for (const [key, value] of Object.entries(next)) {
      if (value) merged.set(key, value)
      else merged.delete(key)
    }
    setSearchParams(merged)
  }

  const submitSearch = (event: FormEvent) => {
    event.preventDefault()
    update({ q: search.trim() || undefined, page: undefined })
  }

  const meta = posts.data?.meta

  return (
    <AdminPage
      title={p.title}
      actions={
        <Link to="/admin/blog/new" className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground shadow-sm hover:bg-admin-primary-hover">
          <Plus aria-hidden="true" className="size-4" /> {p.newPost}
        </Link>
      }
    >
      <div className="flex flex-col gap-3 rounded-2xl bg-admin-card p-3 ring-1 ring-admin-border sm:flex-row sm:items-center sm:justify-between">
        <div role="tablist" aria-label={p.filterLabel} className="flex gap-1 overflow-x-auto">
          {statusTabs.map((tab) => (
            <button
              key={tab.value}
              type="button"
              role="tab"
              aria-selected={status === tab.value}
              onClick={() => update({ status: tab.value || undefined, page: undefined })}
              className={cn(
                'h-9 shrink-0 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors',
                status === tab.value ? 'bg-admin-primary-light text-admin-primary-strong' : 'text-slate-600 hover:bg-slate-100',
              )}
            >
              {p[tab.label]}
            </button>
          ))}
        </div>
        <form onSubmit={submitSearch} role="search" className="flex gap-2">
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={p.searchPlaceholder}
            aria-label={p.searchLabel}
            className="h-9 min-w-0 flex-1 rounded-lg border border-admin-border px-3 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 sm:w-64"
          />
          <button type="submit" aria-label={p.search} className="grid size-9 shrink-0 place-items-center rounded-lg bg-slate-900 text-white hover:bg-slate-700">
            <Search aria-hidden="true" className="size-4" />
          </button>
        </form>
      </div>

      <div className={cn('mt-4 overflow-hidden rounded-2xl bg-admin-card ring-1 ring-admin-border', posts.isPlaceholderData && 'opacity-60')}>
        {posts.isPending ? (
          <p className="p-8 text-center text-sm text-admin-muted">{p.loading}</p>
        ) : posts.isError ? (
          <p className="p-8 text-center text-sm text-admin-danger">{apiErrorMessage(posts.error)}</p>
        ) : posts.data.data.length === 0 ? (
          <div className="p-10 text-center">
            <p className="text-sm text-admin-muted">{q || status ? p.noMatch : p.none}</p>
            <Link to="/admin/blog/new" className="mt-3 inline-block text-sm font-semibold text-admin-primary-strong hover:underline">
              {p.writeFirst}
            </Link>
          </div>
        ) : (
          <>
            {/* Desktop: bảng */}
            <table className="hidden w-full text-left text-sm md:table">
              <thead className="border-b border-admin-border bg-admin-bg text-xs font-semibold tracking-[0.04em] text-admin-muted uppercase">
                <tr>
                  <th scope="col" className="px-4 py-3">{p.colPost}</th>
                  <th scope="col" className="px-4 py-3">{p.colCategory}</th>
                  <th scope="col" className="px-4 py-3">{p.colStatus}</th>
                  <th scope="col" className="px-4 py-3 whitespace-nowrap">{p.colPublished}</th>
                  <th scope="col" className="px-4 py-3 whitespace-nowrap">{p.colUpdated}</th>
                  <th scope="col" className="px-4 py-3 text-right">
                    <span className="sr-only">{p.colActions}</span>
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {posts.data.data.map((post) => (
                  <tr key={post.id} className="align-top hover:bg-admin-bg/60">
                    <td className="max-w-md px-4 py-3">
                      <Link to={`/admin/blog/${post.id}/edit`} className="font-semibold text-admin-fg hover:text-admin-primary-strong">
                        {post.title}
                      </Link>
                      <p className="mt-0.5 truncate text-xs text-slate-400">/blog/{post.slug}</p>
                    </td>
                    <td className="px-4 py-3 text-slate-600">{post.category?.name ?? <span className="text-slate-400">{p.uncategorized}</span>}</td>
                    <td className="px-4 py-3">
                      <PostStatusBadge post={post} />
                    </td>
                    <td className="px-4 py-3 whitespace-nowrap text-slate-600">{dateTime(post.published_at)}</td>
                    <td className="px-4 py-3 whitespace-nowrap text-admin-muted">{dateTime(post.updated_at)}</td>
                    <td className="px-4 py-3">
                      <RowActions post={post} onDelete={() => setToDelete(post)} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>

            {/* Điện thoại: thẻ */}
            <ul className="divide-y divide-slate-100 md:hidden">
              {posts.data.data.map((post) => (
                <li key={post.id} className="p-4">
                  <div className="flex items-start justify-between gap-3">
                    <Link to={`/admin/blog/${post.id}/edit`} className="min-w-0 font-semibold leading-6 text-admin-fg">
                      {post.title}
                    </Link>
                    <PostStatusBadge post={post} />
                  </div>
                  <p className="mt-1 text-xs text-admin-muted">
                    {post.category?.name ?? p.uncategorized} · {dateTime(post.published_at ?? post.updated_at)}
                  </p>
                  <RowActions post={post} onDelete={() => setToDelete(post)} className="mt-3 justify-start" />
                </li>
              ))}
            </ul>
          </>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <nav aria-label={t.blog.pagination} className="mt-4 flex items-center justify-between text-sm text-slate-600">
          <span>
            {p.pageInfo(meta.current_page, meta.last_page, meta.total)}
          </span>
          <div className="flex gap-2">
            <button type="button" disabled={page <= 1} onClick={() => update({ page: String(page - 1) })} className="h-9 rounded-lg px-3 ring-1 ring-admin-border hover:bg-admin-card disabled:opacity-40">
              {p.prev}
            </button>
            <button type="button" disabled={page >= meta.last_page} onClick={() => update({ page: String(page + 1) })} className="h-9 rounded-lg px-3 ring-1 ring-admin-border hover:bg-admin-card disabled:opacity-40">
              {p.next}
            </button>
          </div>
        </nav>
      )}

      <ConfirmDeleteDialog
        open={toDelete !== null}
        title={p.confirmTitle}
        description={toDelete ? p.confirmBody(toDelete.title) : ''}
        confirmLabel={p.confirmLabel}
        onCancel={() => setToDelete(null)}
        onConfirm={() => {
          if (toDelete) remove.mutate(toDelete)
          setToDelete(null)
        }}
      />
    </AdminPage>
  )
}

function RowActions({ post, onDelete, className }: { post: AdminPost; onDelete: () => void; className?: string }) {
  const p = useT().admin.posts
  const icon = 'inline-flex size-8 items-center justify-center rounded-lg text-admin-muted transition-colors hover:bg-slate-100 hover:text-admin-fg'
  return (
    <div className={cn('flex items-center justify-end gap-1', className)}>
      <Link to={`/admin/blog/${post.id}/edit`} aria-label={p.editLabel(post.title)} title={p.edit} className={icon}>
        <Pencil aria-hidden="true" className="size-4" />
      </Link>
      {post.is_live && (
        <a href={`/blog/${post.slug}`} target="_blank" rel="noopener" aria-label={p.viewOnBlogLabel(post.title)} title={p.viewOnBlog} className={icon}>
          <ExternalLink aria-hidden="true" className="size-4" />
        </a>
      )}
      <button type="button" onClick={onDelete} aria-label={p.deleteLabel(post.title)} title={p.delete} className={cn(icon, 'hover:bg-red-50 hover:text-admin-danger')}>
        <Trash2 aria-hidden="true" className="size-4" />
      </button>
    </div>
  )
}

export default AdminPosts

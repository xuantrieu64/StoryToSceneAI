import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, LoaderCircle, Pencil, Plus, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import {
  adminKeys,
  deleteCategory,
  deleteTag,
  fetchAdminCategories,
  fetchAdminTags,
  saveCategory,
  saveTag,
  type AdminCategory,
  type AdminTag,
} from '@/features/admin/api/admin-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { useT } from '@/i18n'

type Item = { id: number; name: string; slug: string; description?: string | null; posts_count: number }

const input = 'h-10 w-full min-w-0 rounded-lg border border-admin-border bg-admin-card px-3 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15'

/**
 * Quản trị – Danh mục & Thẻ.
 * - `kind="categories"`: /admin/blog/categories · `kind="tags"`: /admin/blog/tags
 * - không truyền `kind`: cả hai bảng (/admin/blog/taxonomies, giữ cho liên kết cũ).
 */
function AdminTaxonomies({ kind }: { kind?: 'categories' | 'tags' }) {
  const a = useT().admin
  const x = a.taxonomies
  const showCategories = kind !== 'tags'
  const showTags = kind !== 'categories'
  const title = kind ? a.menu.items[kind].label : x.title
  const queryClient = useQueryClient()
  const categories = useQuery({ queryKey: adminKeys.categories, queryFn: fetchAdminCategories, enabled: showCategories })
  const tags = useQuery({ queryKey: adminKeys.tags, queryFn: fetchAdminTags, enabled: showTags })

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: adminKeys.categories })
    queryClient.invalidateQueries({ queryKey: adminKeys.tags })
    queryClient.invalidateQueries({ queryKey: ['admin', 'posts'] })
    queryClient.invalidateQueries({ queryKey: ['blog'] })
  }

  return (
    <AdminPage title={title}>
      <div className={kind ? 'max-w-3xl' : 'grid grid-cols-1 gap-6 lg:grid-cols-2'}>
        {showCategories && (
        <TaxonomyPanel<AdminCategory>
          title={x.categories}
          description={x.categoriesHint}
          items={categories.data}
          loading={categories.isPending}
          withDescription
          onSave={async (data, id) => {
            await saveCategory(data, id)
            refresh()
          }}
          onDelete={async (id) => {
            await deleteCategory(id)
            refresh()
          }}
        />
        )}
        {showTags && (
        <TaxonomyPanel<AdminTag>
          title={x.tags}
          description={x.tagsHint}
          items={tags.data}
          loading={tags.isPending}
          onSave={async (data, id) => {
            await saveTag(data, id)
            refresh()
          }}
          onDelete={async (id) => {
            await deleteTag(id)
            refresh()
          }}
        />
        )}
      </div>
    </AdminPage>
  )
}

type PanelProps<T extends Item> = {
  title: string
  description: string
  items: T[] | undefined
  loading: boolean
  withDescription?: boolean
  onSave: (data: { name: string; slug?: string; description?: string }, id?: number) => Promise<void>
  onDelete: (id: number) => Promise<void>
}

function TaxonomyPanel<T extends Item>({ title, description, items, loading, withDescription, onSave, onDelete }: PanelProps<T>) {
  const t = useT()
  const x = t.admin.taxonomies
  const [name, setName] = useState('')
  const [desc, setDesc] = useState('')
  const [editing, setEditing] = useState<T | null>(null)
  const [toDelete, setToDelete] = useState<T | null>(null)

  const create = useMutation({
    mutationFn: () => onSave({ name: name.trim(), ...(withDescription ? { description: desc.trim() } : {}) }),
    onSuccess: () => {
      toast.success(x.added(title, name.trim()))
      setName('')
      setDesc('')
    },
    onError: (err) => toast.error(apiErrorMessage(err)),
  })

  const remove = useMutation({
    mutationFn: (item: T) => onDelete(item.id),
    onSuccess: (_, item) => toast.success(x.deleted(item.name)),
    onError: (err) => toast.error(apiErrorMessage(err)),
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (name.trim()) create.mutate()
  }

  return (
    <section className="rounded-2xl bg-admin-card p-4 ring-1 ring-admin-border sm:p-5">
      <h2 className="text-base font-bold text-admin-fg">{title}</h2>
      <p className="mt-1 text-[13px] leading-5 text-admin-muted">{description}</p>

      <form onSubmit={submit} className="mt-4 flex flex-col gap-2 sm:flex-row">
        <input value={name} onChange={(e) => setName(e.target.value)} placeholder={x.newName(title)} aria-label={x.newName(title)} maxLength={withDescription ? 120 : 60} className={input} />
        {withDescription && <input value={desc} onChange={(e) => setDesc(e.target.value)} placeholder={x.descriptionOptional} aria-label={x.description} maxLength={500} className={input} />}
        <button type="submit" disabled={!name.trim() || create.isPending} className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground hover:bg-admin-primary-hover disabled:opacity-50">
          {create.isPending ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : <Plus aria-hidden="true" className="size-4" />} {x.add}
        </button>
      </form>

      <ul className="mt-4 divide-y divide-slate-100 rounded-xl ring-1 ring-slate-100">
        {loading ? (
          <li className="p-4 text-sm text-admin-muted">{x.loading}</li>
        ) : !items?.length ? (
          <li className="p-4 text-sm text-admin-muted">{x.empty(title)}</li>
        ) : (
          items.map((item) =>
            editing?.id === item.id ? (
              <EditRow key={item.id} item={item} withDescription={withDescription} onCancel={() => setEditing(null)} onSave={async (data) => {
                await onSave(data, item.id)
                setEditing(null)
                toast.success(x.updated)
              }} />
            ) : (
              <li key={item.id} className="flex items-center gap-3 px-3 py-2.5">
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium text-admin-fg">{item.name}</p>
                  <p className="truncate text-xs text-slate-400">
                    {item.slug} · {x.postCount(item.posts_count)}
                  </p>
                </div>
                <button type="button" onClick={() => setEditing(item)} aria-label={x.editLabel(item.name)} className="grid size-8 place-items-center rounded-lg text-admin-muted hover:bg-slate-100">
                  <Pencil aria-hidden="true" className="size-4" />
                </button>
                <button type="button" onClick={() => setToDelete(item)} aria-label={x.deleteLabel(item.name)} className="grid size-8 place-items-center rounded-lg text-admin-muted hover:bg-red-50 hover:text-admin-danger">
                  <Trash2 aria-hidden="true" className="size-4" />
                </button>
              </li>
            ),
          )
        )}
      </ul>

      <ConfirmDeleteDialog
        open={toDelete !== null}
        title={x.confirmTitle(title)}
        description={toDelete ? x.confirmBody(toDelete.name, toDelete.posts_count) : ''}
        confirmLabel={t.common.delete}
        onCancel={() => setToDelete(null)}
        onConfirm={() => {
          if (toDelete) remove.mutate(toDelete)
          setToDelete(null)
        }}
      />
    </section>
  )
}

function EditRow({ item, withDescription, onCancel, onSave }: { item: Item; withDescription?: boolean; onCancel: () => void; onSave: (data: { name: string; slug: string; description?: string }) => Promise<void> }) {
  const t = useT()
  const x = t.admin.taxonomies
  const [name, setName] = useState(item.name)
  const [slug, setSlug] = useState(item.slug)
  const [desc, setDesc] = useState(item.description ?? '')
  const [saving, setSaving] = useState(false)

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setSaving(true)
    try {
      await onSave({ name: name.trim(), slug: slug.trim(), ...(withDescription ? { description: desc.trim() } : {}) })
    } catch (err) {
      toast.error(apiErrorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <li className="bg-admin-bg px-3 py-3">
      <form onSubmit={submit} className="flex flex-col gap-2">
        <input value={name} onChange={(e) => setName(e.target.value)} aria-label={x.name} className={input} />
        <input value={slug} onChange={(e) => setSlug(e.target.value)} aria-label="Slug" className={`${input} text-admin-muted`} />
        {withDescription && <input value={desc} onChange={(e) => setDesc(e.target.value)} aria-label={x.description} placeholder={x.description} className={input} />}
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onCancel} className="inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm text-slate-600 ring-1 ring-admin-border hover:bg-admin-card">
            <X aria-hidden="true" className="size-4" /> {t.common.cancel}
          </button>
          <button type="submit" disabled={saving || !name.trim()} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-admin-primary px-3 text-sm font-semibold text-admin-primary-foreground hover:bg-admin-primary-hover disabled:opacity-50">
            {saving ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : <Check aria-hidden="true" className="size-4" />} {t.common.save}
          </button>
        </div>
      </form>
    </li>
  )
}

export default AdminTaxonomies

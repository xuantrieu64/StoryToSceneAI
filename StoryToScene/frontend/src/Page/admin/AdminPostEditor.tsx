import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Eye, LoaderCircle, RefreshCw, X } from 'lucide-react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import {
  adminKeys,
  fetchAdminCategories,
  fetchAdminPost,
  fetchAdminTags,
  previewContent,
  savePost,
  type AdminPost,
  type PostInput,
  type PostStatus,
  type PreviewResult,
} from '@/features/admin/api/admin-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { PostStatusBadge } from '@/features/admin/components/PostStatusBadge'
import { ImageField } from '@/features/admin/components/editor/ImageField'
import { MarkdownEditor } from '@/features/admin/components/editor/MarkdownEditor'
import { SeoChecklist, SeoPreview } from '@/features/admin/components/editor/SeoPreview'
import { TagInput } from '@/features/admin/components/editor/TagInput'
import { analyzeSeo, META_DESCRIPTION_RANGE, SEO_TITLE_RANGE, slugify } from '@/features/admin/lib/seo-analysis'
import type { BlogPostDetail } from '@/features/blog/api/blog-api'
import { ArticleContent } from '@/features/blog/components/ArticleContent'
import { Article } from '@/features/blog/components/ArticleView'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { cn } from '@/lib/utils'
import { formatDateTime, useLocale, useT } from '@/i18n'

type FormState = PostInput

const emptyForm: FormState = {
  title: '',
  slug: '',
  excerpt: '',
  content: '',
  thumbnail_url: '',
  thumbnail_alt: '',
  category_id: null,
  tags: [],
  status: 'draft',
  published_at: null,
  seo_title: '',
  seo_description: '',
  seo_keywords: '',
  focus_keyword: '',
  og_image_url: '',
  canonical_url: '',
}

function toForm(post: AdminPost): FormState {
  return {
    title: post.title,
    slug: post.slug,
    excerpt: post.excerpt,
    content: post.content ?? '',
    thumbnail_url: post.thumbnail_url ?? '',
    thumbnail_alt: post.thumbnail_alt ?? '',
    category_id: post.category_id,
    tags: post.tags.map((t) => t.name),
    status: post.status,
    published_at: post.published_at,
    seo_title: post.seo_title ?? '',
    seo_description: post.seo_description ?? '',
    seo_keywords: post.seo_keywords ?? '',
    focus_keyword: post.focus_keyword ?? '',
    og_image_url: post.og_image_url ?? '',
    canonical_url: post.canonical_url ?? '',
  }
}

/** ISO → giá trị ô datetime-local (giờ máy người dùng) và ngược lại. */
const toLocalInput = (iso: string | null) => {
  if (!iso) return ''
  const d = new Date(iso)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}
const fromLocalInput = (value: string) => (value ? new Date(value).toISOString() : null)

const inputClass = (error?: string) =>
  cn(
    'w-full rounded-xl border bg-admin-card px-3.5 text-[15px] text-admin-fg outline-none transition-colors placeholder:text-slate-400 focus:ring-2',
    error ? 'border-red-300 focus:border-red-400 focus:ring-red-500/15' : 'border-admin-border focus:border-admin-primary focus:ring-admin-primary/15',
  )

/** Quản trị – tạo / sửa bài viết (/admin/blog/new, /admin/blog/:postId/edit). */
function AdminPostEditor() {
  const e = useT().admin.editor
  const { postId } = useParams()
  const id = postId ? Number(postId) : undefined
  const isNew = id === undefined

  const existing = useQuery({ queryKey: adminKeys.post(id ?? 0), queryFn: () => fetchAdminPost(id!), enabled: !isNew })

  if (!isNew && existing.isPending) {
    return (
      <AdminPage title={e.editTitle}>
        <p className="rounded-2xl bg-admin-card p-8 text-center text-sm text-admin-muted ring-1 ring-admin-border">{e.loading}</p>
      </AdminPage>
    )
  }
  if (!isNew && existing.isError) {
    return (
      <AdminPage title={e.editTitle}>
        <p className="rounded-2xl bg-admin-card p-8 text-center text-sm text-admin-danger ring-1 ring-admin-border">{apiErrorMessage(existing.error, e.loadFailed)}</p>
      </AdminPage>
    )
  }

  // key: dựng lại form khi chuyển sang bài khác
  return <EditorForm key={id ?? 'new'} post={existing.data ?? null} />
}

function EditorForm({ post }: { post: AdminPost | null }) {
  const t = useT()
  const e = t.admin.editor
  const locale = useLocale()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [form, setForm] = useState<FormState>(() => (post ? toForm(post) : emptyForm))
  const [savedSnapshot, setSavedSnapshot] = useState(() => JSON.stringify(post ? toForm(post) : emptyForm))
  const [slugTouched, setSlugTouched] = useState(Boolean(post))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [preview, setPreview] = useState<PreviewResult | null>(null)
  const [previewLoading, setPreviewLoading] = useState(false)
  const [fullPreview, setFullPreview] = useState<BlogPostDetail | null>(null)
  const lastPreviewed = useRef<string | null>(null)

  const categories = useQuery({ queryKey: adminKeys.categories, queryFn: fetchAdminCategories })
  const tags = useQuery({ queryKey: adminKeys.tags, queryFn: fetchAdminTags })

  const dirty = JSON.stringify(form) !== savedSnapshot

  // Cảnh báo khi đóng tab / tải lại trang lúc còn thay đổi chưa lưu.
  useEffect(() => {
    if (!dirty) return
    const handler = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', handler)
    return () => window.removeEventListener('beforeunload', handler)
  }, [dirty])

  const set = <K extends keyof FormState>(key: K, value: FormState[K]) => {
    setForm((f) => ({ ...f, [key]: value }))
    if (errors[key]) setErrors((e) => Object.fromEntries(Object.entries(e).filter(([k]) => k !== key)))
  }

  const setTitle = (title: string) => {
    setForm((f) => ({ ...f, title, slug: slugTouched ? f.slug : slugify(title) }))
  }

  const loadPreview = async (): Promise<PreviewResult | null> => {
    if (lastPreviewed.current === form.content) return preview
    setPreviewLoading(true)
    try {
      const result = await previewContent(form.content, post?.id)
      lastPreviewed.current = form.content
      setPreview(result)
      return result
    } catch (err) {
      toast.error(apiErrorMessage(err, e.previewFailed))
      return null
    } finally {
      setPreviewLoading(false)
    }
  }

  const save = useMutation({
    mutationFn: (status: PostStatus) => savePost({ ...form, status }, post?.id),
    onSuccess: (saved, status) => {
      setErrors({})
      const next = toForm(saved)
      setForm(next)
      setSavedSnapshot(JSON.stringify(next))
      setSlugTouched(true)
      queryClient.setQueryData(adminKeys.post(saved.id), saved)
      queryClient.invalidateQueries({ queryKey: ['admin', 'posts'] })
      queryClient.invalidateQueries({ queryKey: adminKeys.tags })
      queryClient.invalidateQueries({ queryKey: ['blog'] })
      toast.success(status === 'published' ? (saved.is_live ? e.published : e.scheduled) : e.draftSaved)
      if (!post) navigate(`/admin/blog/${saved.id}/edit`, { replace: true })
    },
    onError: (err) => {
      setErrors(apiFieldErrors(err))
      toast.error(apiErrorMessage(err, e.saveFailed))
    },
  })

  const seo = useMemo(
    () =>
      analyzeSeo({
        title: form.title,
        slug: form.slug,
        excerpt: form.excerpt,
        content: form.content,
        seoTitle: form.seo_title,
        seoDescription: form.seo_description,
        seoKeywords: form.seo_keywords,
        focusKeyword: form.focus_keyword,
        thumbnailUrl: form.thumbnail_url,
        thumbnailAlt: form.thumbnail_alt,
      }),
    // locale: thông điệp kiểm tra SEO đổi theo ngôn ngữ giao diện
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [form, locale],
  )

  const siteOrigin = window.location.origin
  const postUrl = form.canonical_url || `${siteOrigin}/blog/${form.slug || slugify(form.title) || 'duong-dan-bai-viet'}`
  const seoTitle = form.seo_title || form.title
  const seoDescription = form.seo_description || form.excerpt
  const shareImage = form.og_image_url || form.thumbnail_url
  const absolute = (url: string) => (url.startsWith('/') ? `${siteOrigin}${url}` : url)

  const category = categories.data?.find((c) => c.id === form.category_id) ?? null
  /** Dữ liệu trang xem trước – dựng lúc mở (không gọi Date trong lúc render). */
  const buildPreviewPost = (result: PreviewResult | null): BlogPostDetail => ({
    id: post?.id ?? 0,
    title: form.title || e.untitled,
    slug: form.slug,
    url: `/blog/${form.slug}`,
    excerpt: form.excerpt,
    thumbnail_url: form.thumbnail_url || null,
    thumbnail_alt: form.thumbnail_alt || form.title,
    reading_minutes: result?.reading_minutes ?? post?.reading_minutes ?? 1,
    published_at: form.published_at ?? new Date().toISOString(),
    updated_at: new Date().toISOString(),
    category: category ? { id: category.id, name: category.name, slug: category.slug } : null,
    author: post?.author ? { name: post.author.name } : null,
    content_html: result?.html ?? '',
    toc: result?.toc ?? [],
    tags: form.tags.map((name, i) => ({ id: i, name, slug: slugify(name) })),
    canonical_url: postUrl,
    related: [],
    seo: null as unknown as BlogPostDetail['seo'],
  })

  const isPublished = post?.status === 'published'
  const busy = save.isPending

  return (
    <AdminPage
      title={post ? e.editTitle : e.newTitle}
      actions={
        <>
          {post && <PostStatusBadge post={post} />}
          {dirty && <span className="text-xs text-admin-warning">{t.common.unsavedChanges}</span>}
          <button
            type="button"
            onClick={async () => {
              setFullPreview(buildPreviewPost(await loadPreview()))
            }}
            className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-card px-3.5 text-sm font-semibold text-slate-700 ring-1 ring-admin-border hover:bg-admin-bg"
          >
            {previewLoading ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : <Eye aria-hidden="true" className="size-4" />} {e.preview}
          </button>
          <button
            type="button"
            disabled={busy}
            onClick={() => save.mutate('draft')}
            className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-card px-3.5 text-sm font-semibold text-slate-700 ring-1 ring-admin-border hover:bg-admin-bg disabled:opacity-60"
          >
            {isPublished ? e.toDraft : e.saveDraft}
          </button>
          <button
            type="button"
            disabled={busy}
            onClick={() => save.mutate('published')}
            className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground shadow-sm hover:bg-admin-primary-hover disabled:opacity-60"
          >
            {busy && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
            {isPublished ? e.update : e.publish}
          </button>
        </>
      }
    >
      <Link to="/admin/blog" className="-mt-3 mb-5 inline-flex items-center gap-1.5 text-sm text-admin-muted hover:text-admin-fg">
        <ArrowLeft aria-hidden="true" className="size-4" /> {e.allPosts}
      </Link>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        {/* ------------------------------ Cột nội dung ------------------------------ */}
        <div className="flex min-w-0 flex-col gap-5">
          <Card>
            <Field label={e.titleLabel} htmlFor="post-title" error={errors.title} counter={`${form.title.length}/200`}>
              <input id="post-title" value={form.title} onChange={(e) => setTitle(e.target.value)} maxLength={200} placeholder={e.titlePlaceholder} className={cn(inputClass(errors.title), 'h-12 text-lg font-semibold')} />
            </Field>

            <Field label={e.slugLabel} htmlFor="post-slug" error={errors.slug} hint={e.slugHint}>
              <div className="flex">
                <span className="inline-flex shrink-0 items-center rounded-l-xl border border-r-0 border-admin-border bg-admin-bg px-3 text-sm text-admin-muted">/blog/</span>
                <input
                  id="post-slug"
                  value={form.slug}
                  onChange={(e) => {
                    setSlugTouched(true)
                    set('slug', e.target.value.toLowerCase().replace(/\s+/g, '-'))
                  }}
                  onBlur={() => set('slug', slugify(form.slug, 200))}
                  className={cn(inputClass(errors.slug), 'h-11 min-w-0 rounded-l-none')}
                />
                <button
                  type="button"
                  onClick={() => {
                    setSlugTouched(false)
                    set('slug', slugify(form.title))
                  }}
                  aria-label={e.regenerateSlug}
                  title={e.regenerateSlugTitle}
                  className="ml-2 grid size-11 shrink-0 place-items-center rounded-xl text-admin-muted ring-1 ring-admin-border hover:bg-admin-bg"
                >
                  <RefreshCw aria-hidden="true" className="size-4" />
                </button>
              </div>
            </Field>

            <Field label={e.excerptLabel} htmlFor="post-excerpt" error={errors.excerpt} counter={`${form.excerpt.length}/500`} hint={e.excerptHint}>
              <textarea id="post-excerpt" value={form.excerpt} onChange={(e) => set('excerpt', e.target.value)} maxLength={500} rows={3} className={cn(inputClass(errors.excerpt), 'resize-y py-2.5 leading-6')} />
            </Field>
          </Card>

          <div>
            <label htmlFor="post-content" className="mb-1.5 flex items-center justify-between text-sm leading-5 font-medium text-slate-700">
              {e.content}
              {preview && <span className="text-xs font-normal text-admin-muted">{e.readingMinutes(preview.reading_minutes)}</span>}
            </label>
            <MarkdownEditor
              id="post-content"
              value={form.content}
              onChange={(v) => set('content', v)}
              onPreviewOpen={loadPreview}
              error={errors.content}
              preview={
                previewLoading ? (
                  <p className="text-sm text-admin-muted">{e.generatingPreview}</p>
                ) : preview?.html ? (
                  <ArticleContent html={preview.html} className="max-w-[720px]" />
                ) : (
                  <p className="text-sm text-admin-muted">{e.noContent}</p>
                )
              }
            />
            {errors.content && <p className="mt-1.5 text-xs text-admin-danger">{errors.content}</p>}
          </div>
        </div>

        {/* -------------------------------- Cột phụ -------------------------------- */}
        {/*
          Từ xl (2 cột): cột phụ dính dưới header admin (h-16 + viền 1px) và cuộn độc lập trong khung cao bằng màn hình,
          nên cuộn nội dung bên trái không kéo cả cột phụ đi. -m-1/p-1 chừa chỗ cho ring-1 của Card khỏi bị overflow cắt.
          Dưới xl cột phụ xếp dưới nội dung và cuộn theo trang như cũ.
        */}
        <div
          className={cn(
            'flex min-w-0 flex-col gap-5',
            'xl:sticky xl:top-[calc(4rem+1px+1.25rem)] xl:-m-1 xl:max-h-[calc(100svh-4rem-1px-2.5rem)] xl:self-start xl:overflow-y-auto xl:overscroll-contain xl:p-1',
            'xl:[scrollbar-gutter:stable] xl:[scrollbar-width:thin] xl:[scrollbar-color:var(--color-slate-200)_transparent] xl:hover:[scrollbar-color:var(--color-slate-300)_transparent]',
          )}
        >
          <Card title={e.publishCard}>
            <Field label={e.publishedAt} htmlFor="post-published-at" error={errors.published_at} hint={e.publishedAtHint}>
              <input
                id="post-published-at"
                type="datetime-local"
                value={toLocalInput(form.published_at)}
                onChange={(e) => set('published_at', fromLocalInput(e.target.value))}
                className={cn(inputClass(errors.published_at), 'h-11')}
              />
            </Field>
            {post && (
              <dl className="grid grid-cols-2 gap-2 text-xs text-admin-muted">
                <dt>{e.author}</dt>
                <dd className="text-right text-slate-700">{post.author?.name ?? '—'}</dd>
                <dt>{e.updatedAt}</dt>
                <dd className="text-right text-slate-700">{formatDateTime(post.updated_at)}</dd>
              </dl>
            )}
          </Card>

          <Card title={e.taxonomyCard}>
            <Field label={e.category} htmlFor="post-category" error={errors.category_id}>
              <select
                id="post-category"
                value={form.category_id ?? ''}
                onChange={(e) => set('category_id', e.target.value ? Number(e.target.value) : null)}
                className={cn(inputClass(errors.category_id), 'h-11')}
              >
                <option value="">{e.uncategorized}</option>
                {/* Khi danh sách chưa tải xong, vẫn hiện đúng danh mục hiện tại của bài */}
                {(categories.data ?? (post?.category ? [post.category] : [])).map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </Field>
            <Field label={e.tagsLabel} error={errors.tags ?? Object.entries(errors).find(([k]) => k.startsWith('tags.'))?.[1]}>
              <TagInput value={form.tags} onChange={(v) => set('tags', v)} suggestions={tags.data?.map((t) => t.name) ?? []} />
            </Field>
            <Link to="/admin/blog/taxonomies" className="text-xs font-semibold text-admin-primary-strong hover:underline">
              {e.manageTaxonomies}
            </Link>
          </Card>

          <Card title={e.thumbnailCard}>
            <ImageField label="Thumbnail" value={form.thumbnail_url} onChange={(v) => set('thumbnail_url', v)} hint={e.thumbnailHint} error={errors.thumbnail_url} />
            <Field label={e.thumbnailAlt} htmlFor="post-thumb-alt" error={errors.thumbnail_alt} hint={e.thumbnailAltHint}>
              <input id="post-thumb-alt" value={form.thumbnail_alt} onChange={(e) => set('thumbnail_alt', e.target.value)} maxLength={255} className={cn(inputClass(errors.thumbnail_alt), 'h-11')} />
            </Field>
          </Card>

          <Card title="SEO">
            <Field label="Focus Keyword" htmlFor="post-focus" error={errors.focus_keyword} hint={e.focusKeywordHint}>
              <input id="post-focus" value={form.focus_keyword} onChange={(e) => set('focus_keyword', e.target.value)} maxLength={120} placeholder={e.focusKeywordPlaceholder} className={cn(inputClass(errors.focus_keyword), 'h-11')} />
            </Field>
            <Field
              label="SEO Title"
              htmlFor="post-seo-title"
              error={errors.seo_title}
              counter={<LengthCounter length={seoTitle.length} range={SEO_TITLE_RANGE} />}
              hint={form.seo_title ? undefined : e.seoTitleHint}
            >
              <input id="post-seo-title" value={form.seo_title} onChange={(e) => set('seo_title', e.target.value)} maxLength={255} placeholder={form.title} className={cn(inputClass(errors.seo_title), 'h-11')} />
            </Field>
            <Field
              label="Meta Description"
              htmlFor="post-seo-desc"
              error={errors.seo_description}
              counter={<LengthCounter length={form.seo_description.length} range={META_DESCRIPTION_RANGE} />}
            >
              <textarea id="post-seo-desc" value={form.seo_description} onChange={(e) => set('seo_description', e.target.value)} maxLength={320} rows={3} placeholder={form.excerpt} className={cn(inputClass(errors.seo_description), 'resize-y py-2.5 leading-6')} />
            </Field>
            <Field label="SEO Keywords" htmlFor="post-seo-keywords" error={errors.seo_keywords} hint={e.seoKeywordsHint}>
              <input id="post-seo-keywords" value={form.seo_keywords} onChange={(e) => set('seo_keywords', e.target.value)} maxLength={500} className={cn(inputClass(errors.seo_keywords), 'h-11')} />
            </Field>
            <ImageField label={e.ogImage} value={form.og_image_url} onChange={(v) => set('og_image_url', v)} hint={e.ogImageHint} error={errors.og_image_url} />
            <Field label="Canonical URL" htmlFor="post-canonical" error={errors.canonical_url} hint={e.canonicalHint}>
              <input id="post-canonical" type="url" value={form.canonical_url} onChange={(e) => set('canonical_url', e.target.value)} placeholder={`${siteOrigin}/blog/${form.slug}`} className={cn(inputClass(errors.canonical_url), 'h-11')} />
            </Field>
          </Card>

          <Card title={e.sharePreviewCard}>
            <SeoPreview title={seoTitle} description={seoDescription} url={postUrl} image={shareImage ? absolute(shareImage) : ''} />
          </Card>

          <Card title={e.seoCheckCard}>
            <SeoChecklist checks={seo.checks} score={seo.score} />
          </Card>
        </div>
      </div>

      <Dialog.Root open={fullPreview !== null} onOpenChange={(open) => !open && setFullPreview(null)}>
        <Dialog.Portal>
          <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/40" />
          <Dialog.Popup className="fixed inset-2 z-50 flex flex-col overflow-hidden rounded-2xl bg-admin-card shadow-2xl outline-none sm:inset-6">
            <div className="flex items-center justify-between gap-3 border-b border-admin-border px-4 py-3">
              <Dialog.Title className="text-sm font-semibold text-admin-fg">{e.previewDialogTitle}</Dialog.Title>
              <Dialog.Close aria-label={e.closePreview} className="grid size-9 place-items-center rounded-lg text-admin-muted hover:bg-slate-100">
                <X aria-hidden="true" className="size-5" />
              </Dialog.Close>
            </div>
            <div className="flex-1 overflow-y-auto pb-16 font-sans">
              {fullPreview && <Article post={fullPreview} preview />}
            </div>
          </Dialog.Popup>
        </Dialog.Portal>
      </Dialog.Root>
    </AdminPage>
  )
}

function Card({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-4 rounded-2xl bg-admin-card p-4 ring-1 ring-admin-border sm:p-5">
      {title && <h2 className="text-sm font-bold tracking-[0.02em] text-admin-fg">{title}</h2>}
      {children}
    </section>
  )
}

function Field({ label, htmlFor, error, hint, counter, children }: { label: string; htmlFor?: string; error?: string; hint?: string; counter?: ReactNode; children: ReactNode }) {
  return (
    <div>
      <div className="mb-1.5 flex items-center justify-between gap-3">
        <label htmlFor={htmlFor} className="text-sm leading-5 font-medium text-slate-700">
          {label}
        </label>
        {counter && <span className="text-xs text-slate-400 tabular-nums">{counter}</span>}
      </div>
      {children}
      {error ? <p className="mt-1.5 text-xs leading-4 text-admin-danger">{error}</p> : hint ? <p className="mt-1.5 text-xs leading-4 text-admin-muted">{hint}</p> : null}
    </div>
  )
}

function LengthCounter({ length, range }: { length: number; range: { min: number; max: number } }) {
  const e = useT().admin.editor
  const tone = length === 0 ? 'text-slate-400' : length < range.min ? 'text-admin-warning' : length > range.max ? 'text-admin-danger' : 'text-admin-primary-strong'
  return (
    <span className={cn('font-medium', tone)}>
      {e.lengthCounter(length, range.min, range.max)}
    </span>
  )
}

export default AdminPostEditor

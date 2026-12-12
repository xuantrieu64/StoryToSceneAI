import { Link } from 'react-router-dom'
import { paths } from '@/routes/paths'
import { useT } from '@/i18n'

export default function StatusPage({ code }: { code: 404 | 403 }) {
  const s = useT().auth.status
  const isForbidden = code === 403

  return (
    <main className="grid min-h-svh place-items-center bg-slate-50 px-6 text-slate-900">
      <section className="max-w-md text-center">
        <p className="mb-2 text-sm font-semibold text-jade-700">{code}</p>
        <h1 className="text-2xl font-bold">
          {isForbidden ? s.forbiddenTitle : s.notFoundTitle}
        </h1>
        <p className="mt-3 text-sm leading-6 text-slate-600">
          {isForbidden
            ? s.forbiddenBody
            : s.notFoundBody}
        </p>
        <Link
          to={paths.home}
          className="mt-6 inline-flex h-10 items-center rounded-lg bg-jade-700 px-4 text-sm font-semibold text-white"
        >
          {s.home}
        </Link>
      </section>
    </main>
  )
}
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { useT } from '@/i18n'
import { ScriptEditor } from '@/features/script/components/editor/ScriptEditor'
import { loadScripts, saveScripts, type Script } from '@/features/script/lib/script-storage'
import { scriptService } from '@/services/scriptService'

/** Màn hình Biên tập một tập (/projects/:projectId/scripts/:scriptId). */
function ScriptEditorPage() {
  const { projectId, scriptId } = useParams()
  const t = useT()
  const [remoteScripts, setRemoteScripts] = useState<Script[] | null>(null)
  const [loadingRemote, setLoadingRemote] = useState(Boolean(projectId && scriptId))

  useEffect(() => {
    if (!projectId) {
      return
    }
    let cancelled = false
    scriptService
      .list(projectId)
      .then((list) => {
        if (cancelled) return
        setRemoteScripts(list)
        saveScripts(projectId, list)
      })
      .catch(() => {
        // Fallback giữ nguyên cache local nếu ngoại tuyến
      })
      .finally(() => {
        if (!cancelled) setLoadingRemote(false)
      })
    return () => {
      cancelled = true
    }
  }, [projectId, scriptId])

  return (
    <ProjectLayout active="script" projectId={projectId} title={t.project.stages.script.title}>
      {(project) => {
        const cached = loadScripts(project.id)
        const cachedScript = cached.find((item) => item.id === scriptId)
        const remoteScript = remoteScripts?.find((item) => item.id === scriptId)
        const scripts = remoteScripts ?? cached
        const script =
          remoteScript && (!cachedScript || remoteScript.updatedAt >= cachedScript.updatedAt)
            ? remoteScript
            : (cachedScript ?? remoteScript)

        if (script) {
          return <ScriptEditor key={script.id} projectId={project.id} script={script} scripts={scripts} />
        }

        if (loadingRemote) {
          return (
            <div className="grid min-h-[360px] place-items-center rounded-xl border border-[#eceef1] bg-white p-8 text-sm text-[#6b7280]">
              Đang tải nội dung kịch bản...
            </div>
          )
        }

        return (
          <div className="grid min-h-[360px] place-items-center rounded-xl border border-dashed border-[#d1d5db] bg-white/40 p-8 text-center">
            <div>
              <h2 className="m-0 text-base font-bold leading-6 text-[#111827]">{t.project.scriptNotFound.title}</h2>
              <p className="mb-4 mt-1.5 text-xs leading-5 text-[#6b7280]">{t.project.scriptNotFound.body}</p>
              <Link
                className="inline-flex min-h-[38px] items-center rounded-lg bg-[#39b536] px-4 text-xs text-white shadow-sm hover:bg-[#32a92f]"
                to={projectPaths.scripts(project.id)}
              >
                {t.project.scriptNotFound.back}
              </Link>
            </div>
          </div>
        )
      }}
    </ProjectLayout>
  )
}

export default ScriptEditorPage

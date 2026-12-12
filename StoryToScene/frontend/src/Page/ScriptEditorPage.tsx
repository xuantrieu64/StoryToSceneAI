import { Link, useParams } from 'react-router-dom'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { useT } from '@/i18n'
import { ScriptEditor } from '@/features/script/components/editor/ScriptEditor'
import { loadScripts } from '@/features/script/lib/script-storage'

/** Màn hình Biên tập một tập (/projects/:projectId/scripts/:scriptId). */
function ScriptEditorPage() {
  const { projectId, scriptId } = useParams()
  const t = useT()

  return (
    <ProjectLayout active="script" projectId={projectId} title={t.project.stages.script.title}>
      {(project) => {
        // Đọc theo đúng dự án trên URL – tập của dự án khác không bao giờ mở được ở đây
        const scripts = loadScripts(project.id)
        const script = scripts.find((item) => item.id === scriptId)
        return script ? (
          // key: chuyển tập → nạp lại nội dung của đúng tập đó
          <ScriptEditor key={script.id} projectId={project.id} script={script} scripts={scripts} />
        ) : (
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

import { useParams } from 'react-router-dom'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { useT } from '@/i18n'
import { ScriptWorkspace } from '@/features/script/components/ScriptWorkspace'

/** Màn hình Kịch bản (/projects/:projectId/scripts): danh sách tập kịch bản của dự án. */
function ProjectScripts() {
  const { projectId } = useParams()
  const t = useT()

  return (
    <ProjectLayout active="script" projectId={projectId} title={t.project.stages.script.title}>
      {(project, { reloadProject }) => (
        // key: đổi dự án → nạp lại kịch bản của đúng dự án đó
        <ScriptWorkspace key={project.id} onProjectChange={reloadProject} project={project} />
      )}
    </ProjectLayout>
  )
}

export default ProjectScripts

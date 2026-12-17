import { useParams } from 'react-router-dom'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { ScriptAssistantWorkspace } from '@/features/script-assistant/components/ScriptAssistantWorkspace'
import { useT } from '@/i18n'

/** Màn hình Trợ lý kịch bản (/projects/:projectId/script-assistant): chat + khung truyện/kịch bản. */
function ScriptAssistant() {
  const t = useT()
  const { projectId } = useParams()

  return (
    <ProjectLayout active="scriptAssistant" projectId={projectId} title={t.project.stages.scriptAssistant.title}>
      {(project, { reloadProject }) => (
        <ScriptAssistantWorkspace key={project.id} onProjectChange={reloadProject} project={project} />
      )}
    </ProjectLayout>
  )
}

export default ScriptAssistant

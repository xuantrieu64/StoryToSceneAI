import { useParams } from 'react-router-dom'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { useT } from '@/i18n'
import { ScriptAssistantWorkspace } from '@/features/script-assistant/components/ScriptAssistantWorkspace'

/** Màn hình Trợ lý kịch bản (/projects/:projectId/script-assistant): chat + khung truyện/kịch bản. */
function ScriptAssistant() {
  const { projectId } = useParams()
  const t = useT()

  return (
    <ProjectLayout active="scriptAssistant" projectId={projectId} title={t.project.stages.scriptAssistant.title}>
      {(project) => <ScriptAssistantWorkspace key={project.id} />}
    </ProjectLayout>
  )
}

export default ScriptAssistant

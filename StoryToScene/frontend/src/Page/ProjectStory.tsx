import { useParams } from 'react-router-dom'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { useT } from '@/i18n'
import { StoryWorkspace } from '@/features/story/components/StoryWorkspace'

/** Màn hình Truyện (/projects/:projectId/story): nhập bản gốc, tách chương. */
function ProjectStory() {
  const { projectId } = useParams()
  const t = useT()

  return (
    <ProjectLayout active="story" projectId={projectId} title={t.project.stages.story.title}>
      {(project, { reloadProject }) => (
        // key: đổi dự án → nạp lại truyện của đúng dự án đó
        <StoryWorkspace key={project.id} onProjectChange={reloadProject} project={project} />
      )}
    </ProjectLayout>
  )
}

export default ProjectStory

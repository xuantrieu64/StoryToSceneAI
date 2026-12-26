import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { CharacterDetail } from '@/features/characters/components/CharacterDetail'
import type { Character } from '@/features/characters/lib/character-storage'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { saveScripts, type Script } from '@/features/script/lib/script-storage'
import { isApiError } from '@/lib/api'
import { getT, useT } from '@/i18n'
import {
  characterService,
  type ApiProjectAsset,
  type ImageQuotaSummary,
} from '@/services/characterService'
import { scriptService } from '@/services/scriptService'

/** Màn hình quản lý một nhân vật (/projects/:projectId/characters/:characterId). */
function CharacterDetailPage() {
  const t = useT()
  const { projectId, characterId } = useParams()
  const [loading, setLoading] = useState(true)
  const [scripts, setScripts] = useState<Script[]>([])
  const [data, setData] = useState<{
    character: Character
    rawAsset: ApiProjectAsset
    quota: ImageQuotaSummary
    imageAiConfigured: boolean
  } | null>(null)

  useEffect(() => {
    if (!projectId || !characterId) return
    let cancelled = false
    setLoading(true)
    Promise.all([
      characterService.get(projectId, characterId),
      scriptService.list(projectId).catch(() => [] as Script[]),
    ])
      .then(([res, fetchedScripts]) => {
        if (cancelled) return
        setData({
          character: res.character,
          rawAsset: res.rawAsset,
          quota: res.quota,
          imageAiConfigured: res.image_ai_configured,
        })
        setScripts(fetchedScripts)
        saveScripts(projectId, fetchedScripts)
      })
      .catch((error) => {
        if (cancelled) return
        setData(null)
        toast.error(isApiError(error) ? error.message : getT().characters.detail.loadFailed)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [projectId, characterId])

  return (
    <ProjectLayout active="characters" projectId={projectId} title={t.characters.kinds.character}>
      {(project, { reloadProject }) => {
        if (loading) {
          return (
            <div className="rounded-xl border border-[#e5e7eb] bg-white px-5 py-12 text-center text-sm text-[#6b7280]" role="status">
              {t.characters.detail.loading}
            </div>
          )
        }

        return data ? (
          <CharacterDetail
            character={data.character}
            imageAiConfigured={data.imageAiConfigured}
            initialQuota={data.quota}
            key={data.character.id}
            onProjectChange={reloadProject}
            projectId={project.id}
            rawAsset={data.rawAsset}
            scripts={scripts}
          />
        ) : (
          <div className="grid min-h-[360px] place-items-center rounded-xl border border-dashed border-[#d1d5db] bg-white/40 p-8 text-center">
            <div>
              <h2 className="m-0 text-base font-bold leading-6 text-[#111827]">{t.project.characterNotFound.title}</h2>
              <p className="mb-4 mt-1.5 text-xs leading-5 text-[#6b7280]">{t.project.characterNotFound.body}</p>
              <Link
                className="inline-flex min-h-[38px] items-center rounded-lg bg-[#39b536] px-4 text-xs text-white shadow-sm hover:bg-[#32a92f]"
                to={projectPaths.characters(project.id)}
              >
                {t.project.characterNotFound.back}
              </Link>
            </div>
          </div>
        )
      }}
    </ProjectLayout>
  )
}

export default CharacterDetailPage

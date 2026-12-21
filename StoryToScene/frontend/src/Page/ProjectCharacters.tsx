import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { CharacterFormDialog, type CharacterFormValues } from '@/features/characters/components/CharacterFormDialog'
import { CharacterHeaderControls } from '@/features/characters/components/CharacterHeaderControls'
import { CharacterWorkspace } from '@/features/characters/components/CharacterWorkspace'
import {
  findByName,
  isApproved,
  nameKey,
  saveCharacters,
  type Character,
} from '@/features/characters/lib/character-storage'
import { characterSuggestions } from '@/features/characters/lib/character-suggestions'
import { loadSelectedTier, saveSelectedTier } from '@/features/characters/lib/generation-usage'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'
import { ProjectLayout } from '@/features/project/components/ProjectLayout'
import { saveScripts, type Script } from '@/features/script/lib/script-storage'
import { isApiError } from '@/lib/api'
import { characterService, type ImageQuotaSummary } from '@/services/characterService'
import { scriptService } from '@/services/scriptService'
import { getT, useT } from '@/i18n'

/**
 * Màn hình Nhân vật (/projects/:projectId/characters).
 * Danh sách từ project_assets (asset_type = 'character'), lọc theo tập đang chọn.
 */
function ProjectCharacters() {
  const t = useT()
  const { projectId } = useParams()
  const navigate = useNavigate()
  const [episodeId, setEpisodeId] = useState<string | null>(null)
  const [tier, setTier] = useState<GenerationTierId>(loadSelectedTier)
  const [allCharacters, setAllCharacters] = useState<Character[]>([])
  const [scripts, setScripts] = useState<Script[]>([])
  const [quota, setQuota] = useState<ImageQuotaSummary | null>(null)
  const [loading, setLoading] = useState(true)
  const [form, setForm] = useState<{ open: boolean; key: number; name: string }>({ open: false, key: 0, name: '' })

  useEffect(() => {
    if (!projectId) return
    let cancelled = false
    setLoading(true)
    Promise.all([
      characterService.list(projectId),
      scriptService.list(projectId).catch(() => [] as Script[]),
    ])
      .then(([res, fetchedScripts]) => {
        if (cancelled) return
        setAllCharacters(res.characters)
        setQuota(res.quota)
        saveCharacters(projectId, res.characters)
        setScripts(fetchedScripts)
        saveScripts(projectId, fetchedScripts)
      })
      .catch((error) => {
        if (cancelled) return
        toast.error(isApiError(error) ? error.message : getT().characters.page.loadFailed)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [projectId])

  const episode = scripts.find((script) => script.id === episodeId) ?? scripts[0]
  const characters = allCharacters.filter(
    (character) =>
      character.kind === 'character' &&
      (!episode || character.episodeIds.length === 0 || character.episodeIds.includes(episode.id)),
  )
  const now = Date.now()
  const approvedCount = characters.filter((character) => isApproved(character, now)).length

  const existingNames = new Set(
    allCharacters.filter((character) => character.kind === 'character').map((character) => nameKey(character.name)),
  )
  const rawSuggestions = characterSuggestions(episode)
  const suggestions = {
    dialogue: rawSuggestions.dialogue.filter((name) => !existingNames.has(nameKey(name))),
    scenes: rawSuggestions.scenes,
  }

  const openForm = (name = '') => setForm((current) => ({ open: true, key: current.key + 1, name }))

  async function create(values: CharacterFormValues, reloadProject: () => void): Promise<boolean> {
    if (!projectId) return false
    try {
      const res = await characterService.create(projectId, {
        asset_type: values.kind,
        name: values.name,
        description: values.description,
        episode_ids: episode ? [episode.id] : [],
      })
      const next = [...allCharacters, res.character]
      setAllCharacters(next)
      saveCharacters(projectId, next)
      reloadProject()
      setForm((state) => ({ ...state, open: false }))
      toast.success(t.characters.page.added(res.character.name))
      navigate(projectPaths.characterDetail(projectId, res.character.id))
      return true
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.characters.page.saveFailed)
      return false
    }
  }

  return (
    <ProjectLayout
      actions={() => (
        <CharacterHeaderControls
          episodeId={episode?.id ?? null}
          onAdd={() => openForm()}
          onEpisodeChange={setEpisodeId}
          onTierChange={(next) => {
            setTier(next)
            saveSelectedTier(next)
          }}
          quota={quota}
          scripts={scripts}
          tier={tier}
        />
      )}
      active="characters"
      projectId={projectId}
      subtitle={() => t.characters.page.subtitle(characters.length, approvedCount)}
      title={t.characters.kinds.character}
    >
      {(project, { reloadProject }) => (
        <>
          {loading ? (
            <div className="rounded-xl border border-[#e5e7eb] bg-white px-5 py-12 text-center text-sm text-[#6b7280]" role="status">
              {t.characters.page.loading}
            </div>
          ) : (
            <CharacterWorkspace
              approvedCount={approvedCount}
              characters={characters}
              now={now}
              onSuggestCharacter={(name) => openForm(name)}
              projectId={project.id}
              suggestions={suggestions}
            />
          )}
          <CharacterFormDialog
            initial={{ kind: 'character', name: form.name, description: '' }}
            key={form.key}
            mode="create"
            onClose={() => setForm((state) => ({ ...state, open: false }))}
            onSubmit={(values) => create(values, reloadProject)}
            open={form.open}
            validateName={(kind, name) => {
              const taken = findByName(allCharacters, kind, name)
              return taken ? t.characters.nameTaken(taken.name) : null
            }}
          />
        </>
      )}
    </ProjectLayout>
  )
}

export default ProjectCharacters

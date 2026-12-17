import { StyleCreatorPage } from '@/features/styles/StyleCreatorPage'
import { useT } from '@/i18n'

export default function CreateStorytellingStylePage() {
  const copy = useT().dashboard.styleCreator.storytelling
  return (
    <StyleCreatorPage
      config={{
        ...copy,
        promptField: 'narration_prompt',
        endpoint: '/storytelling-styles',
        inputId: 'storytelling-style-image',
      }}
    />
  )
}

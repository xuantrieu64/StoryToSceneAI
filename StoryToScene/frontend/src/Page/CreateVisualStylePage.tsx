import { StyleCreatorPage } from '@/features/styles/StyleCreatorPage'
import { useT } from '@/i18n'

export default function CreateVisualStylePage() {
  const copy = useT().dashboard.styleCreator.visual
  return (
    <StyleCreatorPage
      config={{
        ...copy,
        promptField: 'style_prompt',
        endpoint: '/visual-styles',
        inputId: 'visual-style-image',
      }}
    />
  )
}

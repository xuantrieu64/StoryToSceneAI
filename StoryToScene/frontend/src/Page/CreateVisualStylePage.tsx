import { StyleCreatorPage } from '@/features/styles/StyleCreatorPage'

export default function CreateVisualStylePage() {
  return (
    <StyleCreatorPage
      config={{
        styleName: 'Visual Style',
        subtitle: 'Thêm phong cách hình ảnh cho StoryToSceneAI.',
        namePlaceholder: 'Ví dụ: 2D Anime',
        descriptionPlaceholder: 'Mô tả phong cách hình ảnh...',
        promptField: 'style_prompt',
        promptLabel: 'Style Prompt',
        promptPlaceholder: 'Detailed visual style prompt...',
        endpoint: '/visual-styles',
        inputId: 'visual-style-image',
      }}
    />
  )
}

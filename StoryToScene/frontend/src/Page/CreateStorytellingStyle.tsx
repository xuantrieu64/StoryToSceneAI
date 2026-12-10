import { StyleCreatorPage } from '@/features/styles/StyleCreatorPage'

export default function CreateStorytellingStylePage() {
  return (
    <StyleCreatorPage
      config={{
        styleName: 'Storytelling Style',
        subtitle: 'Thêm phong cách kể chuyện cho StoryToSceneAI.',
        namePlaceholder: 'Ví dụ: Điện ảnh nhịp chậm',
        descriptionPlaceholder: 'Mô tả phong cách kể chuyện...',
        promptField: 'narration_prompt',
        promptLabel: 'Narration Prompt',
        promptPlaceholder: 'Detailed narration style prompt...',
        endpoint: '/storytelling-styles',
        inputId: 'storytelling-style-image',
      }}
    />
  )
}

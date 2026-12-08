export interface VisualStyle {
  id: number
  name: string
  image_url: string | null
  description: string | null
  style_prompt: string
  sort_order: number
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export interface VisualStyleResponse {
  visual_styles: VisualStyle[]
  message: string
}
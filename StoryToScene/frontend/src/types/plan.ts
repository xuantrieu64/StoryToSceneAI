export interface Plan {
    id: number;
    code: string;
    name: string;
    price_vnd: number;
    duration_days: number;
    max_active_projects: number;
    max_story_words: number;
    daily_ai_chats_limit: number;
    daily_std_images_limit: number;
    daily_prem_images_limit: number;
    voice_chars_per_cycle: number;
    included_video_credits: number;
    is_active: boolean;
    created_at: string;
};

export interface PlansResponse {
  plans: Plan[]
}
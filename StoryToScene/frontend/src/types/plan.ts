export interface Plan {
    id: number;
    code: string;
    name: string;
    price_vnd: number;
    duration_days: number;
    max_active_projects: number;
    max_story_words: number;
    max_ai_chats_per_cycle: number;
    daily_std_images_limit: number;
    daily_prem_images_limit: number;
    monthly_voice_chars_limit: number;
    is_active: boolean;
    created_at: string;
};
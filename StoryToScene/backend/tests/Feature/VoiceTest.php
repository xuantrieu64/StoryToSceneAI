<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\ShotAudio;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
use App\Models\TtsVoice;
use App\Models\UsageLog;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedWorkspace(): array
    {
        $plan = Plan::create([
            'code' => 'pro',
            'name' => 'Pro',
            'price_vnd' => 199000,
            'duration_days' => 30,
            'max_active_projects' => 10,
            'max_story_words' => 50000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 100,
            'daily_std_images_limit' => 50,
            'daily_prem_images_limit' => 25,
            'voice_chars_per_cycle' => 120000,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_voice_chars' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban cinema style',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $voice = TtsVoice::create([
            'provider_voice_id' => '21m00Tcm4TlvDq8ikWAM',
            'label' => 'Nữ dịu dàng (Rachel)',
            'gender' => 'female',
            'language' => 'vi',
            'preview_url' => 'https://example.com/preview.mp3',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Đêm Mưa',
            'genre' => 'Tâm lý',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'narrator_tts_voice_id' => $voice->id,
            'narrator_voice_speed' => 'normal',
            'status' => 'draft',
        ]);

        $linh = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Linh',
            'tts_voice_id' => $voice->id,
            'voice_speed' => 'slow',
        ]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
            'status' => 'draft',
        ]);

        $scriptVersion = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        $scene = Scene::create([
            'script_version_id' => $scriptVersion->id,
            'scene_order' => 1,
            'title' => 'Cảnh 1 · Ga tàu',
            'description' => 'Trời mưa tầm tã',
        ]);

        $storyboard = Storyboard::create([
            'episode_id' => $episode->id,
            'script_version_id' => $scriptVersion->id,
            'total_scenes' => 1,
            'total_shots' => 1,
            'total_duration_seconds' => 5,
        ]);

        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Linh đứng dưới mưa.',
            'dialogue_kind' => 'dialogue',
            'speaker_asset_id' => $linh->id,
            'speaker_name' => 'Linh',
            'dialogue_text' => 'Xin chào, hôm nay trời mưa to quá.',
            'duration_seconds' => 5,
        ]);

        return compact('plan', 'user', 'voice', 'project', 'linh', 'episode', 'shot');
    }

    public function test_voice_workspace_settings_and_tts_generation_persist_in_shot_audios(): void
    {
        Storage::fake('public');
        config([
            'services.elevenlabs.api_key' => 'test-elevenlabs-key',
            'services.elevenlabs.tts_model' => 'eleven_multilingual_v2',
            'services.elevenlabs.output_format' => 'mp3_44100_128',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(str_repeat("\xFF\xFB\x90\x00", 4000), 200, [
                'Content-Type' => 'audio/mpeg',
            ]),
        ]);

        $data = $this->seedWorkspace();
        Sanctum::actingAs($data['user']);

        // 1. Workspace load
        $wsRes = $this->getJson("/api/v1/projects/{$data['project']->id}/voice/workspace");
        $wsRes->assertOk()
            ->assertJsonPath('data.target_language', 'vi')
            ->assertJsonPath('data.quota.voice_chars_per_cycle', 120000);

        // 2. Update speaker setting
        $setRes = $this->putJson("/api/v1/projects/{$data['project']->id}/voice/settings", [
            'speaker_type' => 'character',
            'asset_id' => $data['linh']->id,
            'speaker_name' => 'Linh',
            'tts_voice_id' => $data['voice']->id,
            'speed_rate' => 'fast',
        ]);
        $setRes->assertOk();
        $this->assertDatabaseHas('project_assets', [
            'id' => $data['linh']->id,
            'voice_speed' => 'fast',
        ]);

        // 3. Generate TTS & verify shot_audios + shots.active_audio_id + user_quotas + usage_logs
        $genRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ]);
        $genRes->assertCreated();

        $expectedChars = mb_strlen('Xin chào, hôm nay trời mưa to quá.', 'UTF-8');
        $this->assertSame('shot_audios', (new ShotAudio())->getTable());
        $this->assertDatabaseHas('shot_audios', [
            'shot_id' => $data['shot']->id,
            'tts_voice_id' => $data['voice']->id,
            'speed_rate' => 'fast',
            'char_count' => $expectedChars,
        ]);

        $audio = ShotAudio::where('shot_id', $data['shot']->id)->firstOrFail();
        $this->assertDatabaseHas('shots', [
            'id' => $data['shot']->id,
            'active_audio_id' => $audio->id,
        ]);
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $data['user']->id,
            'used_voice_chars' => $expectedChars,
        ]);
        $this->assertDatabaseHas('usage_logs', [
            'user_id' => $data['user']->id,
            'project_id' => $data['project']->id,
            'resource_type' => 'voice_chars',
            'amount' => $expectedChars,
            'unique_key' => "tts_shot_audio_{$audio->id}",
        ]);
    }
}

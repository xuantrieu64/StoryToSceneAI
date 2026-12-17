<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\TtsVoice;
use App\Models\User;
use App\Models\VisualStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminVoiceApiTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill([
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        return $admin;
    }

    public function test_guests_and_non_admins_cannot_access_admin_voices_api(): void
    {
        $this->getJson('/api/admin/voices')->assertUnauthorized();
        $this->getJson('/api/admin/voices/stats')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/admin/voices')->assertForbidden();
        $this->postJson('/api/admin/voices', [])->assertForbidden();
    }

    public function test_admin_can_crud_reorder_toggle_and_upload_preview_for_voices(): void
    {
        Sanctum::actingAs($this->createAdmin());

        // Create
        $createRes = $this->postJson('/api/admin/voices', [
            'provider_voice_id' => 'khai_khoa_v1',
            'provider' => 'resona',
            'label' => 'Khải Khoa',
            'description' => 'Giọng nam trầm ấm, truyền cảm',
            'gender' => 'male',
            'language' => 'vi',
            'preview_url' => 'https://storage.example.com/voice.mp3',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertCreated();

        $voiceId = (int) $createRes->json('data.id');
        $createRes->assertJsonPath('data.label', 'Khải Khoa')
            ->assertJsonPath('data.gender', 'male')
            ->assertJsonPath('data.is_active', true);

        // Duplicate provider_voice_id rejected
        $this->postJson('/api/admin/voices', [
            'provider_voice_id' => 'khai_khoa_v1',
            'label' => 'Khải Khoa Duplicate',
            'language' => 'vi',
            'sort_order' => 2,
            'is_active' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['provider_voice_id']);

        // Second voice
        $secondRes = $this->postJson('/api/admin/voices', [
            'provider_voice_id' => 'minh_thu_v1',
            'label' => 'Minh Thư',
            'gender' => 'female',
            'language' => 'en',
            'sort_order' => 2,
            'is_active' => true,
        ])->assertCreated();
        $secondId = (int) $secondRes->json('data.id');

        // Stats
        $this->getJson('/api/admin/voices/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.active', 2)
            ->assertJsonPath('data.languages_count', 2);

        // Filter by gender & search
        $this->getJson('/api/admin/voices?gender=female')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $secondId);

        // Update
        $this->putJson("/api/admin/voices/{$voiceId}", [
            'provider_voice_id' => 'khai_khoa_v1',
            'provider' => 'resona',
            'label' => 'Khải Khoa Pro',
            'description' => 'Mô tả cập nhật',
            'gender' => 'male',
            'language' => 'vi',
            'preview_url' => 'https://storage.example.com/voice2.mp3',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('data.label', 'Khải Khoa Pro');

        // Toggle
        $this->patchJson("/api/admin/voices/{$voiceId}/toggle", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Reorder
        $this->postJson('/api/admin/voices/reorder', [
            'ordered_ids' => [$secondId, $voiceId],
        ])->assertOk();

        $this->assertSame(1, TtsVoice::query()->find($secondId)?->sort_order);
        $this->assertSame(2, TtsVoice::query()->find($voiceId)?->sort_order);

        // Upload preview locally
        config(['cloudinary.url' => '']);
        Storage::fake('public');
        $file = UploadedFile::fake()->create('sample.mp3', 120, 'audio/mpeg');
        $this->postJson('/api/admin/voices/upload-preview', ['audio' => $file])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['url', 'size', 'filename']]);

        // Delete unused voice
        $this->deleteJson("/api/admin/voices/{$secondId}")->assertOk();
        $this->assertDatabaseMissing('tts_voices', ['id' => $secondId]);
        $this->assertTrue(ActivityLog::query()->where('entity_name', 'tts_voices')->exists());
    }

    public function test_cannot_delete_voice_in_use_by_project(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $voice = TtsVoice::query()->create([
            'provider_voice_id' => 'voice_in_use',
            'label' => 'Giọng đang dùng',
            'gender' => 'neutral',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban low-key cinema',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Project::query()->create([
            'user_id' => $admin->id,
            'project_type' => 'short_story',
            'title' => 'Dự án dùng giọng',
            'genre' => 'drama',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'narrator_tts_voice_id' => $voice->id,
            'status' => 'draft',
        ]);

        $this->deleteJson("/api/admin/voices/{$voice->id}")->assertStatus(409);
        $this->assertDatabaseHas('tts_voices', ['id' => $voice->id]);
    }
}

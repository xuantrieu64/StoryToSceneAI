<?php

namespace Tests\Feature\Blog;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBlogApiTest extends TestCase
{
    use BlogTestHelpers, RefreshDatabase;

    public function test_guests_and_non_admins_cannot_manage_posts(): void
    {
        $this->getJson('/api/admin/blog/posts')->assertUnauthorized();
        $this->postJson('/api/admin/blog/posts', $this->validPayload())->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/admin/blog/posts')->assertForbidden();
        $this->postJson('/api/admin/blog/posts', $this->validPayload())->assertForbidden();
        $this->postJson('/api/admin/blog/uploads', [])->assertForbidden();
    }

    public function test_admin_can_create_draft_with_auto_slug_and_tags(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/blog/posts', $this->validPayload())->assertCreated();

        $response->assertJsonPath('data.slug', 'ky-thuat-dao-dien-goc-may-anh-sang')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.published_at', null)
            ->assertJsonPath('data.is_live', false)
            ->assertJsonPath('data.author.id', $admin->id);
        $this->assertEqualsCanonicalizing(['Góc máy', 'Ánh sáng'], array_column($response->json('data.tags'), 'name'));

        // Bản nháp không xuất hiện công khai
        $this->getJson('/api/blog/posts/ky-thuat-dao-dien-goc-may-anh-sang')->assertNotFound();
    }

    public function test_publish_update_and_delete_flow(): void
    {
        Sanctum::actingAs($this->admin());
        $id = $this->postJson('/api/admin/blog/posts', $this->validPayload())->json('data.id');

        // Xuất bản: tự gán ngày đăng
        $this->putJson("/api/admin/blog/posts/{$id}", $this->validPayload(['status' => 'published']))
            ->assertOk()
            ->assertJsonPath('data.is_live', true);
        $this->assertNotNull(BlogPost::query()->find($id)->published_at);
        $this->getJson('/api/blog/posts/ky-thuat-dao-dien-goc-may-anh-sang')->assertOk();

        // Sửa slug + SEO
        $this->putJson("/api/admin/blog/posts/{$id}", $this->validPayload([
            'status' => 'published',
            'slug' => 'goc-may-va-anh-sang',
            'seo_title' => 'Góc máy & ánh sáng',
            'focus_keyword' => 'góc máy',
            'tags' => ['Góc máy'],
        ]))->assertOk()->assertJsonPath('data.slug', 'goc-may-va-anh-sang')->assertJsonCount(1, 'data.tags');

        // Chuyển về nháp → không còn công khai
        $this->putJson("/api/admin/blog/posts/{$id}", $this->validPayload(['status' => 'draft', 'slug' => 'goc-may-va-anh-sang']))->assertOk();
        $this->getJson('/api/blog/posts/goc-may-va-anh-sang')->assertNotFound();

        $this->deleteJson("/api/admin/blog/posts/{$id}")->assertOk();
        $this->assertDatabaseMissing('blog_posts', ['id' => $id]);
        $this->assertDatabaseMissing('blog_post_tag', ['blog_post_id' => $id]);
    }

    public function test_scheduled_post_is_hidden_until_publish_time(): void
    {
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/admin/blog/posts', $this->validPayload([
            'status' => 'published',
            'published_at' => now()->addDays(2)->toIso8601String(),
        ]))->assertCreated()->assertJsonPath('data.is_live', false);

        $this->getJson('/api/blog/posts')->assertJsonPath('meta.total', 0);
    }

    public function test_validation_rejects_bad_input(): void
    {
        Sanctum::actingAs($this->admin());
        $this->makePost(['slug' => 'da-ton-tai']);

        $this->postJson('/api/admin/blog/posts', ['status' => 'unknown'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'excerpt', 'content', 'status']);

        $this->postJson('/api/admin/blog/posts', $this->validPayload(['slug' => 'da-ton-tai']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        $this->postJson('/api/admin/blog/posts', $this->validPayload([
            'thumbnail_url' => 'javascript:alert(1)',
            'og_image_url' => '/storage/../.env',
            'canonical_url' => 'not a url',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['thumbnail_url', 'og_image_url', 'canonical_url']);
    }

    public function test_admin_can_upload_image_which_is_converted_to_webp(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->admin());

        $response = $this->postJson('/api/admin/blog/uploads', [
            'image' => UploadedFile::fake()->image('cover.jpg', 2400, 1350),
        ])->assertCreated();

        $url = $response->json('data.url');
        $this->assertMatchesRegularExpression('#^/storage/blog/\d{4}/\d{2}/[a-z0-9]+\.webp$#', $url);
        $response->assertJsonPath('data.width', 1920);
        Storage::disk('public')->assertExists(substr($url, strlen('/storage/')));

        $this->postJson('/api/admin/blog/uploads', [
            'image' => UploadedFile::fake()->create('script.php', 10, 'application/x-php'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);
    }

    public function test_preview_renders_markdown(): void
    {
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/admin/blog/posts/preview', ['content' => "## Xin chào\n\nNội dung **đậm**."])
            ->assertOk()
            ->assertJsonPath('data.toc.0.id', 'xin-chao')
            ->assertJsonPath('data.html', "<h2 id=\"xin-chao\">Xin chào</h2>\n<p>Nội dung <strong>đậm</strong>.</p>");
    }

    public function test_category_and_tag_management(): void
    {
        Sanctum::actingAs($this->admin());

        $categoryId = $this->postJson('/api/admin/blog/categories', ['name' => 'Đạo diễn & Visual'])
            ->assertCreated()->assertJsonPath('data.slug', 'dao-dien-visual')->json('data.id');
        $this->postJson('/api/admin/blog/categories', ['name' => 'Đạo diễn & Visual'])->assertUnprocessable();

        $post = $this->makePost(['category_id' => $categoryId]);
        $this->deleteJson("/api/admin/blog/categories/{$categoryId}")->assertOk();
        $this->assertNull($post->fresh()->category_id, 'Xóa danh mục không được xóa bài viết');

        $tagId = $this->postJson('/api/admin/blog/tags', ['name' => 'Phân cảnh'])->assertCreated()->json('data.id');
        $this->putJson("/api/admin/blog/tags/{$tagId}", ['name' => 'Phân cảnh AI'])->assertOk()->assertJsonPath('data.slug', 'phan-canh-ai');
        $this->deleteJson("/api/admin/blog/tags/{$tagId}")->assertOk();
    }

    public function test_login_issues_token_and_rejects_wrong_password(): void
    {
        $admin = $this->admin();

        $this->postJson('/api/auth/login', ['email' => $admin->email, 'password' => 'sai-mat-khau'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $token = $this->postJson('/api/auth/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.is_admin', true)->json('token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', $admin->email);
        $this->withToken($token)->getJson('/api/admin/blog/posts')->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_rate_limited(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $admin->email, 'password' => 'sai'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', ['email' => $admin->email, 'password' => 'password'])->assertStatus(429);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-123', 'role' => 'admin']);

        $this->assertFalse($user->isAdmin());
    }
}

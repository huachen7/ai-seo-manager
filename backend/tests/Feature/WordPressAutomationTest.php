<?php

namespace Tests\Feature;

use App\Domain\Tasks\TaskService;
use App\Domain\WordPress\WordPressAutomation;
use App\Models\ContentDraft;
use App\Models\KeywordPageMapping;
use App\Models\Site;
use App\Models\SiteIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WordPressAutomationTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user): Site
    {
        return Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => '自动化站',
            'url' => 'https://wp.example.com/',
            'normalized_host' => 'wp.example.com',
        ]);
    }

    private function integration(Site $site): SiteIntegration
    {
        return SiteIntegration::query()->create([
            'site_id' => $site->id,
            'provider' => 'wordpress',
            'base_url' => 'https://wp.example.com',
            'username' => 'admin',
            'app_password' => 'abcd efgh ijkl',
            'enabled' => true,
            'auto_apply_low_risk' => true,
            'auto_publish' => true,
            'auto_internal_links' => true,
            'auto_schema' => true,
            'auto_submit_index' => true,
            'indexnow_key' => 'test-indexnow-key',
            'status' => 'connected',
        ]);
    }

    public function test_low_risk_title_change_is_applied_and_rollback_restores_original(): void
    {
        $user = User::factory()->create();
        $site = $this->site($user);
        $this->integration($site);

        Http::fake(function ($request) {
            if ($request->method() === 'GET' && str_contains($request->url(), '/wp-json/wp/v2/posts?slug=')) {
                return Http::response([['id' => 55]]);
            }
            if ($request->method() === 'GET') {
                return Http::response(['id' => 55, 'title' => ['raw' => '旧标题'], 'excerpt' => ['raw' => '旧摘要']]);
            }

            return Http::response(['id' => 55]);
        });

        $task = app(TaskService::class)->propose($site, [
            'type' => 'update_title',
            'target_url' => 'https://wp.example.com/old-post/',
            'new_value' => '新标题',
        ], null, $user->id);

        $this->assertSame('succeeded', $task->status);
        $this->assertTrue((bool) $task->applied_to_origin);
        $this->assertTrue((bool) $task->rollback_supported);
        $this->assertSame('旧标题', $task->payload['wordpress']['before']['title']);
        $this->assertSame(55, $task->payload['wordpress']['post_id']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://wp.example.com/wp-json/wp/v2/posts/55'
            && $request['title'] === '新标题');

        $rolled = app(TaskService::class)->rollback($task);
        $this->assertSame('rolled_back', $rolled->status);
        $this->assertFalse((bool) $rolled->applied_to_origin);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://wp.example.com/wp-json/wp/v2/posts/55'
            && $request['title'] === '旧标题');
    }

    public function test_integration_endpoint_stores_encrypted_password_without_leaking_it(): void
    {
        $user = User::factory()->create(['system_role' => 'super_admin']);
        $site = $this->site($user);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/sites/{$site->id}/integrations/wordpress", [
                'base_url' => 'https://wp.example.com/',
                'username' => 'admin',
                'app_password' => 'abcd efgh ijkl',
                'enabled' => true,
                'auto_apply_low_risk' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.app_password_set', true)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonMissingPath('data.app_password');

        $raw = (string) DB::table('site_integrations')->where('site_id', $site->id)->value('app_password');
        $this->assertStringNotContainsString('abcd efgh ijkl', $raw);
        $this->assertNotNull(app(WordPressAutomation::class)->usable($site));

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/sites/{$site->id}/integrations/wordpress")
            ->assertOk()
            ->assertJsonPath('data.app_password_set', true)
            ->assertJsonMissingPath('data.app_password');
    }

    public function test_publish_draft_writes_post_with_internal_link_schema_and_indexnow(): void
    {
        $user = User::factory()->create();
        $site = $this->site($user);
        $this->integration($site);
        KeywordPageMapping::query()->create([
            'site_id' => $site->id,
            'keyword' => '露营灯',
            'page_url' => 'https://wp.example.com/guides/lamp/',
        ]);
        $draft = ContentDraft::query()->create([
            'site_id' => $site->id,
            'title' => '露营灯怎么选',
            'meta_description' => '露营灯选购要点。',
            'h1' => '露营灯怎么选',
            'body' => '这是一篇关于露营灯的文章，介绍亮度与续航。',
            'primary_keyword' => '露营灯',
            'status' => 'approved',
            'publication_status' => 'awaiting_manual_publish',
            'human_confirmed_at' => now(),
        ]);

        Http::fake([
            'https://wp.example.com/wp-json/wp/v2/posts' => Http::response([
                'id' => 77,
                'link' => 'https://wp.example.com/new-post/',
                'status' => 'publish',
            ]),
            'https://api.indexnow.org/indexnow' => Http::response('', 200),
        ]);

        $result = app(WordPressAutomation::class)->publishDraft($draft, $site);

        $this->assertSame(77, $result['external_post_id']);
        $this->assertSame('https://wp.example.com/new-post/', $result['external_url']);
        $this->assertTrue($result['index_submitted']);
        $this->assertSame('published', $draft->refresh()->publication_status);

        Http::assertSent(fn ($request) => $request->url() === 'https://wp.example.com/wp-json/wp/v2/posts'
            && $request['status'] === 'publish'
            && str_contains((string) $request['content'], '<a href="https://wp.example.com/guides/lamp/">露营灯</a>')
            && str_contains((string) $request['content'], 'application/ld+json'));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.indexnow.org/indexnow'
            && $request['urlList'] === ['https://wp.example.com/new-post/']);
    }
}

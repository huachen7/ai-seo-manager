<?php

namespace Tests\Feature;

use App\Domain\Content\ContentReviewService;
use App\Domain\Gsc\GscAnalyticsRepository;
use App\Domain\Gsc\GscSyncService;
use App\Domain\Gsc\GscTokenVault;
use App\Domain\Gsc\GoogleGscClient;
use App\Domain\Tasks\TaskService;
use App\Models\AiBudget;
use App\Models\ContentDraft;
use App\Models\GscOauthToken;
use App\Models\Site;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GscAndTaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_unbind_destroys_token_and_blocks_google_calls(): void
    {
        $user = User::factory()->create(['system_role' => 'super_admin']);
        $site = Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => 'Token 站',
            'url' => 'https://example.com/',
            'normalized_host' => 'example.com',
            'gsc_status' => 'connected',
        ]);
        SiteSetting::query()->create(['site_id' => $site->id, 'retention_days' => 14]);
        $plain = 'ya29.TEST_TOKEN_SHOULD_NOT_LEAK';
        $token = GscOauthToken::query()->create([
            'site_id' => $site->id,
            'access_token' => $plain,
            'refresh_token' => 'refresh-TEST_TOKEN_SHOULD_NOT_LEAK',
            'status' => 'active',
            'is_demo' => false,
            'scopes' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'expires_at' => now()->addHour(),
        ]);
        $raw = (string) DB::table('gsc_oauth_tokens')->where('id', $token->id)->value('access_token');
        $this->assertStringNotContainsString($plain, $raw);

        $job = app(GscTokenVault::class)->destroyForSite($site->fresh('settings'), $user);
        $this->assertDatabaseCount('gsc_oauth_tokens', 0);
        $this->assertSame('scheduled', $job->status);
        $this->assertStringNotContainsString($plain, (string) DB::table('audit_logs')->value('message'));
        $this->assertStringNotContainsString($plain, json_encode(DB::table('audit_logs')->value('context')));

        $this->expectException(ApiException::class);
        try {
            app(GoogleGscClient::class)->searchAnalytics($site->fresh(), 10);
        } catch (ApiException $e) {
            $this->assertSame('gsc_revoked', $e->errorCode);
            throw $e;
        }
    }

    public function test_upsert_revises_and_sync_marks_truncation(): void
    {
        $user = User::factory()->create();
        $site = Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => '同步站',
            'url' => 'https://demo-fixture.aiseo.internal/',
            'normalized_host' => 'demo-fixture.aiseo.internal',
            'gsc_status' => 'connected',
            'gsc_demo' => true,
            'is_fixture' => true,
        ]);
        SiteSetting::query()->create(['site_id' => $site->id, 'gsc_row_limit' => 10]);
        AiBudget::query()->create(['site_id' => $site->id, 'scope' => 'ai_monthly', 'limit_cents' => 1000]);
        GscOauthToken::query()->create([
            'site_id' => $site->id,
            'access_token' => 'demo:not-a-google-credential',
            'refresh_token' => 'demo:not-a-google-refresh-token',
            'status' => 'active',
            'is_demo' => true,
            'expires_at' => now()->addDay(),
        ]);

        $repo = app(GscAnalyticsRepository::class);
        $row = [
            'date' => '2026-11-01',
            'query' => '帐篷',
            'page' => 'https://demo-fixture.aiseo.internal/guides/tent-guide',
            'country' => 'chn',
            'device' => 'DESKTOP',
            'search_type' => 'web',
            'clicks' => 10,
            'impressions' => 100,
            'position' => 8.2,
        ];
        $this->assertSame('created', $repo->upsert($site->id, $row, true));
        $row['clicks'] = 13;
        $this->assertSame('updated', $repo->upsert($site->id, $row, true));
        $this->assertDatabaseCount('gsc_search_analytics', 1);
        $this->assertDatabaseHas('gsc_search_analytics', ['clicks' => 13, 'revision_count' => 2]);

        $log = app(GscSyncService::class)->sync($site->fresh('settings'));
        $this->assertTrue((bool) $log->is_truncated);
        $this->assertSame('row_limit', $log->truncated_reason);
    }

    public function test_rejected_suggestion_is_not_created_again(): void
    {
        $user = User::factory()->create();
        $site = Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => '任务站',
            'url' => 'https://example.com/',
            'normalized_host' => 'example.com',
            'execution_mode' => 'review',
        ]);
        $service = app(TaskService::class);
        $action = [
            'type' => 'update_title',
            'target_url' => 'https://example.com/a',
            'issue_code' => 'TITLE_MISSING',
            'title' => '补标题',
        ];
        $task = $service->propose($site, $action, null, $user->id);
        $service->reject($task, $user, '不采纳');

        $this->expectException(ApiException::class);
        try {
            $service->propose($site, $action, null, $user->id);
        } catch (ApiException $e) {
            $this->assertSame('duplicate_strategy_suggestion', $e->errorCode);
            $this->assertSame(1, \App\Models\AutomationTask::query()->count());
            throw $e;
        }
    }

    public function test_writer_cannot_be_the_only_review_gate(): void
    {
        $user = User::factory()->create();
        $site = Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => '内容站',
            'url' => 'https://example.com/',
            'normalized_host' => 'example.com',
        ]);
        $draft = ContentDraft::query()->create([
            'site_id' => $site->id,
            'title' => '没有目标词',
            'h1' => '另一件事',
            'body' => '最新的 2019 年说法完全免费，起步价也没给来源链接。',
            'primary_keyword' => '帐篷推荐',
            'writer_model_id' => 11,
            'auto_publish' => false,
            'publication_status' => 'not_published',
        ]);
        $service = app(ContentReviewService::class);
        try {
            $service->assertIndependent('content_writer', 'content_writer', 11, 11);
            $this->fail('writer self review should fail');
        } catch (ApiException $e) {
            $this->assertSame('content_review_required', $e->errorCode);
        }
        try {
            $service->assertIndependent('content_writer', 'content_reviewer', 11, 11);
            $this->fail('same model should fail');
        } catch (ApiException $e) {
            $this->assertSame('content_review_required', $e->errorCode);
        }

        $review = $service->store($site, $draft, null, 'pass', [], null);
        $this->assertFalse((bool) $review->self_review_accepted);
        $this->assertSame('content_reviewer', $review->reviewer_role);
        $this->assertSame('content_writer', $review->writer_role);
        $this->assertNull($review->reviewer_model_id);
        $this->assertNotSame('pass', $review->verdict);
        $this->assertStringContainsString('不保证内容属实', $review->disclaimer);
        $this->assertNotEmpty($review->rule_findings);
    }
}

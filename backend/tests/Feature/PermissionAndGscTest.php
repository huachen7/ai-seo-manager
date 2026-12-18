<?php

namespace Tests\Feature;

use App\Domain\Gsc\GscTokenVault;
use App\Models\GscOauthToken;
use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermissionAndGscTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $owner, string $host): Site
    {
        return Site::query()->create([
            'owner_user_id' => $owner->id,
            'name' => $host,
            'url' => 'https://'.$host.'/',
            'normalized_host' => $host,
        ]);
    }

    public function test_site_data_is_isolated_between_users(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $siteA = $this->site($ownerA, 'a.example.com');
        SiteMember::query()->create(['site_id' => $siteA->id, 'user_id' => $ownerA->id, 'role' => 'owner']);

        Sanctum::actingAs($ownerB);
        $this->getJson('/api/v1/sites/'.$siteA->id.'/overview')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden_site');
    }

    public function test_gsc_properties_reports_unconfigured_without_oauth_client(): void
    {
        config(['aiseo.google_client_id' => null]);
        $admin = User::factory()->create(['system_role' => 'super_admin']);
        $site = $this->site($admin, 'b.example.com');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/sites/'.$site->id.'/gsc/properties')
            ->assertOk()
            ->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.properties', []);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create(['email' => 'rate@example.com', 'password' => 'correct-password']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertStatus(401);
        }
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_expired_token_is_refreshed_before_google_call(): void
    {
        config([
            'aiseo.google_client_id' => 'client-id',
            'aiseo.google_client_secret' => 'client-secret',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'refreshed-token', 'expires_in' => 3600]),
        ]);
        $user = User::factory()->create();
        $site = $this->site($user, 'refresh.example.com');
        GscOauthToken::query()->create([
            'site_id' => $site->id,
            'access_token' => 'stale-token',
            'refresh_token' => 'refresh-ok',
            'status' => 'active',
            'is_demo' => false,
            'expires_at' => now()->subMinutes(5),
        ]);

        $plain = app(GscTokenVault::class)->requireActivePlaintext($site->fresh());
        $this->assertSame('refreshed-token', $plain);
        $this->assertDatabaseHas('gsc_oauth_tokens', ['site_id' => $site->id, 'status' => 'active']);
    }
}

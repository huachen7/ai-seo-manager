<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Site;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GrowthModulesTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
    {
        $user = User::factory()->create(['system_role' => 'super_admin']);
        $site = Site::query()->create([
            'owner_user_id' => $user->id,
            'name' => '增长站',
            'url' => 'https://example.com/',
            'normalized_host' => 'example.com',
        ]);
        SiteSetting::query()->create(['site_id' => $site->id]);

        return [$user, $site];
    }

    public function test_backlinks_are_derived_from_crawled_external_links(): void
    {
        [$user, $site] = $this->context();
        Page::query()->create([
            'site_id' => $site->id,
            'url' => 'https://example.com/a',
            'url_hash' => hash('sha256', 'https://example.com/a'),
            'external_links' => ['https://partner.com/x', ['url' => 'https://news.com/y']],
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/v1/sites/{$site->id}/backlinks");
        $response->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.domains.0.domain', 'partner.com');
    }

    public function test_pagespeed_returns_real_scores_from_api(): void
    {
        [$user, $site] = $this->context();
        Http::fake([
            'www.googleapis.com/pagespeedonline/*' => Http::response([
                'lighthouseResult' => [
                    'categories' => [
                        'performance' => ['score' => 0.91],
                        'accessibility' => ['score' => 0.88],
                        'best-practices' => ['score' => 0.95],
                        'seo' => ['score' => 1.0],
                    ],
                    'audits' => [
                        'first-contentful-paint' => ['displayValue' => '1.2 s'],
                    ],
                ],
            ]),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/sites/{$site->id}/pagespeed?strategy=mobile");
        $response->assertOk()
            ->assertJsonPath('data.scores.performance', 91)
            ->assertJsonPath('data.scores.seo', 100)
            ->assertJsonPath('data.vitals.first_contentful_paint', '1.2 s');
    }

    public function test_ga4_and_serp_configs_are_saved_without_leaking_keys(): void
    {
        [$user, $site] = $this->context();

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/sites/{$site->id}/ga4", ['property_id' => '123456789'])
            ->assertOk()
            ->assertJsonPath('data.property_id', '123456789');

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/sites/{$site->id}/serp", ['api_key' => 'secret-key', 'cx' => 'cx-123'])
            ->assertOk()
            ->assertJsonPath('data.has_key', true)
            ->assertJsonPath('data.cx', 'cx-123')
            ->assertJsonMissingPath('data.api_key');

        $raw = (string) \Illuminate\Support\Facades\DB::table('site_settings')->where('site_id', $site->id)->value('serp_api_key');
        $this->assertStringNotContainsString('secret-key', $raw);
    }
}

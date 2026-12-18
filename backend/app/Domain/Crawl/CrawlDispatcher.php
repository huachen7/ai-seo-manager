<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

use App\Domain\Security\SsrfGuard;
use App\Models\CrawlJob;
use App\Models\Site;
use App\Models\SiteJobLock;
use App\Support\ApiException;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

final class CrawlDispatcher
{
    public function __construct(private readonly SsrfGuard $ssrf) {}

    public function enqueue(Site $site): CrawlJob
    {
        $held = SiteJobLock::query()->where('site_id', $site->id)->where('job_type', 'full_crawl')->exists();
        if ($held) {
            throw new ApiException('job_already_running', '该站点已有进行中的抓取', 409);
        }

        $fixture = (bool) $site->is_fixture;
        if (! $fixture) {
            $verified = in_array($site->ownership_method, ['dns_txt', 'html_file'], true)
                || ($site->gsc_status === 'connected' && ! $site->gsc_demo);
            if (! $verified) {
                throw new ApiException('verification_required', '真实站点需要 GSC 绑定或 DNS/HTML 验证后才能抓取。演示样本不能当作所有权证明。', 409);
            }
            $this->ssrf->assertPublicHttpUrl($site->url);
        }

        $job = CrawlJob::query()->create([
            'site_id' => $site->id,
            'contract_job_id' => (string) Str::uuid(),
            'type' => 'crawl_batch',
            'status' => 'queued',
            'max_pages' => (int) ($site->settings?->crawl_max_pages ?? 50),
            'is_fixture' => $fixture,
        ]);
        SiteJobLock::query()->create([
            'site_id' => $site->id,
            'job_type' => 'full_crawl',
            'job_id' => $job->contract_job_id,
            'status' => 'running',
            'acquired_at' => now(),
            'heartbeat_at' => now(),
        ]);

        $secret = (string) config('aiseo.worker_hmac_secret');
        if ($secret === '') {
            throw new ApiException('validation_error', '未配置 WORKER_HMAC_SECRET');
        }
        $envelope = (new SignedEnvelope($secret))->sign([
            'contract_version' => '1.0',
            'job_id' => $job->contract_job_id,
            'site_id' => $site->id,
            'type' => 'crawl_batch',
            'payload' => [
                'seed_urls' => [$site->url],
                'max_pages' => $job->max_pages,
                'render_mode' => 'auto',
                'fixture' => $fixture,
                'delay_ms' => (int) ($site->settings?->crawl_delay_ms ?? 200),
            ],
            'issued_at' => now()->toIso8601String(),
            'expires_at' => now()->addSeconds((int) config('aiseo.worker_job_ttl_seconds'))->toIso8601String(),
        ]);
        Redis::connection('shared')->lPush(
            config('aiseo.redis_prefix').'py:jobs',
            json_encode($envelope, JSON_UNESCAPED_UNICODE),
        );

        return $job;
    }
}

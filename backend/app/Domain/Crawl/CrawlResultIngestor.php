<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

use App\Jobs\RunSeoAuditJob;
use App\Models\CrawlJob;
use App\Models\CrawlSitemap;
use App\Models\Page;
use App\Models\SiteJobLock;
use Illuminate\Support\Facades\Redis;

final class CrawlResultIngestor
{
    public function drain(int $limit = 20): int
    {
        $secret = (string) config('aiseo.worker_hmac_secret');
        if ($secret === '') {
            return 0;
        }
        $signer = new SignedEnvelope($secret);
        $count = 0;
        $key = config('aiseo.redis_prefix').'py:results';
        while ($count < $limit) {
            $raw = Redis::connection('shared')->rPop($key);
            if (! is_string($raw) || $raw === '') {
                break;
            }
            $count++;
            $message = json_decode($raw, true);
            if (! is_array($message) || ! $signer->verify($message)) {
                continue;
            }
            $this->ingest($message);
        }

        return $count;
    }

    /** @param array<string, mixed> $message */
    public function ingest(array $message): void
    {
        $job = CrawlJob::query()->where('contract_job_id', $message['job_id'] ?? '')->first();
        if ($job === null || $job->status === 'succeeded') {
            return;
        }
        if (($message['site_id'] ?? null) !== $job->site_id) {
            $job->forceFill(['status' => 'failed', 'error' => '结果站点与任务不一致'])->save();

            return;
        }

        $pages = $message['pages'] ?? [];
        if (is_array($pages)) {
            foreach ($pages as $page) {
                if (is_array($page)) {
                    $this->upsertPage($job->site_id, $page);
                }
            }
        }
        foreach ($message['sitemaps'] ?? [] as $sitemap) {
            if (! is_string($sitemap) || $sitemap === '') {
                continue;
            }
            CrawlSitemap::query()->updateOrCreate(
                ['site_id' => $job->site_id, 'url' => $sitemap],
                ['last_seen_at' => now(), 'url_count' => (int) ($message['stats']['fetched'] ?? 0)],
            );
        }

        $stats = is_array($message['stats'] ?? null) ? $message['stats'] : [];
        $job->forceFill([
            'status' => ($message['status'] ?? '') === 'failed' ? 'failed' : 'succeeded',
            'pages_fetched' => (int) ($stats['fetched'] ?? (is_array($pages) ? count($pages) : 0)),
            'pages_failed' => (int) ($stats['failed'] ?? 0),
            'progress' => 100,
            'stats_json' => $stats,
            'error' => isset($message['errors'][0]['message']) ? (string) $message['errors'][0]['message'] : null,
            'finished_at' => now(),
        ])->save();
        SiteJobLock::query()->where('site_id', $job->site_id)->where('job_type', 'full_crawl')->delete();
        RunSeoAuditJob::dispatch($job->site_id);
    }

    /** @param array<string, mixed> $page */
    private function upsertPage(int $siteId, array $page): void
    {
        $url = (string) ($page['url'] ?? '');
        if ($url === '') {
            return;
        }
        Page::query()->updateOrCreate(
            ['site_id' => $siteId, 'url_hash' => hash('sha256', $url)],
            [
                'url' => $url,
                'http_status' => (int) ($page['http_status'] ?? 0),
                'final_url' => $page['final_url'] ?? $url,
                'redirect_chain' => $page['redirect_chain'] ?? [],
                'title' => $page['title'] ?? null,
                'meta_description' => $page['meta_description'] ?? null,
                'h1' => $page['h1'] ?? [],
                'headings' => $page['headings'] ?? [],
                'canonical' => $page['canonical'] ?? null,
                'robots_meta' => $page['robots_meta'] ?? null,
                'word_count' => (int) ($page['word_count'] ?? 0),
                'content_hash' => $page['content_hash'] ?? null,
                'images' => $page['images'] ?? [],
                'internal_links' => $page['internal_links'] ?? [],
                'external_links' => $page['external_links'] ?? [],
                'schema_raw' => $page['schema_json'] ?? null,
                'hreflang' => $page['hreflang'] ?? [],
                'in_sitemap' => (bool) ($page['in_sitemap'] ?? false),
                'robots_blocked' => (bool) ($page['robots_blocked'] ?? false),
                'depth' => (int) ($page['depth'] ?? 0),
                'is_important' => (bool) ($page['important'] ?? false),
                'render_mode' => $page['render_mode'] ?? 'http',
                'response_time_ms' => $page['response_time_ms'] ?? null,
                'last_crawled_at' => now(),
            ],
        );
    }
}

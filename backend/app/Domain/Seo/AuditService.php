<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Models\Page;
use App\Models\SeoAudit;
use App\Models\SeoIssue;
use App\Models\Site;
use App\Models\SiteJobLock;
use App\Support\ApiException;

final class AuditService
{
    public function run(Site $site): SeoAudit
    {
        if (SiteJobLock::query()->where('site_id', $site->id)->where('job_type', 'tech_audit')->exists()) {
            throw new ApiException('job_already_running', '技术检测已在运行', 409);
        }
        SiteJobLock::query()->create([
            'site_id' => $site->id,
            'job_type' => 'tech_audit',
            'job_id' => (string) $site->id,
            'status' => 'running',
            'acquired_at' => now(),
            'heartbeat_at' => now(),
        ]);

        try {
            $thresholds = $site->settings?->thresholds_json ?? [];
            $engine = new RuleEngine(is_array($thresholds) ? $thresholds : []);
            $pages = Page::query()->where('site_id', $site->id)->get()->map(fn (Page $page) => [
                'url' => $page->url,
                'http_status' => $page->http_status,
                'title' => $page->title,
                'meta_description' => $page->meta_description,
                'h1' => $page->h1 ?? [],
                'headings' => $page->headings ?? [],
                'canonical' => $page->canonical,
                'robots_meta' => $page->robots_meta,
                'word_count' => $page->word_count,
                'images' => $page->images ?? [],
                'internal_links' => $page->internal_links ?? [],
                'redirect_chain' => $page->redirect_chain ?? [],
                'schema_json' => $page->schema_raw,
                'hreflang' => $page->hreflang ?? [],
                'in_sitemap' => $page->in_sitemap,
                'robots_blocked' => $page->robots_blocked,
                'depth' => $page->depth,
                'important' => $page->is_important,
                'final_url' => $page->final_url ?: $page->url,
            ])->all();
            $issues = $engine->evaluate([
                'host' => $site->normalized_host,
                'prefer_https' => $site->prefer_https,
                'prefer_www' => $site->prefer_www,
            ], $pages);
            $score = $engine->score($issues);
            $audit = SeoAudit::query()->create([
                'site_id' => $site->id,
                'status' => 'completed',
                'score' => $score['score'],
                'module_scores' => $score['modules'],
                'issue_count' => $score['issue_count'],
                'finished_at' => now(),
            ]);
            SeoIssue::query()->where('site_id', $site->id)->where('status', 'open')->delete();
            $byUrl = Page::query()->where('site_id', $site->id)->get()->keyBy('url');
            foreach ($issues as $issue) {
                SeoIssue::query()->create([
                    'site_id' => $site->id,
                    'audit_id' => $audit->id,
                    'page_id' => $byUrl[$issue['url']]->id ?? null,
                    'code' => $issue['code'],
                    'severity' => $issue['severity'],
                    'module' => $issue['module'],
                    'url' => $issue['url'],
                    'evidence' => $issue['evidence'],
                    'suggested_action_type' => $issue['suggested_action_type'],
                    'status' => 'open',
                ]);
            }

            return $audit;
        } finally {
            SiteJobLock::query()->where('site_id', $site->id)->where('job_type', 'tech_audit')->delete();
        }
    }
}

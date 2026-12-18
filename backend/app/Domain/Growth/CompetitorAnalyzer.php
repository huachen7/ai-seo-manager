<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Domain\Security\SsrfGuard;
use App\Models\Competitor;
use App\Models\Site;
use App\Support\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class CompetitorAnalyzer
{
    public function __construct(private readonly SsrfGuard $ssrf) {}

    public function analyze(Site $site, string $url, ?string $label = null): Competitor
    {
        $url = rtrim(trim($url), '/');
        $this->ssrf->assertPublicHttpUrl($url);
        try {
            $response = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'AI-SEO-Manager/1.0 (+competitor-check)'])
                ->get($url);
        } catch (ConnectionException $e) {
            throw new ApiException('competitor_unreachable', '无法抓取竞品页面：'.$e->getMessage(), 422);
        }
        if (! $response->successful()) {
            throw new ApiException('competitor_unreachable', '竞品页面返回 HTTP '.$response->status(), 422);
        }
        $html = $response->body();
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        $title = '';
        $titleNode = $doc->getElementsByTagName('title')->item(0);
        if ($titleNode !== null) {
            $title = trim($titleNode->textContent);
        }
        $description = '';
        foreach ($doc->getElementsByTagName('meta') as $meta) {
            if (strtolower((string) $meta->getAttribute('name')) === 'description') {
                $description = trim((string) $meta->getAttribute('content'));
                break;
            }
        }
        $h1 = [];
        foreach ($doc->getElementsByTagName('h1') as $node) {
            $text = trim($node->textContent);
            if ($text !== '') {
                $h1[] = $text;
            }
            if (count($h1) >= 5) {
                break;
            }
        }
        $text = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $html) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        $wordCount = preg_match_all('/[A-Za-z0-9]+/u', $text) + preg_match_all('/[\x{4e00}-\x{9fff}]/u', $text);

        return Competitor::query()->updateOrCreate(
            ['site_id' => $site->id, 'url' => $url],
            [
                'label' => $label ?: (string) (parse_url($url, PHP_URL_HOST) ?: $url),
                'title' => $title !== '' ? mb_substr($title, 0, 250) : null,
                'meta_description' => $description !== '' ? mb_substr($description, 0, 990) : null,
                'h1' => $h1,
                'word_count' => (int) $wordCount,
                'has_schema' => str_contains($html, 'application/ld+json'),
                'last_checked_at' => now(),
            ],
        );
    }
}

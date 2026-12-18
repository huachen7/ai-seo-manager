<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Support\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PageSpeedClient
{
    /** @return array<string, mixed> */
    public function run(string $url, string $strategy = 'mobile'): array
    {
        $strategy = in_array($strategy, ['mobile', 'desktop'], true) ? $strategy : 'mobile';
        $endpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'
            .'url='.rawurlencode($url)
            .'&strategy='.$strategy
            .'&category=performance&category=seo&category=accessibility&category=best-practices';
        try {
            $response = Http::timeout(60)->get($endpoint);
        } catch (ConnectionException $e) {
            throw new ApiException('pagespeed_unreachable', '无法连接 PageSpeed Insights：'.$e->getMessage(), 422);
        }
        if (! $response->successful()) {
            $message = $response->json('error.message');
            throw new ApiException(
                'pagespeed_failed',
                is_string($message) && $message !== '' ? $message : 'PageSpeed 检测失败（HTTP '.$response->status().'）',
                422,
            );
        }
        $data = $response->json();
        $categories = $data['lighthouseResult']['categories'] ?? [];
        $audits = $data['lighthouseResult']['audits'] ?? [];

        return [
            'url' => $url,
            'strategy' => $strategy,
            'scores' => [
                'performance' => $this->score($categories, 'performance'),
                'accessibility' => $this->score($categories, 'accessibility'),
                'best_practices' => $this->score($categories, 'best-practices'),
                'seo' => $this->score($categories, 'seo'),
            ],
            'vitals' => [
                'first_contentful_paint' => $audits['first-contentful-paint']['displayValue'] ?? null,
                'largest_contentful_paint' => $audits['largest-contentful-paint']['displayValue'] ?? null,
                'total_blocking_time' => $audits['total-blocking-time']['displayValue'] ?? null,
                'cumulative_layout_shift' => $audits['cumulative-layout-shift']['displayValue'] ?? null,
                'speed_index' => $audits['speed-index']['displayValue'] ?? null,
            ],
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    private function score(array $categories, string $key): ?int
    {
        $score = $categories[$key]['score'] ?? null;

        return is_numeric($score) ? (int) round(((float) $score) * 100) : null;
    }
}

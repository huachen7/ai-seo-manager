<?php

declare(strict_types=1);

namespace App\Domain\Gsc;

use App\Models\Site;
use App\Support\ApiException;
use Illuminate\Support\Facades\Http;

/** Real Search Console client. Pagination stops at the configured row cap and reports truncation. */
final class GoogleGscClient
{
    public function __construct(private readonly GscTokenVault $vault) {}

    /** 列出该账号在 Search Console 中已验证的站点。@return list<array{site_url: string, permission_level: string|null}> */
    public function listSites(Site $site): array
    {
        $token = $this->vault->requireActivePlaintext($site);
        $response = Http::withToken($token)
            ->timeout(30)
            ->get('https://searchconsole.googleapis.com/webmasters/v3/sites');

        if ($response->status() === 401) {
            throw new ApiException('gsc_token_expired', 'Google 授权已失效，请重新连接', 409);
        }
        if (! $response->successful()) {
            throw new ApiException('gsc_api_error', '无法读取 Search Console 站点列表', 502, [
                'status' => $response->status(),
            ]);
        }

        return array_map(fn (array $entry) => [
            'site_url' => (string) ($entry['siteUrl'] ?? ''),
            'permission_level' => $entry['permissionLevel'] ?? null,
        ], $response->json('siteEntry') ?? []);
    }

    /** @return list<array<string, mixed>> */
    public function searchAnalytics(Site $site, int $rowLimit): array
    {
        $token = $this->vault->requireActivePlaintext($site);
        $property = $site->gscProperty?->property_uri;
        if (! is_string($property) || $property === '') {
            throw new ApiException('gsc_revoked', '没有绑定中的 Property', 409);
        }

        $end = now()->subDays(3)->toDateString();
        $start = now()->subDays(30)->toDateString();
        $rows = [];
        $startRow = 0;
        $pageSize = 1000;

        while (count($rows) < $rowLimit) {
            $response = Http::withToken($token)
                ->timeout(30)
                ->post('https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($property).'/searchAnalytics/query', [
                    'startDate' => $start,
                    'endDate' => $end,
                    'dimensions' => ['date', 'query', 'page', 'device', 'country'],
                    'rowLimit' => min($pageSize, $rowLimit - count($rows)),
                    'startRow' => $startRow,
                    'type' => 'web',
                ]);

            if ($response->status() === 401) {
                throw new ApiException('gsc_token_expired', 'Google 授权已失效，请重新连接', 409);
            }
            if (! $response->successful()) {
                throw new ApiException('gsc_api_error', 'Search Console 请求失败', 502, [
                    'status' => $response->status(),
                ]);
            }

            $batch = $response->json('rows') ?? [];
            if ($batch === []) {
                break;
            }
            foreach ($batch as $row) {
                $keys = $row['keys'] ?? [];
                $rows[] = [
                    'date' => $keys[0] ?? $start,
                    'query' => $keys[1] ?? '',
                    'page' => $keys[2] ?? '',
                    'device' => $keys[3] ?? 'DESKTOP',
                    'country' => $keys[4] ?? 'chn',
                    'search_type' => 'web',
                    'clicks' => (int) round($row['clicks'] ?? 0),
                    'impressions' => (int) round($row['impressions'] ?? 0),
                    'position' => (float) ($row['position'] ?? 0),
                ];
            }
            $startRow += count($batch);
            if (count($batch) < $pageSize) {
                break;
            }
        }

        return $rows;
    }
}

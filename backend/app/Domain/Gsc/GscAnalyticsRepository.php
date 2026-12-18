<?php

declare(strict_types=1);

namespace App\Domain\Gsc;

use App\Models\GscSearchAnalytic;

final class GscAnalyticsRepository
{
    /** @param array<string, mixed> $row */
    public function upsert(int $siteId, array $row, bool $demo): string
    {
        $hash = hash('sha256', implode('|', [
            (string) $row['date'],
            (string) $row['query'],
            (string) $row['page'],
            (string) ($row['country'] ?? 'chn'),
            (string) ($row['device'] ?? 'DESKTOP'),
            (string) ($row['search_type'] ?? 'web'),
        ]));

        $existing = GscSearchAnalytic::query()
            ->where('site_id', $siteId)
            ->where('dimension_hash', $hash)
            ->first();

        $clicks = (int) $row['clicks'];
        $impressions = (int) $row['impressions'];
        $position = round((float) $row['position'], 2);
        $ctr = $impressions > 0 ? round($clicks / $impressions, 6) : 0;

        if ($existing === null) {
            GscSearchAnalytic::query()->create([
                'site_id' => $siteId,
                'date' => $row['date'],
                'query' => $row['query'],
                'page' => $row['page'],
                'country' => $row['country'] ?? 'chn',
                'device' => $row['device'] ?? 'DESKTOP',
                'search_type' => $row['search_type'] ?? 'web',
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $ctr,
                'position' => $position,
                'dimension_hash' => $hash,
                'revision_count' => 1,
                'is_demo' => $demo,
                'synced_at' => now(),
            ]);

            return 'created';
        }

        $changed = (int) $existing->clicks !== $clicks
            || (int) $existing->impressions !== $impressions
            || (float) $existing->position !== $position;
        $existing->fill([
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $ctr,
            'position' => $position,
            'is_demo' => $demo,
            'synced_at' => now(),
        ]);
        if ($changed) {
            $existing->revision_count = (int) $existing->revision_count + 1;
        }
        $existing->save();

        return $changed ? 'updated' : 'same';
    }
}

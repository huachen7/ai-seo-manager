<?php

declare(strict_types=1);

namespace App\Domain\Gsc;

use Carbon\CarbonImmutable;

/** Labeled sample rows. Not a live Google response and not a keyword universe. */
final class DemoGscDataset
{
    /** @return list<array<string, mixed>> */
    public static function rows(?CarbonImmutable $asOf = null, int $revisionPass = 0): array
    {
        $asOf ??= CarbonImmutable::now();
        $end = $asOf->subDays(3)->startOfDay();
        $start = $end->subDays(27);
        $host = 'https://'.config('aiseo.fixture_host');
        $defs = [
            ['query' => '帐篷推荐', 'page' => $host.'/guides/tent-guide', 'impr' => 430, 'clicks' => 6, 'position' => 8.2],
            ['query' => '帐篷推荐', 'page' => $host.'/category/tents', 'impr' => 40, 'clicks' => 1, 'position' => 14.0],
            ['query' => '露营睡袋', 'page' => $host.'/guides/sleeping-bag', 'impr' => 180, 'clicks' => 2, 'position' => 18.5],
            ['query' => '北境户外', 'page' => $host.'/', 'impr' => 90, 'clicks' => 40, 'position' => 1.3],
            ['query' => '露营灯', 'page' => $host.'/product/lantern', 'impr' => 70, 'clicks' => 8, 'position' => 11.0, 'drop' => true],
        ];

        $rows = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $ageFromEnd = intdiv(abs($end->getTimestamp() - $day->getTimestamp()), 86400);
            foreach ($defs as $def) {
                $clicks = (int) $def['clicks'];
                if (! empty($def['drop'])) {
                    $clicks = $ageFromEnd < 7 ? 2 : ($ageFromEnd < 14 ? 20 : 8);
                }
                if ($revisionPass > 0 && $def['query'] === '帐篷推荐' && $def['page'] === $host.'/guides/tent-guide' && $day->equalTo($end)) {
                    $clicks += 3;
                }
                $rows[] = [
                    'date' => $day->toDateString(),
                    'query' => $def['query'],
                    'page' => $def['page'],
                    'country' => 'chn',
                    'device' => 'DESKTOP',
                    'search_type' => 'web',
                    'clicks' => $clicks,
                    'impressions' => (int) $def['impr'],
                    'position' => (float) $def['position'],
                ];
            }
        }

        return $rows;
    }
}

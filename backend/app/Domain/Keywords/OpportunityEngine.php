<?php

declare(strict_types=1);

namespace App\Domain\Keywords;

/**
 * GSC-only opportunity rules. Missing queries are not treated as zero demand.
 * Search volume is never invented.
 */
final class OpportunityEngine
{
    /** @param array<string, int|float> $thresholds */
    public function __construct(private array $thresholds = [])
    {
        $this->thresholds = array_merge([
            'low_ctr_impressions' => 1000,
            'low_ctr_max' => 0.02,
            'low_ctr_position_max' => 15,
            'striking_impressions' => 200,
            'striking_position_min' => 8,
            'striking_position_max' => 20,
            'click_drop_ratio' => 0.4,
            'click_drop_min_previous' => 30,
        ], $thresholds);
    }

    /**
     * @param list<array<string, mixed>> $rows date, query, page, clicks, impressions, position
     * @return list<array<string, mixed>>
     */
    public function evaluate(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $query = trim((string) ($row['query'] ?? ''));
            $page = (string) ($row['page'] ?? '');
            if ($query === '' || $page === '') {
                continue;
            }
            $key = mb_strtolower($query).'|'.$page;
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'query' => $query,
                    'page' => $page,
                    'clicks' => 0,
                    'impressions' => 0,
                    'position_weight' => 0.0,
                    'by_day' => [],
                ];
            }
            $clicks = (int) ($row['clicks'] ?? 0);
            $impr = (int) ($row['impressions'] ?? 0);
            $groups[$key]['clicks'] += $clicks;
            $groups[$key]['impressions'] += $impr;
            $groups[$key]['position_weight'] += ((float) ($row['position'] ?? 0)) * max(1, $impr);
            $day = (string) ($row['date'] ?? '');
            if ($day !== '') {
                $groups[$key]['by_day'][$day] = ($groups[$key]['by_day'][$day] ?? 0) + $clicks;
            }
        }

        $byQuery = [];
        foreach ($groups as $group) {
            $byQuery[mb_strtolower($group['query'])][] = $group['page'];
        }

        $out = [];
        foreach ($groups as $group) {
            $impr = $group['impressions'];
            $clicks = $group['clicks'];
            $ctr = $impr > 0 ? $clicks / $impr : null;
            $position = $impr > 0 ? $group['position_weight'] / $impr : null;
            $base = [
                'keyword' => $group['query'],
                'page' => $group['page'],
                'clicks' => $clicks,
                'impressions' => $impr,
                'ctr' => $ctr,
                'position' => $position === null ? null : round($position, 2),
                'search_volume' => null,
                'volume_status' => 'unknown',
                'data_source' => 'gsc',
                'position_kind' => 'gsc_average_position',
            ];

            if ($impr >= (int) $this->thresholds['low_ctr_impressions']
                && $ctr !== null
                && $ctr <= (float) $this->thresholds['low_ctr_max']
                && $position !== null
                && $position <= (float) $this->thresholds['low_ctr_position_max']) {
                $out[] = $base + [
                    'code' => 'HIGH_IMPRESSION_LOW_CTR',
                    'priority' => 'high',
                    'score' => $this->score($impr, $ctr, $position),
                    'reason' => 'GSC 可见数据里展示较高、平均排名在前 '.$this->thresholds['low_ctr_position_max'].'、CTR 偏低。这是 GSC 平均排名，不是实时 SERP 位次。搜索量未知。',
                    'suggested_action' => 'update_title',
                ];
            } elseif ($impr >= (int) $this->thresholds['striking_impressions']
                && $position !== null
                && $position >= (float) $this->thresholds['striking_position_min']
                && $position <= (float) $this->thresholds['striking_position_max']) {
                $out[] = $base + [
                    'code' => 'STRIKING_DISTANCE',
                    'priority' => 'medium',
                    'score' => $this->score($impr, $ctr ?? 0, $position),
                    'reason' => 'GSC 平均排名落在可争取区间。这不是实时 SERP 排名，也不能据此推断未出现的词没有需求。',
                    'suggested_action' => 'expand_content',
                ];
            }

            $drop = $this->clickDrop($group['by_day']);
            if ($drop !== null) {
                $out[] = $base + [
                    'code' => 'CLICK_DROP',
                    'priority' => 'high',
                    'score' => min(100, 50 + (int) round($drop * 50)),
                    'reason' => '近期 GSC 点击相对前一段下降约 '.round($drop * 100).'%。GSC 有延迟，下降不一定由单次修改造成。',
                    'suggested_action' => 'rescan',
                ];
            }

            $pages = array_unique($byQuery[mb_strtolower($group['query'])] ?? []);
            if (count($pages) > 1) {
                $out[] = $base + [
                    'code' => 'QUERY_CANNIBALIZATION',
                    'priority' => 'medium',
                    'score' => 55,
                    'reason' => '当前 GSC 可见数据中，同一查询对应了多个页面。这只说明这些 URL 被观察到，不代表词库已完整。',
                    'suggested_action' => 'add_internal_links',
                ];
            }
        }

        usort($out, fn (array $a, array $b) => ($b['score'] <=> $a['score']));

        return $out;
    }

    public static function intent(string $keyword, string $brand = ''): string
    {
        $text = mb_strtolower($keyword);
        if ($brand !== '' && str_contains($text, mb_strtolower($brand))) {
            return 'navigational';
        }
        if (preg_match('/购买|价格|多少钱|优惠|下单/u', $text)) {
            return 'transactional';
        }
        if (preg_match('/对比|评测|推荐|哪个好/u', $text)) {
            return 'commercial';
        }
        if (preg_match('/怎么|如何|指南|教程|是什么/u', $text)) {
            return 'informational';
        }

        return 'informational';
    }

    /** @param array<string, int> $byDay */
    private function clickDrop(array $byDay): ?float
    {
        if (count($byDay) < 14) {
            return null;
        }
        ksort($byDay);
        $values = array_values($byDay);
        $recent = array_slice($values, -7);
        $previous = array_slice($values, -14, 7);
        $prevSum = array_sum($previous);
        $recentSum = array_sum($recent);
        if ($prevSum < (int) $this->thresholds['click_drop_min_previous'] || $prevSum <= 0) {
            return null;
        }
        $ratio = ($prevSum - $recentSum) / $prevSum;
        if ($ratio < (float) $this->thresholds['click_drop_ratio']) {
            return null;
        }

        return $ratio;
    }

    private function score(int $impressions, float $ctr, float $position): int
    {
        $imprScore = min(40, (int) round(log(max(1, $impressions), 10) * 12));
        $ctrGap = (int) round(max(0, 0.05 - $ctr) * 400);
        $posScore = (int) round(max(0, 20 - $position));

        return max(1, min(100, $imprScore + $ctrGap + $posScore));
    }
}

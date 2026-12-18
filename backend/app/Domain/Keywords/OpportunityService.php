<?php

declare(strict_types=1);

namespace App\Domain\Keywords;

use App\Models\GscSearchAnalytic;
use App\Models\Keyword;
use App\Models\KeywordGroup;
use App\Models\KeywordGroupItem;
use App\Models\KeywordOpportunity;
use App\Models\KeywordPageMapping;
use App\Models\RankingKeyword;
use App\Models\Site;
use App\Models\StrategyMemory;

final class OpportunityService
{
    public function refresh(Site $site): int
    {
        $rows = GscSearchAnalytic::query()->where('site_id', $site->id)->get()->map(fn ($row) => [
            'date' => $row->date instanceof \DateTimeInterface ? $row->date->format('Y-m-d') : (string) $row->date,
            'query' => $row->query,
            'page' => $row->page,
            'clicks' => (int) $row->clicks,
            'impressions' => (int) $row->impressions,
            'position' => (float) $row->position,
        ])->all();
        $configured = $site->settings?->thresholds_json;
        $engine = new OpportunityEngine(is_array($configured) && isset($configured['opportunity']) ? $configured['opportunity'] : config('aiseo.opportunity_thresholds'));
        $found = $engine->evaluate($rows);
        KeywordOpportunity::query()->where('site_id', $site->id)->delete();
        foreach ($found as $item) {
            $fingerprint = hash('sha256', $site->id.'|'.$item['code'].'|'.$item['keyword'].'|'.$item['page']);
            KeywordOpportunity::query()->create([
                'site_id' => $site->id,
                'code' => $item['code'],
                'keyword' => $item['keyword'],
                'page' => $item['page'],
                'clicks' => $item['clicks'],
                'impressions' => $item['impressions'],
                'ctr' => $item['ctr'],
                'position' => $item['position'],
                'score' => $item['score'],
                'priority' => $item['priority'],
                'reason' => $item['reason'],
                'suggested_action' => $item['suggested_action'],
                'data_source' => 'gsc',
                'volume_status' => 'unknown',
                'position_kind' => 'gsc_average_position',
                'is_demo' => (bool) $site->gsc_demo,
                'fingerprint' => $fingerprint,
            ]);
            $keyword = Keyword::query()->updateOrCreate(
                ['site_id' => $site->id, 'keyword' => $item['keyword']],
                [
                    'intent' => OpportunityEngine::intent($item['keyword'], '北境'),
                    'search_volume' => null,
                    'volume_status' => 'unknown',
                    'data_source' => 'gsc',
                    'confidence' => 'observed',
                    'is_predicted' => false,
                    'last_seen_at' => now(),
                ],
            );
            KeywordPageMapping::query()->updateOrCreate(
                ['site_id' => $site->id, 'keyword' => $item['keyword'], 'page_url' => $item['page']],
                ['relation' => 'observed'],
            );
            StrategyMemory::query()->updateOrCreate(
                [
                    'site_id' => $site->id,
                    'memory_type' => 'analyzed_keyword',
                    'fingerprint' => hash('sha256', 'kw|'.$item['keyword']),
                ],
                ['title' => $item['keyword'], 'payload' => ['source' => 'gsc'], 'occurred_at' => now()],
            );
            if (($item['impressions'] ?? 0) >= 1000) {
                RankingKeyword::query()->updateOrCreate(
                    ['site_id' => $site->id, 'keyword' => $item['keyword'], 'country' => 'cn', 'device' => 'DESKTOP'],
                    ['source' => 'gsc_head', 'active' => true, 'note' => '仅跟踪有展示的头部词。未接入第三方 SERP，位置列只会显示 GSC 平均排名。'],
                );
            }
            $group = KeywordGroup::query()->firstOrCreate(
                ['site_id' => $site->id, 'name' => $keyword->intent ?: 'informational'],
                ['intent' => $keyword->intent],
            );
            KeywordGroupItem::query()->firstOrCreate([
                'keyword_group_id' => $group->id,
                'keyword_id' => $keyword->id,
            ]);
        }

        return count($found);
    }
}

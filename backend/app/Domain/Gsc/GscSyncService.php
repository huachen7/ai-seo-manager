<?php

declare(strict_types=1);

namespace App\Domain\Gsc;

use App\Models\GscOauthToken;
use App\Models\GscSyncCursor;
use App\Models\GscSyncLog;
use App\Models\Site;
use App\Support\ApiException;

final class GscSyncService
{
    public function __construct(
        private readonly GscAnalyticsRepository $repository,
        private readonly GoogleGscClient $google,
    ) {}

    public function sync(Site $site, bool $simulateTruncation = false): GscSyncLog
    {
        if ($site->gsc_status === 'revoked') {
            throw new ApiException('gsc_revoked', '授权已撤销，已停止同步', 409);
        }

        $token = GscOauthToken::query()->where('site_id', $site->id)->where('status', 'active')->first();
        if ($token === null) {
            throw new ApiException('gsc_revoked', '没有可用的 Search Console 授权', 409);
        }

        $limit = (int) ($site->settings?->gsc_row_limit ?: config('aiseo.gsc_row_limit'));
        $demo = (bool) $token->is_demo;
        $pass = GscSyncLog::query()->where('site_id', $site->id)->where('status', 'succeeded')->count();

        if ($demo) {
            $rows = DemoGscDataset::rows(revisionPass: $pass);
        } else {
            $rows = $this->google->searchAnalytics($site, $limit);
        }

        $fetched = count($rows);
        $truncated = $simulateTruncation || $fetched > $limit;
        $reason = null;
        if ($simulateTruncation) {
            $reason = 'row_limit';
            $rows = array_slice($rows, 0, max(1, min($limit, (int) floor($fetched / 2))));
        } elseif ($fetched > $limit) {
            $reason = 'row_limit';
            $rows = array_slice($rows, 0, $limit);
        }

        $created = 0;
        $revisions = 0;
        foreach ($rows as $row) {
            $result = $this->repository->upsert($site->id, $row, $demo);
            if ($result === 'created') {
                $created++;
            }
            if ($result === 'updated') {
                $revisions++;
            }
        }

        $dates = array_column($rows, 'date');
        sort($dates);
        $log = GscSyncLog::query()->create([
            'site_id' => $site->id,
            'status' => 'succeeded',
            'date_from' => $dates[0] ?? null,
            'date_to' => $dates === [] ? null : $dates[array_key_last($dates)],
            'is_truncated' => $truncated,
            'truncated_reason' => $reason,
            'rows_fetched' => $fetched,
            'rows_upserted' => count($rows),
            'revisions_applied' => $revisions,
            'is_demo' => $demo,
            'message' => $demo
                ? '演示样本已写入。这不是 Google 的实时响应。GSC 平均排名不是实时 SERP，查询列表也不是完整关键词全集。'
                : 'Search Console 同步完成。数据通常有 2～3 天延迟，后续同步会按唯一键修正迟到修订。',
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        GscSyncCursor::query()->updateOrCreate(
            ['site_id' => $site->id, 'dimension' => 'query_page'],
            ['cursor_date' => $log->date_to],
        );

        return $log;
    }
}

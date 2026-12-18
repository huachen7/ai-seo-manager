<?php

use App\Domain\Crawl\CrawlResultIngestor;
use App\Domain\Gsc\GscSyncService;
use App\Models\GscDataRetentionJob;
use App\Models\GscSearchAnalytic;
use App\Models\Site;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('worker:drain-results {--sleep=1}', function (CrawlResultIngestor $ingestor) {
    $sleep = max(1, (int) $this->option('sleep'));
    while (true) {
        $ingestor->drain(20);
        sleep($sleep);
    }
})->purpose('Consume signed Python crawl results');

Artisan::command('ai:dispatch {--sleep=1}', function () {
    $sleep = max(1, (int) $this->option('sleep'));
    $queue = app(\App\Domain\Ai\AiPriorityQueue::class);
    $orchestrator = app(\App\Domain\Ai\AgentOrchestrator::class);
    while (true) {
        $job = $queue->pop();
        if ($job === null) {
            sleep($sleep);
            continue;
        }
        try {
            $site = Site::query()->find($job['site_id'] ?? 0);
            if ($site !== null && isset($job['role'], $job['input'])) {
                $orchestrator->run($site, $job['role'], $job['priority'] ?? 'P2', $job['input'], 'queue', $job['user_id'] ?? null);
            }
        } finally {
            $queue->finish((int) ($job['site_id'] ?? 0));
        }
    }
})->purpose('Run AI jobs with P0 before P3');

Artisan::command('gsc:purge-revoked', function () {
    $jobs = GscDataRetentionJob::query()->where('status', 'scheduled')->where('purge_after', '<=', now())->get();
    foreach ($jobs as $job) {
        $deleted = GscSearchAnalytic::query()->where('site_id', $job->site_id)->delete();
        $job->forceFill([
            'status' => 'completed',
            'rows_deleted' => $deleted,
            'finished_at' => now(),
        ])->save();
    }
    $this->info('purged '.$jobs->count());
})->purpose('Delete GSC rows after the retention window');

Artisan::command('gsc:sync-due', function (GscSyncService $sync) {
    Site::query()->where('gsc_status', 'connected')->each(function (Site $site) use ($sync) {
        try {
            $sync->sync($site);
        } catch (\Throwable $e) {
            report($e);
        }
    });
})->purpose('Daily Search Console sync');

Artisan::command('schedule:heartbeat', function () {
    file_put_contents(storage_path('framework/scheduler-heartbeat'), (string) time());
    $this->info('ok');
})->purpose('Write scheduler heartbeat');

Schedule::command('gsc:sync-due')->daily();
Schedule::command('gsc:purge-revoked')->hourly();
Schedule::command('schedule:heartbeat')->everyMinute();
Schedule::call(function () {
    \App\Models\SiteJobLock::query()->where('acquired_at', '<', now()->subMinutes(30))->delete();
})->everyFiveMinutes();

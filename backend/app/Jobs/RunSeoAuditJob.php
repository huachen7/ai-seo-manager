<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Seo\AuditService;
use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunSeoAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $siteId)
    {
        $this->onQueue('seo_audit');
    }

    public function handle(AuditService $audits): void
    {
        $site = Site::query()->find($this->siteId);
        if ($site !== null) {
            $audits->run($site);
        }
    }
}

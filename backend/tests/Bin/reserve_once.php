<?php

declare(strict_types=1);

use App\Domain\Ai\BudgetGuardian;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$siteId = (int) ($argv[1] ?? 0);
$cents = (int) ($argv[2] ?? 0);
$id = (string) ($argv[3] ?? '');
$ok = app(BudgetGuardian::class)->reserve($siteId, 'ai_monthly', $cents, $id);
echo $ok ? "1\n" : "0\n";

<?php

namespace Tests\Unit;

use App\Domain\Ai\BudgetGuardian;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BudgetConcurrencyTest extends TestCase
{
    public function test_concurrent_reservations_cannot_all_pass(): void
    {
        $siteId = random_int(800000, 890000);
        $guardian = app(BudgetGuardian::class);
        $guardian->syncLimit($siteId, 'ai_monthly', 500);

        $processes = [];
        for ($i = 0; $i < 20; $i++) {
            $process = new Process([
                PHP_BINARY,
                base_path('tests/Bin/reserve_once.php'),
                (string) $siteId,
                '100',
                'rsv-'.$siteId.'-'.$i,
            ]);
            $process->setTimeout(40);
            $process->start();
            $processes[] = $process;
        }

        $accepted = 0;
        foreach ($processes as $process) {
            $process->wait();
            if (trim($process->getOutput()) === '1') {
                $accepted++;
            }
        }

        $snapshot = $guardian->snapshot($siteId, 'ai_monthly');
        $this->assertSame(5, $accepted, '20 concurrent reserves of 100 against a 500 budget must accept only 5. Output sample: '.$processes[0]->getErrorOutput());
        $this->assertSame(500, $snapshot['reserved']);
        $this->assertLessThan(20, $accepted);
    }
}

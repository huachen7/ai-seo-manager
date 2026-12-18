<?php

namespace Tests\Unit;

use App\Domain\Ai\AiPriorityQueue;
use App\Domain\Ai\ModelRouter;
use App\Support\ApiException;
use Tests\TestCase;

class ModelRouterAndQueueTest extends TestCase
{
    public function test_fallback_without_json_is_rejected(): void
    {
        $router = new ModelRouter;
        $this->expectException(ApiException::class);
        try {
            $router->route([
                [
                    'id' => 2,
                    'model_name' => 'cheap-text',
                    'enabled' => true,
                    'supports_json' => false,
                    'verified_capabilities' => true,
                    'provider_enabled' => true,
                    'health' => 'healthy',
                    'is_demo' => false,
                    'input_price_per_mtok' => 0.1,
                    'output_price_per_mtok' => 0.1,
                ],
            ], ['requires_json' => true, 'estimated_input_tokens' => 100]);
        } catch (ApiException $e) {
            $this->assertSame('model_capability_mismatch', $e->errorCode);
            throw $e;
        }
    }

    public function test_cheaper_capable_model_wins(): void
    {
        $router = new ModelRouter;
        $decision = $router->route([
            [
                'id' => 1,
                'model_name' => 'expensive',
                'enabled' => true,
                'supports_json' => true,
                'verified_capabilities' => true,
                'provider_enabled' => true,
                'health' => 'healthy',
                'is_demo' => false,
                'input_price_per_mtok' => 10,
                'output_price_per_mtok' => 10,
            ],
            [
                'id' => 3,
                'model_name' => 'cheap',
                'enabled' => true,
                'supports_json' => true,
                'verified_capabilities' => true,
                'provider_enabled' => true,
                'health' => 'healthy',
                'is_demo' => false,
                'input_price_per_mtok' => 0.2,
                'output_price_per_mtok' => 0.2,
            ],
        ], ['requires_json' => true, 'estimated_input_tokens' => 200000, 'max_output_tokens' => 1000, 'ceiling_cents' => 5000]);

        $this->assertSame(3, $decision['selected_model_id']);
        $this->assertNotEmpty($decision['reason']);
    }

    public function test_p0_is_popped_before_waiting_p3(): void
    {
        $queue = new AiPriorityQueue;
        $queue->flush();
        for ($i = 0; $i < 30; $i++) {
            $queue->push('P3', ['id' => 'p3-'.$i, 'site_id' => 0]);
        }
        $queue->push('P0', ['id' => 'critical', 'site_id' => 0]);
        $first = $queue->pop();
        $this->assertNotNull($first);
        $this->assertSame('P0', $first['priority']);
        $this->assertSame('critical', $first['id']);
        $queue->flush();
    }
}

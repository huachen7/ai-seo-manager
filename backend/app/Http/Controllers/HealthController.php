<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = ['database' => 'ok', 'redis' => 'ok', 'python_worker' => 'unknown'];
        $ok = true;
        try {
            DB::select('select 1');
        } catch (\Throwable) {
            $checks['database'] = 'fail';
            $ok = false;
        }
        try {
            $redis = Redis::connection('shared');
            $redis->ping();
            $beat = $redis->get(config('aiseo.redis_prefix').'worker:heartbeat');
            $checks['python_worker'] = is_string($beat) && (time() - (int) $beat) < 30 ? 'ok' : 'unknown';
        } catch (\Throwable) {
            $checks['redis'] = 'fail';
            $ok = false;
        }

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $checks,
            'demo' => [
                'gsc' => blank(config('aiseo.google_client_id')),
                'ai' => blank(config('aiseo.ai_keys.openai'))
                    && blank(config('aiseo.ai_keys.deepseek'))
                    && blank(config('aiseo.ai_keys.anthropic'))
                    && blank(config('aiseo.ai_keys.gemini'))
                    && blank(config('aiseo.ai_keys.custom')),
            ],
        ], $ok ? 200 : 503);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/** P0 is always popped before P3/P4 work that is still waiting. */
final class AiPriorityQueue
{
    public const LEVELS = ['P0', 'P1', 'P2', 'P3', 'P4'];

    public function push(string $priority, array $payload): string
    {
        $priority = strtoupper($priority);
        if (! in_array($priority, self::LEVELS, true)) {
            $priority = 'P2';
        }
        $id = (string) ($payload['id'] ?? Str::uuid());
        $payload['id'] = $id;
        $payload['priority'] = $priority;
        $payload['enqueued_at'] = $payload['enqueued_at'] ?? now()->toIso8601String();
        $this->redis()->lPush($this->key($priority), json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $id;
    }

    public function pop(): ?array
    {
        foreach (self::LEVELS as $priority) {
            $raw = $this->redis()->rPop($this->key($priority));
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $job = json_decode($raw, true);
            if (! is_array($job)) {
                continue;
            }
            if ($priority === 'P3') {
                $siteId = (int) ($job['site_id'] ?? 0);
                $max = (int) ($job['content_concurrency'] ?? 2);
                $inflight = (int) $this->redis()->get($this->inflightKey($siteId));
                if ($siteId > 0 && $inflight >= $max) {
                    $this->redis()->lPush($this->key('P3'), $raw);

                    continue;
                }
            }
            $siteId = (int) ($job['site_id'] ?? 0);
            if ($siteId > 0) {
                $this->redis()->incr($this->inflightKey($siteId));
                $this->redis()->expire($this->inflightKey($siteId), 3600);
            }

            return $job;
        }

        return null;
    }

    public function finish(int $siteId): void
    {
        if ($siteId <= 0) {
            return;
        }
        $next = (int) $this->redis()->decr($this->inflightKey($siteId));
        if ($next < 0) {
            $this->redis()->set($this->inflightKey($siteId), 0);
        }
    }

    /** @return array<string, int> */
    public function depth(): array
    {
        $out = [];
        foreach (self::LEVELS as $priority) {
            $out[$priority] = (int) $this->redis()->lLen($this->key($priority));
        }

        return $out;
    }

    public function flush(): void
    {
        foreach (self::LEVELS as $priority) {
            $this->redis()->del($this->key($priority));
        }
    }

    /**
     * Drain waiting jobs in scheduler order. Used by the admin exercise and tests.
     *
     * @return list<array<string, mixed>>
     */
    public function drain(): array
    {
        $items = [];
        while ($job = $this->pop()) {
            $items[] = $job;
            $this->finish((int) ($job['site_id'] ?? 0));
        }

        return $items;
    }

    private function key(string $priority): string
    {
        return config('aiseo.redis_prefix').'aiq:'.$priority;
    }

    private function inflightKey(int $siteId): string
    {
        return config('aiseo.redis_prefix').'aiq:inflight:'.$siteId;
    }

    private function redis(): mixed
    {
        return Redis::connection('shared');
    }
}

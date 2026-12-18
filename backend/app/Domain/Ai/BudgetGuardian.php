<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Support\ApiException;
use Illuminate\Support\Facades\Redis;

/**
 * Atomic budget gate. Redis Lua is the source of truth so concurrent
 * callers cannot all pass on the same remaining budget.
 */
final class BudgetGuardian
{
    private const RESERVE = <<<'LUA'
local spent = tonumber(redis.call('HGET', KEYS[1], 'spent') or '0')
local reserved = tonumber(redis.call('HGET', KEYS[1], 'reserved') or '0')
local limit = tonumber(redis.call('HGET', KEYS[1], 'limit') or '0')
local ceiling = tonumber(ARGV[1])
if ceiling == nil or ceiling <= 0 then
  return 0
end
if redis.call('EXISTS', KEYS[2]) == 1 then
  return 0
end
if (spent + reserved + ceiling) > limit then
  return 0
end
redis.call('HINCRBY', KEYS[1], 'reserved', ceiling)
redis.call('HSET', KEYS[2], 'ceiling', ceiling, 'status', 'reserved', 'budget', KEYS[1])
redis.call('EXPIRE', KEYS[2], 86400)
return 1
LUA;

    private const SETTLE = <<<'LUA'
local status = redis.call('HGET', KEYS[1], 'status')
if status ~= 'reserved' then
  return 0
end
local budget = redis.call('HGET', KEYS[1], 'budget')
local ceiling = tonumber(redis.call('HGET', KEYS[1], 'ceiling') or '0')
local actual = tonumber(ARGV[1])
if actual == nil or actual < 0 then
  actual = 0
end
local reserved = tonumber(redis.call('HGET', budget, 'reserved') or '0')
local nextReserved = reserved - ceiling
if nextReserved < 0 then
  nextReserved = 0
end
redis.call('HSET', budget, 'reserved', nextReserved)
redis.call('HINCRBY', budget, 'spent', actual)
redis.call('HSET', KEYS[1], 'status', 'settled', 'actual', actual)
return 1
LUA;

    private const RELEASE = <<<'LUA'
local status = redis.call('HGET', KEYS[1], 'status')
if status ~= 'reserved' then
  return 0
end
local budget = redis.call('HGET', KEYS[1], 'budget')
local ceiling = tonumber(redis.call('HGET', KEYS[1], 'ceiling') or '0')
local reserved = tonumber(redis.call('HGET', budget, 'reserved') or '0')
local nextReserved = reserved - ceiling
if nextReserved < 0 then
  nextReserved = 0
end
redis.call('HSET', budget, 'reserved', nextReserved)
redis.call('HSET', KEYS[1], 'status', 'released')
return 1
LUA;

    public function syncLimit(int $siteId, string $scope, int $limitCents): void
    {
        $key = $this->budgetKey($siteId, $scope);
        $redis = $this->redis();
        $redis->hSetNx($key, 'spent', 0);
        $redis->hSetNx($key, 'reserved', 0);
        $redis->hSet($key, 'limit', $limitCents);
    }

    public function reserve(int $siteId, string $scope, int $ceilingCents, string $reservationId): bool
    {
        $result = $this->redis()->eval(
            self::RESERVE,
            2,
            $this->budgetKey($siteId, $scope),
            $this->reservationKey($reservationId),
            (string) $ceilingCents,
        );

        return (int) $result === 1;
    }

    public function reserveOrFail(int $siteId, string $scope, int $ceilingCents, string $reservationId): void
    {
        if (! $this->reserve($siteId, $scope, $ceilingCents, $reservationId)) {
            throw new ApiException('budget_exceeded', '预算不足，已拒绝本次 AI 调用', 409, [
                'scope' => $scope,
                'ceiling_cents' => $ceilingCents,
            ]);
        }
    }

    public function settle(string $reservationId, int $actualCents): bool
    {
        return (int) $this->redis()->eval(self::SETTLE, 1, $this->reservationKey($reservationId), (string) $actualCents) === 1;
    }

    public function release(string $reservationId): bool
    {
        return (int) $this->redis()->eval(self::RELEASE, 1, $this->reservationKey($reservationId)) === 1;
    }

    /** @return array{limit: int, spent: int, reserved: int, remaining: int} */
    public function snapshot(int $siteId, string $scope): array
    {
        $raw = $this->redis()->hGetAll($this->budgetKey($siteId, $scope));
        $limit = (int) ($raw['limit'] ?? 0);
        $spent = (int) ($raw['spent'] ?? 0);
        $reserved = (int) ($raw['reserved'] ?? 0);

        return [
            'limit' => $limit,
            'spent' => $spent,
            'reserved' => $reserved,
            'remaining' => max(0, $limit - $spent - $reserved),
        ];
    }

    public function budgetKey(int $siteId, string $scope): string
    {
        return config('aiseo.redis_prefix').'budget:'.$siteId.':'.$scope;
    }

    public function reservationKey(string $reservationId): string
    {
        return config('aiseo.redis_prefix').'budget-rsv:'.$reservationId;
    }

    private function redis(): mixed
    {
        return Redis::connection('shared');
    }
}

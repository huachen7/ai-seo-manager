<?php

declare(strict_types=1);

namespace App\Domain\Gsc;

use App\Models\AuditLog;
use App\Models\GscDataRetentionJob;
use App\Models\GscOauthToken;
use App\Models\GscProperty;
use App\Models\GscSearchAnalytic;
use App\Models\GscSyncLog;
use App\Models\Site;
use App\Models\User;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class GscTokenVault
{
    public function requireActivePlaintext(Site $site): string
    {
        $token = GscOauthToken::query()
            ->where('site_id', $site->id)
            ->where('status', 'active')
            ->first();
        if ($token === null || $token->access_token === null || $token->access_token === '') {
            throw new ApiException('gsc_revoked', 'Google 授权已撤销或 Token 已销毁，已停止调用', 409);
        }
        if ($token->is_demo) {
            throw new ApiException('gsc_demo_token', '当前是演示授权，不能调用真实 Google API', 409);
        }
        if ($token->expires_at !== null && now()->gte($token->expires_at->subMinute())) {
            $this->refresh($token);
        }

        return (string) $token->access_token;
    }

    private function refresh(GscOauthToken $token): void
    {
        if (blank($token->refresh_token) || blank(config('aiseo.google_client_id'))) {
            throw new ApiException('gsc_token_expired', 'Google 授权已过期，请重新连接', 409);
        }
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('aiseo.google_client_id'),
            'client_secret' => config('aiseo.google_client_secret'),
            'refresh_token' => $token->refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        if (! $response->successful() || blank($response->json('access_token'))) {
            throw new ApiException('gsc_token_expired', 'Google 授权刷新失败，请重新连接', 409);
        }
        $token->forceFill([
            'access_token' => (string) $response->json('access_token'),
            'expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600)),
            'last_refreshed_at' => now(),
        ])->save();
    }

    public function destroyForSite(Site $site, ?User $actor): GscDataRetentionJob
    {
        DB::transaction(function () use ($site, $actor): void {
            $ids = GscOauthToken::query()->where('site_id', $site->id)->pluck('id');
            foreach ($ids as $id) {
                DB::table('gsc_oauth_tokens')->where('id', $id)->update([
                    'access_token' => null,
                    'refresh_token' => null,
                    'status' => 'destroyed',
                    'destroyed_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('gsc_oauth_tokens')->where('id', $id)->delete();
            }

            GscProperty::query()->where('site_id', $site->id)->update([
                'status' => 'unbound',
                'unbound_at' => now(),
            ]);
            GscSyncLog::query()
                ->where('site_id', $site->id)
                ->where('status', 'running')
                ->update(['status' => 'cancelled', 'message' => '授权已撤销，同步已停止']);

            $site->forceFill([
                'gsc_status' => 'revoked',
                'gsc_property_id' => null,
                'gsc_demo' => false,
                'ownership_method' => $site->ownership_method === 'gsc_property' ? null : $site->ownership_method,
            ])->save();

            AuditLog::query()->create([
                'user_id' => $actor?->id,
                'site_id' => $site->id,
                'action' => 'gsc.unbind',
                'message' => '已销毁 Google OAuth Token，并安排搜索明细清理',
                'context' => ['token_destroyed' => true, 'tokens' => $ids->count()],
            ]);
        });

        $days = (int) ($site->settings?->retention_days ?? config('aiseo.gsc_retention_days'));

        return GscDataRetentionJob::query()->create([
            'site_id' => $site->id,
            'status' => 'scheduled',
            'purge_after' => now()->addDays($days),
            'rows_targeted' => GscSearchAnalytic::query()->where('site_id', $site->id)->count(),
            'audit_note' => '授权已撤销。Token 已销毁。历史搜索明细将于保留期结束后删除。',
        ]);
    }
}

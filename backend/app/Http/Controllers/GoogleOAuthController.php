<?php

namespace App\Http\Controllers;

use App\Domain\Gsc\GscSyncService;
use App\Domain\Gsc\GoogleGscClient;
use App\Domain\Keywords\OpportunityService;
use App\Models\GscAccount;
use App\Models\GscOauthToken;
use App\Models\GscProperty;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleOAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $cached = Cache::get('oauth:'.$state);
        if (! is_array($cached)) {
            return redirect('/login?oauth=state');
        }
        if (blank(config('aiseo.google_client_id'))) {
            return redirect('/sites/'.$cached['site_id'].'/gsc?oauth=unconfigured');
        }
        $query = http_build_query([
            'client_id' => config('aiseo.google_client_id'),
            'redirect_uri' => config('aiseo.google_redirect_uri'),
            'response_type' => 'code',
            'scope' => config('aiseo.google_scopes'),
            'state' => $state,
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
        ]);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $cached = Cache::pull('oauth:'.$state);
        if (! is_array($cached)) {
            return redirect('/login?oauth=state');
        }
        $site = Site::query()->find($cached['site_id']);
        $user = User::query()->find($cached['user_id']);
        if ($site === null || $user === null || $request->filled('error')) {
            return redirect('/sites/'.($cached['site_id'] ?? '').'/gsc?oauth=denied');
        }
        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $request->query('code'),
            'client_id' => config('aiseo.google_client_id'),
            'client_secret' => config('aiseo.google_client_secret'),
            'redirect_uri' => config('aiseo.google_redirect_uri'),
            'grant_type' => 'authorization_code',
        ]);
        if (! $token->successful()) {
            return redirect('/sites/'.$site->id.'/gsc?oauth=exchange_failed');
        }

        $plainAccess = (string) $token->json('access_token');
        $account = GscAccount::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => 'active',
            'is_demo' => false,
        ]);
        GscOauthToken::query()->create([
            'gsc_account_id' => $account->id,
            'site_id' => $site->id,
            'access_token' => $plainAccess,
            'refresh_token' => $token->json('refresh_token'),
            'expires_at' => now()->addSeconds((int) $token->json('expires_in', 3600)),
            'scopes' => (string) config('aiseo.google_scopes'),
            'status' => 'active',
            'is_demo' => false,
            'last_refreshed_at' => now(),
        ]);
        $site->forceFill(['gsc_status' => 'authorized', 'gsc_demo' => false])->save();

        // 自动匹配并绑定与站点主机一致的 Property，随后立即拉取一次搜索数据。
        try {
            $properties = app(GoogleGscClient::class)->listSites($site->fresh());
            $matched = $this->matchProperty($properties, $site->normalized_host);
            if ($matched === null) {
                return redirect('/sites/'.$site->id.'/gsc?oauth=select_property');
            }
            $property = GscProperty::query()->updateOrCreate(
                ['site_id' => $site->id, 'property_uri' => $matched['site_url']],
                [
                    'gsc_account_id' => $account->id,
                    'property_type' => str_starts_with($matched['site_url'], 'sc-domain:') ? 'domain' : 'url_prefix',
                    'status' => 'bound',
                    'is_demo' => false,
                    'bound_at' => now(),
                    'unbound_at' => null,
                ],
            );
            $site->forceFill([
                'gsc_property_id' => $property->id,
                'gsc_status' => 'connected',
                'ownership_method' => 'gsc_property',
            ])->save();

            app(GscSyncService::class)->sync($site->fresh('settings'));
            app(OpportunityService::class)->refresh($site->fresh('settings'));
        } catch (\Throwable) {
            // 同步失败不阻断授权结果，前端可手动重试。
            return redirect('/sites/'.$site->id.'/gsc?connected=1&sync=retry');
        }

        return redirect('/sites/'.$site->id.'/gsc?connected=1');
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['site_id' => ['required', 'integer']]);
        if (blank(config('aiseo.google_client_id'))) {
            return \App\Support\ApiResponse::error(
                'oauth_unconfigured',
                '未配置 Google OAuth 客户端（GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET），无法连接 Search Console。',
                409,
            );
        }
        $state = Str::random(40);
        Cache::put('oauth:'.$state, [
            'user_id' => $request->user()->id,
            'site_id' => $data['site_id'],
        ], now()->addMinutes(10));

        return \App\Support\ApiResponse::ok([
            'configured' => true,
            'url' => url('/integrations/google/redirect?state='.$state),
        ]);
    }

    /** @param list<array{site_url: string, permission_level: string|null}> $properties */
    private function matchProperty(array $properties, string $host): ?array
    {
        $host = strtolower(trim($host));
        $bare = preg_replace('/^www\./', '', $host);
        foreach ($properties as $property) {
            $uri = strtolower($property['site_url']);
            if (str_starts_with($uri, 'sc-domain:')) {
                $domain = preg_replace('/^www\./', '', substr($uri, strlen('sc-domain:')));
                if ($domain === $bare || str_ends_with($bare, '.'.$domain)) {
                    return $property;
                }

                continue;
            }
            $parsed = parse_url($uri, PHP_URL_HOST);
            if (! is_string($parsed)) {
                continue;
            }
            if (preg_replace('/^www\./', '', strtolower($parsed)) === $bare) {
                return $property;
            }
        }

        return null;
    }
}

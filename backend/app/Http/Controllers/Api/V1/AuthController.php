<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'system_role' => 'user',
        ]);

        return ApiResponse::ok($this->payload($user, $user->createToken('spa')->plainTextToken), status: 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::query()->where('email', $data['email'])->first();
        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            return ApiResponse::error('unauthorized', '邮箱或密码不正确', 401);
        }

        return ApiResponse::ok($this->payload($user, $user->createToken('spa')->plainTextToken));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return ApiResponse::ok(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payload($request->user(), null));
    }

    private function payload(User $user, ?string $token): array
    {
        $sites = $user->system_role === 'super_admin'
            ? Site::query()->orderBy('id')->get()
            : Site::query()->whereIn('id', SiteMember::query()->where('user_id', $user->id)->pluck('site_id'))->get();
        $roles = SiteMember::query()->where('user_id', $user->id)->get()->keyBy('site_id');

        return [
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'system_role' => $user->system_role,
            ],
            'demo' => [
                'gsc' => blank(config('aiseo.google_client_id')),
                'ai' => blank(config('aiseo.ai_keys.openai')) && blank(config('aiseo.ai_keys.deepseek'))
                    && blank(config('aiseo.ai_keys.anthropic')) && blank(config('aiseo.ai_keys.gemini')),
            ],
            'sites' => $sites->map(fn (Site $site) => [
                'id' => $site->id,
                'name' => $site->name,
                'role' => $user->system_role === 'super_admin' ? 'super_admin' : ($roles[$site->id]->role ?? null),
                'gsc_status' => $site->gsc_status,
                'gsc_demo' => $site->gsc_demo,
                'is_fixture' => $site->is_fixture,
            ])->values(),
        ];
    }
}

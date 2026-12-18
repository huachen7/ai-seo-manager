<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Models\Permission;
use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use App\Support\ApiException;

final class SiteAuthorizer
{
    public function allows(User $user, string $permission, ?Site $site = null): bool
    {
        if ($user->system_role === 'super_admin') {
            return true;
        }

        if ($permission === 'sites.create') {
            $roles = SiteMember::query()->where('user_id', $user->id)->pluck('role');
            if ($roles->isEmpty()) {
                return true;
            }

            return $roles->contains('owner');
        }

        if ($permission === 'ai.manage' || $permission === 'settings.manage') {
            return false;
        }

        if ($site === null) {
            return false;
        }

        $role = SiteMember::query()
            ->where('site_id', $site->id)
            ->where('user_id', $user->id)
            ->value('role');
        if (! is_string($role) || $role === '') {
            return false;
        }

        return Permission::query()
            ->where('name', $permission)
            ->whereHas('roles', fn ($q) => $q->where('name', $role))
            ->exists();
    }

    public function authorize(User $user, string $permission, ?Site $site = null): void
    {
        if (! $this->allows($user, $permission, $site)) {
            throw new ApiException('forbidden_site', '没有该站点或操作的权限', 403);
        }
    }
}

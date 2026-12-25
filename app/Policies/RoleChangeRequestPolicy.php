<?php

namespace App\Policies;

use App\Models\RoleChangeRequest;
use App\Models\User;

/**
 * Separation of duties lives here: whoever asked for a change, or is its subject, can never decide it.
 */
class RoleChangeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->has($user, 'role.request_change') || $this->has($user, 'role.approve_change');
    }

    public function create(User $user): bool
    {
        return $this->has($user, 'role.request_change');
    }

    public function approve(User $user, RoleChangeRequest $request): bool
    {
        return $this->has($user, 'role.approve_change')
            && $request->isPending()
            && $user->id !== $request->requested_by
            && $user->id !== $request->target_user_id;
    }

    private function has(User $user, string $permission): bool
    {
        return $user->is_active && $user->hasPermissionTo($permission);
    }
}

<?php

namespace App\Services;

use App\Models\Role;
use App\Models\RoleChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requirement 1.1: documented approval workflow for role changes, separation of duties,
 * and an audit trail for every step. Authorisation of WHO may act is done by the policy;
 * this class enforces WHAT may be requested and applies the change atomically.
 */
class RoleChangeService
{
    /** Roles a branch manager may hand out, always inside the manager's own branch. */
    private const MANAGER_ASSIGNABLE = ['customer', 'order_staff'];

    /** Roles that belong to a branch. */
    private const NEEDS_BRANCH = ['order_staff', 'branch_manager'];

    public function __construct(private TokenService $tokens, private AuditLogger $audit)
    {
    }

    public function submit(User $actor, User $target, Role $to, ?int $branchId, string $justification): RoleChangeRequest
    {
        if ($actor->id === $target->id) {
            $this->fail('target_email', 'You cannot request a role change for your own account.');
        }
        if ($target->role_id === $to->id) {
            $this->fail('role_id', 'That user already has this role.');
        }
        if (RoleChangeRequest::where('target_user_id', $target->id)->where('status', 'pending')->exists()) {
            $this->fail('target_email', 'This user already has a pending role-change request.');
        }

        $actorRole = $actor->role?->name;
        $targetRole = $target->role?->name;

        if ($actorRole === 'branch_manager') {
            // Least privilege: managers move people between customer and staff in their own branch only.
            if (! in_array($to->name, self::MANAGER_ASSIGNABLE, true) || ! in_array($targetRole, self::MANAGER_ASSIGNABLE, true)) {
                $this->fail('role_id', 'Branch managers can only request customer or order staff roles.');
            }
            if ($target->branch_id !== null && $target->branch_id !== $actor->branch_id) {
                $this->fail('target_email', 'That user belongs to another branch.');
            }
            $branchId = $to->name === 'order_staff' ? $actor->branch_id : null;
        } else {
            if (in_array($to->name, self::NEEDS_BRANCH, true) && ! $branchId) {
                $this->fail('branch_id', 'Choose a branch for this role.');
            }
            if (! in_array($to->name, self::NEEDS_BRANCH, true)) {
                $branchId = null;
            }
        }

        $this->guardLastAdmin($target, $to);

        $request = RoleChangeRequest::forceCreate([
            'target_user_id' => $target->id,
            'from_role_id' => $target->role_id,
            'to_role_id' => $to->id,
            'to_branch_id' => $branchId,
            'requested_by' => $actor->id,
            'status' => 'pending',
            'justification' => $justification,
        ]);

        $this->audit->record('role.change.requested', 'success', $actor->id, 'role_change_request', $request->id, [
            'target_user_id' => $target->id,
            'from' => $targetRole,
            'to' => $to->name,
        ]);

        return $request;
    }

    public function approve(User $approver, RoleChangeRequest $request, ?string $note): void
    {
        DB::transaction(function () use ($approver, $request, $note) {
            $locked = RoleChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->assertCanDecide($approver, $locked);

            $target = User::whereKey($locked->target_user_id)->lockForUpdate()->firstOrFail();

            // Refuse stale requests: the user's role must still be what it was when the request was made.
            if ($target->role_id !== $locked->from_role_id) {
                $this->fail('request', 'This user\'s role has changed since the request was made. Submit a new request.');
            }
            $this->guardLastAdmin($target, Role::findOrFail($locked->to_role_id));

            $target->forceFill(['role_id' => $locked->to_role_id, 'branch_id' => $locked->to_branch_id])->save();
            $locked->forceFill([
                'status' => 'approved',
                'approver_id' => $approver->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ])->save();

            // The new role must take effect immediately: end every existing session of that user.
            $this->tokens->revokeAllForUser($target->id, 'role_changed');

            $this->audit->record('role.change.approved', 'success', $approver->id, 'role_change_request', $locked->id, [
                'target_user_id' => $target->id,
                'requested_by' => $locked->requested_by,
                'to_role_id' => $locked->to_role_id,
            ]);
        });
    }

    public function reject(User $approver, RoleChangeRequest $request, ?string $note): void
    {
        DB::transaction(function () use ($approver, $request, $note) {
            $locked = RoleChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->assertCanDecide($approver, $locked);

            $locked->forceFill([
                'status' => 'rejected',
                'approver_id' => $approver->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ])->save();

            $this->audit->record('role.change.rejected', 'success', $approver->id, 'role_change_request', $locked->id, [
                'target_user_id' => $locked->target_user_id,
            ]);
        });
    }

    /** Second line of defence behind the policy: also holds if a caller forgets to authorise. */
    private function assertCanDecide(User $approver, RoleChangeRequest $request): void
    {
        if (! $request->isPending()) {
            $this->fail('request', 'This request has already been decided.');
        }
        if ($approver->id === $request->requested_by || $approver->id === $request->target_user_id) {
            throw new AuthorizationException('Separation of duties: you cannot decide this request.');
        }
    }

    /** The system must never be left without an active administrator. */
    private function guardLastAdmin(User $target, Role $to): void
    {
        if ($target->role?->name !== 'admin' || $to->name === 'admin') {
            return;
        }

        $others = User::where('is_active', true)
            ->where('id', '!=', $target->id)
            ->whereHas('role', fn ($q) => $q->where('name', 'admin'))
            ->count();

        if ($others === 0) {
            $this->fail('role_id', 'You cannot remove the last active administrator.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

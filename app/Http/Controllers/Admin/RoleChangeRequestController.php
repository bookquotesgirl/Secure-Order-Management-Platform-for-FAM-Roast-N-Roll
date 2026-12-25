<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleChangeRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\RoleChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoleChangeRequestController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', RoleChangeRequest::class);

        $user = $request->user();
        $query = RoleChangeRequest::with(['target', 'requester', 'approver', 'fromRole', 'toRole', 'toBranch'])
            ->latest('id')
            ->limit(100);

        // Approvers see everything; requesters see only what they asked for.
        if (! $user->hasPermissionTo('role.approve_change')) {
            $query->where('requested_by', $user->id);
        }

        return view('admin.role-requests', [
            'requests' => $query->get(),
            'roles' => Role::orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->get(),
            'isManager' => $user->role?->name === 'branch_manager',
        ]);
    }

    public function store(Request $request, RoleChangeService $service): RedirectResponse
    {
        Gate::authorize('create', RoleChangeRequest::class);

        $request->merge(['target_email' => Str::lower((string) $request->input('target_email'))]);

        $data = $request->validate([
            'target_email' => ['required', 'email', 'max:255', 'exists:users,email'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'justification' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $service->submit(
            $request->user(),
            User::where('email', $data['target_email'])->firstOrFail(),
            Role::findOrFail($data['role_id']),
            isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            $data['justification'],
        );

        return redirect()->route('role-requests.index')->with('status', 'Request submitted. A different administrator must approve it.');
    }

    public function approve(Request $request, RoleChangeRequest $roleChangeRequest, RoleChangeService $service, AuditLogger $audit): RedirectResponse
    {
        $this->denyAndLogUnlessAllowed($request, $roleChangeRequest, $audit, 'approve');

        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $service->approve($request->user(), $roleChangeRequest, $note);

        return redirect()->route('role-requests.index')->with('status', 'Request approved and role updated.');
    }

    public function reject(Request $request, RoleChangeRequest $roleChangeRequest, RoleChangeService $service, AuditLogger $audit): RedirectResponse
    {
        $this->denyAndLogUnlessAllowed($request, $roleChangeRequest, $audit, 'reject');

        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $service->reject($request->user(), $roleChangeRequest, $note);

        return redirect()->route('role-requests.index')->with('status', 'Request rejected.');
    }

    /** Blocked attempts are security events too, so they are written to the audit log. */
    private function denyAndLogUnlessAllowed(Request $request, RoleChangeRequest $target, AuditLogger $audit, string $action): void
    {
        if (Gate::forUser($request->user())->denies('approve', $target)) {
            $audit->record("role.change.{$action}_denied", 'denied', $request->user()->id, 'role_change_request', $target->id, [
                'requested_by' => $target->requested_by,
                'status' => $target->status,
            ]);

            abort(403);
        }
    }
}

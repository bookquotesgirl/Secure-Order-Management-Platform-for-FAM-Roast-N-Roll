<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleChangeRequest;
use App\Models\User;
use App\Services\TokenService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleChangeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function make(string $role, string $email, ?string $branch = null): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'is_active' => true,
            'role_id' => Role::where('name', $role)->value('id'),
            'branch_id' => $branch ? Branch::where('slug', $branch)->value('id') : null,
        ]);

        // Every non-customer account must have MFA before using protected pages.
        if ($role !== 'customer') {
            $user->forceFill(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_confirmed_at' => now()])->save();
        }

        return $user;
    }

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }

    private function submitAs(User $actor, array $overrides = [])
    {
        return $this->actingAs($actor)->post('/admin/role-requests', $overrides + [
            'target_email' => 'customer@demo.test',
            'role_id' => $this->roleId('order_staff'),
            'branch_id' => Branch::where('slug', 'bole')->value('id'),
            'justification' => 'Hired as counter staff at Bole',
        ]);
    }

    public function test_admin_can_submit_a_request_and_it_is_audited(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');
        $this->make('customer', 'customer@demo.test');

        $this->submitAs($admin)->assertRedirect(route('role-requests.index'));

        $this->assertDatabaseHas('role_change_requests', ['status' => 'pending', 'requested_by' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.change.requested']);
    }

    public function test_requester_cannot_approve_their_own_request(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');
        $this->make('customer', 'customer@demo.test');
        $this->submitAs($admin);
        $request = RoleChangeRequest::first();

        $this->actingAs($admin)->post("/admin/role-requests/{$request->id}/approve")->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.change.approve_denied', 'outcome' => 'denied']);
    }

    public function test_second_admin_approves_and_the_role_changes(): void
    {
        $admin1 = $this->make('admin', 'admin1@demo.test');
        $admin2 = $this->make('admin', 'admin2@demo.test');
        $customer = $this->make('customer', 'customer@demo.test');
        $pair = app(TokenService::class)->issue($customer, request());

        $this->submitAs($admin1);
        $request = RoleChangeRequest::first();

        $this->actingAs($admin2)->post("/admin/role-requests/{$request->id}/approve", ['note' => 'Confirmed with the branch'])
            ->assertRedirect(route('role-requests.index'));

        $customer->refresh();
        $this->assertSame('order_staff', $customer->role->name);
        $this->assertSame(Branch::where('slug', 'bole')->value('id'), $customer->branch_id);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($admin2->id, $request->fresh()->approver_id);

        // The user's existing sessions end so the new role applies immediately.
        $this->assertNull(app(TokenService::class)->userFromAccess($pair['access']));
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.change.approved']);
    }

    public function test_rejected_request_changes_nothing(): void
    {
        $admin1 = $this->make('admin', 'admin1@demo.test');
        $admin2 = $this->make('admin', 'admin2@demo.test');
        $customer = $this->make('customer', 'customer@demo.test');
        $this->submitAs($admin1);
        $request = RoleChangeRequest::first();

        $this->actingAs($admin2)->post("/admin/role-requests/{$request->id}/reject", ['note' => 'Not needed']);

        $this->assertSame('customer', $customer->fresh()->role->name);
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.change.rejected']);
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $admin1 = $this->make('admin', 'admin1@demo.test');
        $admin2 = $this->make('admin', 'admin2@demo.test');
        $this->make('customer', 'customer@demo.test');
        $this->submitAs($admin1);
        $request = RoleChangeRequest::first();

        $this->actingAs($admin2)->post("/admin/role-requests/{$request->id}/approve");
        $this->actingAs($admin2)->post("/admin/role-requests/{$request->id}/reject")->assertForbidden();

        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_cannot_request_a_change_for_yourself(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');

        $this->submitAs($admin, ['target_email' => 'admin1@demo.test', 'role_id' => $this->roleId('security_auditor'), 'branch_id' => null])
            ->assertSessionHasErrors('target_email');
        $this->assertSame(0, RoleChangeRequest::count());
    }

    public function test_only_one_pending_request_per_user(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');
        $this->make('customer', 'customer@demo.test');

        $this->submitAs($admin);
        $this->submitAs($admin)->assertSessionHasErrors('target_email');

        $this->assertSame(1, RoleChangeRequest::count());
    }

    public function test_staff_roles_need_a_branch(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');
        $this->make('customer', 'customer@demo.test');

        $this->submitAs($admin, ['branch_id' => null])->assertSessionHasErrors('branch_id');
    }

    public function test_manager_can_only_request_staff_in_their_own_branch(): void
    {
        $manager = $this->make('branch_manager', 'manager.yerer@demo.test', 'yerer');
        $this->make('customer', 'customer@demo.test');

        // Allowed: order_staff, and the branch is forced to the manager's own, whatever the form says.
        $this->submitAs($manager, ['branch_id' => Branch::where('slug', 'bole')->value('id')])
            ->assertRedirect(route('role-requests.index'));
        $this->assertSame(Branch::where('slug', 'yerer')->value('id'), RoleChangeRequest::first()->to_branch_id);
    }

    public function test_manager_cannot_request_privileged_roles(): void
    {
        $manager = $this->make('branch_manager', 'manager.yerer@demo.test', 'yerer');
        $this->make('customer', 'customer@demo.test');

        $this->submitAs($manager, ['role_id' => $this->roleId('admin')])->assertSessionHasErrors('role_id');
        $this->submitAs($manager, ['role_id' => $this->roleId('branch_manager')])->assertSessionHasErrors('role_id');
        $this->assertSame(0, RoleChangeRequest::count());
    }

    public function test_manager_cannot_approve_even_other_peoples_requests(): void
    {
        $admin = $this->make('admin', 'admin1@demo.test');
        $manager = $this->make('branch_manager', 'manager.yerer@demo.test', 'yerer');
        $this->make('customer', 'customer@demo.test');
        $this->submitAs($admin);

        $this->actingAs($manager)->post('/admin/role-requests/'.RoleChangeRequest::first()->id.'/approve')->assertForbidden();
    }

    public function test_customers_and_auditors_cannot_open_the_page(): void
    {
        $customer = $this->make('customer', 'customer@demo.test');
        $auditor = $this->make('security_auditor', 'auditor@demo.test');

        $this->actingAs($customer)->get('/admin/role-requests')->assertForbidden();
        $this->actingAs($auditor)->get('/admin/role-requests')->assertForbidden();
    }

    public function test_stale_request_is_refused_at_approval(): void
    {
        $admin1 = $this->make('admin', 'admin1@demo.test');
        $admin2 = $this->make('admin', 'admin2@demo.test');
        $customer = $this->make('customer', 'customer@demo.test');
        $this->submitAs($admin1);
        $request = RoleChangeRequest::first();

        // Someone changes the user's role by other means before the approval.
        $customer->forceFill(['role_id' => $this->roleId('order_staff')])->save();

        $this->actingAs($admin2)->post("/admin/role-requests/{$request->id}/approve")->assertSessionHasErrors('request');
        $this->assertSame('pending', $request->fresh()->status);
    }
}

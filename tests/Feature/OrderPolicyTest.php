<?php

namespace Tests\Feature;



use App\Models\Branch;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Policies\OrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithPermissions(
        string $roleName,
        array $permissions,
        Branch $branch
    ): User {
        $role = Role::firstOrCreate(
    ['name' => $roleName],
    ['description' => $roleName . ' test role']
);

        foreach ($permissions as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['description' => $permissionName . ' permission']
            );

            $role->permissions()->syncWithoutDetaching($permission->id);
        }

        $user = User::create([
            'name' => 'Test User',
            'email' => uniqid() . '@test.com',
            'password' => 'TestPassword123!',
        ]);

        $user->forceFill([
            'role_id' => $role->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ])->save();

        return $user;
    }

    private function createBranch(string $slug): Branch
    {
        return Branch::create([
            'slug' => $slug,
            'name' => ucfirst($slug) . ' Branch',
            'address' => 'Addis Ababa',
        ]);
    }

    private function createOrder(User $customer, Branch $branch): Order
    {
        return Order::create([
            'order_number' => uniqid('ORD'),
            'user_id' => $customer->id,
            'branch_id' => $branch->id,
            'status' => 'placed',
            'total' => 500.00,
        ]);
    }

    public function test_customer_can_view_their_own_order(): void
    {
        $branch = $this->createBranch('yerer');

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $order = $this->createOrder($customer, $branch);

        $this->assertTrue(
            app(OrderPolicy::class)->view($customer, $order)
        );
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $branch = $this->createBranch('yerer');

        $customer1 = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $customer2 = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $order = $this->createOrder($customer1, $branch);

        $this->assertFalse(
            app(OrderPolicy::class)->view($customer2, $order)
        );
    }

    public function test_staff_can_view_orders_from_their_branch(): void
    {
        $branch = $this->createBranch('yerer');

        $staff = $this->createUserWithPermissions(
            'order_staff',
            ['order.view.branch'],
            $branch
        );

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $order = $this->createOrder($customer, $branch);

        $this->assertTrue(
            app(OrderPolicy::class)->view($staff, $order)
        );
    }

    public function test_staff_cannot_view_orders_from_another_branch(): void
    {
        $yerer = $this->createBranch('yerer');
        $bole = $this->createBranch('bole');

        $staff = $this->createUserWithPermissions(
            'order_staff',
            ['order.view.branch'],
            $yerer
        );

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $bole
        );

        $order = $this->createOrder($customer, $bole);

        $this->assertFalse(
            app(OrderPolicy::class)->view($staff, $order)
        );
    }

    public function test_staff_cannot_update_orders_from_another_branch(): void
    {
        $yerer = $this->createBranch('yerer');
        $bole = $this->createBranch('bole');

        $staff = $this->createUserWithPermissions(
            'order_staff',
            ['order.update_status'],
            $yerer
        );

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $bole
        );

        $order = $this->createOrder($customer, $bole);

        $this->assertFalse(
            app(OrderPolicy::class)->update($staff, $order)
        );
    }

    public function test_inactive_customer_cannot_view_their_order(): void
    {
        $branch = $this->createBranch('yerer');

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $order = $this->createOrder($customer, $branch);

        $customer->forceFill(['is_active' => false])->save();

        $this->assertFalse(
            app(OrderPolicy::class)->view($customer, $order)
        );
    }
}

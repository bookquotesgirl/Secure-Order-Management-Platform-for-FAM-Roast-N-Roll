<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create a test user with specific permissions.
     */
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
                'mfa_confirmed_at' => $roleName === 'customer' ? null : now(),

        ])->save();

        return $user;
    }

    /**
     * Create a test branch.
     */
    private function createBranch(string $slug): Branch
    {
        return Branch::create([
            'slug' => $slug,
            'name' => ucfirst($slug) . ' Branch',
            'address' => 'Addis Ababa',
        ]);
    }

    /**
     * Create a test order.
     */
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

    /**
     * A customer should only receive their own orders.
     */
    public function test_customer_can_only_list_their_own_orders(): void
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

        $ownOrder = $this->createOrder($customer1, $branch);
        $otherOrder = $this->createOrder($customer2, $branch);

        $response = $this->actingAs($customer1)
            ->getJson('/orders');

        $response->assertOk();

        $response->assertJsonCount(1, 'data');

        $response->assertJsonPath('data.0.id', $ownOrder->id);

        $this->assertNotEquals(
            $otherOrder->id,
            $response->json('data.0.id')
        );
    }

    /**
     * A customer must not view another customer's order.
     */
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

        $response = $this->actingAs($customer2)
            ->getJson('/orders/' . $order->id);

        $response->assertForbidden();
    }

    /**
     * Staff must not view orders belonging to another branch.
     */
    public function test_staff_cannot_view_another_branch_order(): void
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

        $response = $this->actingAs($staff)
            ->getJson('/orders/' . $order->id);

        $response->assertForbidden();
    }

    /**
     * Staff must not update orders from another branch.
     */
    public function test_staff_cannot_update_another_branch_order(): void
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

        $response = $this->actingAs($staff)
            ->patchJson('/orders/' . $order->id . '/status', [
                'status' => 'preparing',
            ]);

        $response->assertForbidden();

        // Confirm that the order was not modified.
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'placed',
        ]);
    }

    /**
     * Authorized staff can update an order in their own branch.
     */
    public function test_staff_can_update_order_in_their_own_branch(): void
    {
        $branch = $this->createBranch('yerer');

        $staff = $this->createUserWithPermissions(
            'order_staff',
            ['order.update_status'],
            $branch
        );

        $customer = $this->createUserWithPermissions(
            'customer',
            ['order.view.own'],
            $branch
        );

        $order = $this->createOrder($customer, $branch);

        $response = $this->actingAs($staff)
            ->patchJson('/orders/' . $order->id . '/status', [
                'status' => 'preparing',
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'preparing',
        ]);
    }
}

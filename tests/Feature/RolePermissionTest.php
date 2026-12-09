<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_belongs_to_correct_role(): void
    {
        $role = Role::create([
            'name' => 'customer',
            'description' => 'Customer role',
        ]);

        $user = User::factory()->create();

        $user->role()->associate($role);
        $user->save();

        $this->assertEquals($role->id, $user->role->id);
    }

    public function test_user_belongs_to_correct_branch(): void
    {
        $branch = Branch::create([
            'slug' => 'yerer',
            'name' => 'Yerer Branch',
                'address' => 'Yerer, Addis Ababa',
        ]);

        $user = User::factory()->create();

        $user->branch()->associate($branch);
        $user->save();

        $this->assertEquals($branch->id, $user->branch->id);
    }

    public function test_role_can_have_permissions(): void
    {
        $role = Role::create([
            'name' => 'customer',
            'description' => 'Customer role',
        ]);

        $permission = Permission::create([
            'name' => 'order.create',
            'description' => 'Create an order',
        ]);

        $role->permissions()->attach($permission->id);

        $this->assertTrue(
            $role->permissions->contains('id', $permission->id)
        );
    }

    public function test_user_can_check_assigned_permission(): void
    {
        $role = Role::create([
            'name' => 'customer',
            'description' => 'Customer role',
        ]);

        $permission = Permission::create([
            'name' => 'order.create',
            'description' => 'Create an order',
        ]);

        $role->permissions()->attach($permission->id);

        $user = User::factory()->create();

        $user->role()->associate($role);
        $user->save();

        $this->assertTrue($user->hasPermissionTo('order.create'));
    }

    public function test_customer_does_not_have_admin_permissions(): void
    {
        $role = Role::create([
            'name' => 'customer',
            'description' => 'Customer role',
        ]);

        $permission = Permission::create([
            'name' => 'order.create',
            'description' => 'Create an order',
        ]);

        $role->permissions()->attach($permission->id);

        $user = User::factory()->create();

        $user->role()->associate($role);
        $user->save();

        $this->assertTrue($user->hasPermissionTo('order.create'));
        $this->assertFalse($user->hasPermissionTo('user.manage'));
    }
}
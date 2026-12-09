<?php

namespace App\Policies;




use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /**
     * Determine whether the user can view the order list.
     *
     * Customers can view their own orders.
     * Authorized staff can view branch orders.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && (
                $user->hasPermissionTo('order.view.own')
                || $user->hasPermissionTo('order.view.branch')
            );
    }

    /**
     * Determine whether the user can view a particular order.
     */
    public function view(User $user, Order $order): bool
    {
        if (!$user->is_active) {
            return false;
        }

        // Customers can only view their own orders.
        if (
            $user->id === $order->user_id
            && $user->hasPermissionTo('order.view.own')
        ) {
            return true;
        }

        // Staff can view orders belonging to their branch.
        return $user->branch_id !== null
            && $user->branch_id === $order->branch_id
            && $user->hasPermissionTo('order.view.branch');
    }

    /**
     * Determine whether the user can create an order.
     */
    public function create(User $user): bool
    {
        return $user->is_active
            && $user->hasPermissionTo('order.create');
    }

    /**
     * Determine whether the user can update an order.
     */
    public function update(User $user, Order $order): bool
    {
        if (!$user->is_active) {
            return false;
        }

        return $user->branch_id !== null
            && $user->branch_id === $order->branch_id
            && $user->hasPermissionTo('order.update_status');
    }

    /**
     * Deleting orders is not permitted through this policy.
     */
    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function restore(User $user, Order $order): bool
    {
        return false;
    }

    public function forceDelete(User $user, Order $order): bool
    {
        return false;
    }
}

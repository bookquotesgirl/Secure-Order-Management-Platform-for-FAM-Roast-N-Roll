<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /**
     * Display orders the authenticated user is allowed to see.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Order::class);

        $user = $request->user();

        $canViewOwn = $user->hasPermissionTo('order.view.own');
        $canViewBranch = $user->hasPermissionTo('order.view.branch');

        $orders = Order::query()
            ->with('branch')
            ->where(function ($query) use ($user, $canViewOwn, $canViewBranch) {

                if ($canViewOwn) {
                    $query->where('user_id', $user->id);
                }

                if ($canViewBranch && $user->branch_id !== null) {
                    if ($canViewOwn) {
                        $query->orWhere('branch_id', $user->branch_id);
                    } else {
                        $query->where('branch_id', $user->branch_id);
                    }
                }

                if (!$canViewOwn && (!$canViewBranch || $user->branch_id === null)) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->latest()
            ->paginate(15);

        return response()->json($orders);
    }

    /**
     * Display one order after checking authorization.
     */
    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json([
            'order' => $order->load('branch'),
        ]);
    }

    /**
     * Update an order's status.
     */
    public function updateStatus(Request $request, Order $order)
    {
        $this->authorize('update', $order);

        $validated = $request->validate([
            'status' => [
                'required',
                'in:preparing,ready,collected,cancelled',
            ],
        ]);

        // Define which status changes are allowed.
        $allowedTransitions = [
            'placed' => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready' => ['collected'],
            'collected' => [],
            'cancelled' => [],
        ];

        $currentStatus = $order->status;
        $newStatus = $validated['status'];

        if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => 'This order status transition is not allowed.',
            ]);
        }

        $order->update([
            'status' => $newStatus,
        ]);

        return response()->json([
            'message' => 'Order status updated successfully.',
            'order' => $order,
        ]);
    }
}
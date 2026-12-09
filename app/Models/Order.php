<?php

namespace App\Models;



use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'user_id',
        'branch_id',
        'status',
        'pickup_at',
        'total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'total' => 'decimal:2',
        ];
    }

    // The customer who placed this order.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // The restaurant branch responsible for this order.
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}


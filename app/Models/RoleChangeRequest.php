<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Created and decided only through RoleChangeService (nothing here is mass-assignable). */
class RoleChangeRequest extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function fromRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'from_role_id');
    }

    public function toRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'to_role_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}

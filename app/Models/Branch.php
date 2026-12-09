<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'address',
        'phone',
    ];

    /**
     * A branch can have many users.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}

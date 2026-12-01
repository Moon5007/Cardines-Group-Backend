<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    protected $fillable = [
        'code', 'discount_type', 'discount_value', 'min_spend', 'max_discount', 'expires_at', 'active',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'active' => 'boolean',
    ];

    public function isUsable(): bool
    {
        return $this->active && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerCart extends Model
{
    protected $fillable = [
        'customer_id',
        'device_token',
        'token',
        'verification_code',
        'is_verified',
        'verified_at',
        'customer_name',
        'status',
        'expires_at',
        'service_rating',
        'service_feedback',
        'rated_at',
        'cashier_scanned_at',
        'receipt_printed_at',
        'sale_id',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
            'service_rating' => 'integer',
            'rated_at' => 'datetime',
            'cashier_scanned_at' => 'datetime',
            'receipt_printed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerCartItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}

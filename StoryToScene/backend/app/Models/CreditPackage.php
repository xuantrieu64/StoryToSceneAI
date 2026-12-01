<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class CreditPackage extends Model
{
    use HasFactory;

    protected $table = 'credit_packages';

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'name',
        'price_vnd',
        'credit_amount',
        'validity_days',
        'is_featured',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_vnd' => 'decimal:2',
            'credit_amount' => 'integer',
            'validity_days' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function creditPurchases(): HasMany
    {
        return $this->hasMany(CreditPurchase::class, 'credit_package_id');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class CreditPackage extends Model
{
    use HasFactory;

    protected $table = 'credit_packages';

    protected $fillable = [
        'code',
        'name',
        'price_vnd',
        'credit_amount',
        'is_featured',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_vnd' => 'decimal:2',
            'credit_amount' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function creditPurchases(): HasMany
    {
        return $this->hasMany(CreditPurchase::class, 'credit_package_id');
    }

}

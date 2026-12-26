<?php

namespace Database\Seeders;

use App\Models\CreditPackage;
use Illuminate\Database\Seeder;

class CreditPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'code' => 'topup-1000',
                'name' => 'Gói 1.000 Credit',
                'price_vnd' => 10000,
                'credit_amount' => 1000,
                'is_featured' => false,
                'is_active' => true,
            ],
            [
                'code' => 'topup-5000',
                'name' => 'Gói 5.000 Credit',
                'price_vnd' => 50000,
                'credit_amount' => 5000,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'code' => 'topup-15000',
                'name' => 'Gói 15.000 Credit',
                'price_vnd' => 150000,
                'credit_amount' => 15000,
                'is_featured' => false,
                'is_active' => true,
            ],
        ];

        foreach ($packages as $pkg) {
            CreditPackage::updateOrCreate(
                ['code' => $pkg['code']],
                $pkg
            );
        }
    }
}

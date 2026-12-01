<?php

namespace Database\Seeders;

use App\Models\Voucher;
use Illuminate\Database\Seeder;

class VoucherSeeder extends Seeder
{
    // Safe to run more than once: vouchers are matched by code, never duplicated
    public function run(): void
    {
        $vouchers = [
            ['code' => 'SAVE50',    'discount_type' => 'fixed',   'discount_value' => 50,  'min_spend' => null],
            ['code' => 'WELCOME70', 'discount_type' => 'fixed',   'discount_value' => 70,  'min_spend' => 500],
            ['code' => 'MEGA120',   'discount_type' => 'fixed',   'discount_value' => 120, 'min_spend' => 1000],
            ['code' => 'SAVE150',   'discount_type' => 'fixed',   'discount_value' => 150, 'min_spend' => 1500],
            ['code' => 'BIG300',    'discount_type' => 'fixed',   'discount_value' => 300, 'min_spend' => 3000],
            ['code' => 'EXTRA10',   'discount_type' => 'percent', 'discount_value' => 10,  'min_spend' => 1000, 'max_discount' => 200],
        ];

        foreach ($vouchers as $data) {
            Voucher::updateOrCreate(
                ['code' => $data['code']],
                $data + ['max_discount' => null, 'expires_at' => null, 'active' => true]
            );
        }
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $categories = DB::table('categories')->pluck('id', 'name');

        $products = [
            ['SKU-0001', 'Everyday Backpack', 899, 'Accessories', 25, 'Available', 'A lightweight backpack for school and everyday use.'],
            ['SKU-0002', 'Wireless Mouse', 499, 'Electronics', 40, 'Available', 'A compact wireless mouse for study and work.'],
            ['SKU-0003', 'Classic Notebook', 99, 'Stationery', 120, 'Available', 'A lined notebook for notes, ideas, and plans.'],
            ['SKU-0004', 'Insulated Bottle', 349, 'Lifestyle', 0, 'Out of Stock', 'A reusable bottle for water and other cold drinks.'],
            ['SKU-0005', 'USB-C Hub', 799, 'Electronics', 8, 'Low Stock', 'A compact hub for connecting everyday devices.'],
            ['SKU-0006', 'Desk Organizer', 259, 'Accessories', 60, 'Available', 'Keep stationery and small desk items organized.'],
        ];

        foreach ($products as [$sku, $name, $price, $category, $stock, $status, $description]) {
            DB::table('products')->updateOrInsert(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'price' => $price,
                    'category' => $category,
                    'category_id' => $categories[$category],
                    'stock' => $stock,
                    'status' => $status,
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}
<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Camiseta Básica', 'price' => 49.90, 'stock' => 100],
            ['name' => 'Calça Jeans', 'price' => 159.90, 'stock' => 50],
            ['name' => 'Tênis Esportivo', 'price' => 299.90, 'stock' => 30],
            ['name' => 'Boné Trucker', 'price' => 39.90, 'stock' => 200],
            ['name' => 'Jaqueta Corta-Vento', 'price' => 219.90, 'stock' => 25],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(['name' => $product['name']], $product);
        }
    }
}

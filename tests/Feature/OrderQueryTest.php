<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_full_order(): void
    {
        $product = Product::factory()->create();
        $order = Order::create([
            'customer_name' => 'Cliente',
            'customer_email' => 'cliente@example.com',
            'total' => 20,
            'status' => Order::STATUS_PAID,
            'transaction_id' => 'txn_abc',
            'card_last_digit' => 4,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 10,
            'subtotal' => 20,
        ]);

        $this->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.status', Order::STATUS_PAID)
            ->assertJsonPath('data.items.0.product.id', $product->id)
            ->assertJsonStructure(['data' => ['id', 'total', 'items' => [['product' => ['name']]]]]);
    }

    public function test_returns_404_for_unknown_order(): void
    {
        $this->getJson('/api/orders/123456')
            ->assertStatus(404)
            ->assertJsonStructure(['message']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_creates_pending_order_with_transaction_id(): void
    {
        $a = Product::factory()->create(['price' => 10.00, 'stock' => 5]);
        $b = Product::factory()->create(['price' => 25.50, 'stock' => 5]);

        $response = $this->postJson('/api/checkout', [
            'customer_name' => 'Maria Silva',
            'customer_email' => 'maria@example.com',
            'card_number' => '4111111111111111',
            'items' => [
                ['product_id' => $a->id, 'quantity' => 2],
                ['product_id' => $b->id, 'quantity' => 1],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', Order::STATUS_PENDING)
            ->assertJsonPath('data.total', '45.50')
            ->assertJsonStructure(['data' => ['id', 'transaction_id', 'items'], 'message']);

        $this->assertNotNull($response->json('data.transaction_id'));
        $this->assertDatabaseHas('orders', [
            'customer_email' => 'maria@example.com',
            'status' => Order::STATUS_PENDING,
            'total' => 45.50,
        ]);
    }

    public function test_total_is_computed_server_side_ignoring_client_prices(): void
    {
        $product = Product::factory()->create(['price' => 100.00, 'stock' => 10]);

        $response = $this->postJson('/api/checkout', [
            'customer_name' => 'João',
            'customer_email' => 'joao@example.com',
            'card_number' => '4242424242424242',
            'items' => [
                // Client-sent price/subtotal must be ignored.
                ['product_id' => $product->id, 'quantity' => 3, 'price' => 1, 'subtotal' => 3],
            ],
        ]);

        $response->assertCreated()->assertJsonPath('data.total', '300.00');
    }

    public function test_checkout_does_not_deduct_stock(): void
    {
        $product = Product::factory()->create(['stock' => 5]);

        $this->postJson('/api/checkout', [
            'customer_name' => 'Ana',
            'customer_email' => 'ana@example.com',
            'card_number' => '4111111111111112',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertCreated();

        // Stock only changes when the payment is confirmed via the webhook.
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_checkout_rejects_invalid_payload(): void
    {
        $this->postJson('/api/checkout', [
            'customer_email' => 'not-an-email',
            'items' => [],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['customer_name', 'customer_email', 'items', 'card_number']);
    }

    public function test_checkout_rejects_insufficient_stock(): void
    {
        $product = Product::factory()->create(['stock' => 1]);

        $this->postJson('/api/checkout', [
            'customer_name' => 'Bob',
            'customer_email' => 'bob@example.com',
            'card_number' => '4111111111111111',
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertDatabaseCount('orders', 0);
    }
}

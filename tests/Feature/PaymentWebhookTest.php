<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function pendingOrder(int $stock = 10, int $quantity = 3): array
    {
        $product = Product::factory()->create(['stock' => $stock]);
        $order = Order::create([
            'customer_name' => 'Cliente',
            'customer_email' => 'cliente@example.com',
            'total' => 30,
            'status' => Order::STATUS_PENDING,
            'transaction_id' => 'txn_test',
            'card_last_digit' => 2,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => 10,
            'subtotal' => 10 * $quantity,
        ]);

        return [$order, $product];
    }

    public function test_approved_payment_marks_paid_and_deducts_stock(): void
    {
        [$order, $product] = $this->pendingOrder(stock: 10, quantity: 3);

        $this->postJson('/api/webhook/payment', [
            'order_id' => $order->id,
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', Order::STATUS_PAID);

        $this->assertEquals(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertEquals(7, $product->fresh()->stock);
    }

    public function test_declined_payment_marks_failed_without_deducting_stock(): void
    {
        [$order, $product] = $this->pendingOrder(stock: 10, quantity: 3);

        $this->postJson('/api/webhook/payment', [
            'order_id' => $order->id,
            'status' => 'declined',
        ])->assertOk()->assertJsonPath('data.status', Order::STATUS_FAILED);

        $this->assertEquals(Order::STATUS_FAILED, $order->fresh()->status);
        $this->assertEquals(10, $product->fresh()->stock);
    }

    public function test_webhook_is_idempotent_for_final_orders(): void
    {
        [$order, $product] = $this->pendingOrder(stock: 10, quantity: 3);

        // First approval deducts stock.
        $this->postJson('/api/webhook/payment', ['order_id' => $order->id, 'status' => 'approved'])->assertOk();
        $this->assertEquals(7, $product->fresh()->stock);

        // A repeated confirmation must be ignored — no further stock change.
        $this->postJson('/api/webhook/payment', ['order_id' => $order->id, 'status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_PAID);
        $this->assertEquals(7, $product->fresh()->stock);

        // A late 'declined' must not flip an already paid order.
        $this->postJson('/api/webhook/payment', ['order_id' => $order->id, 'status' => 'declined'])->assertOk();
        $this->assertEquals(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertEquals(7, $product->fresh()->stock);
    }

    public function test_webhook_returns_404_for_unknown_order(): void
    {
        $this->postJson('/api/webhook/payment', [
            'order_id' => 99999,
            'status' => 'approved',
        ])->assertStatus(422)->assertJsonValidationErrors(['order_id']);
    }

    public function test_webhook_rejects_invalid_status(): void
    {
        [$order] = $this->pendingOrder();

        $this->postJson('/api/webhook/payment', [
            'order_id' => $order->id,
            'status' => 'whatever',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
    }
}

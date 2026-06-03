<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulatePaymentWebhookCommandTest extends TestCase
{
    use RefreshDatabase;

    private function pendingOrder(int $lastDigit, int $stock = 10, int $quantity = 2): array
    {
        $product = Product::factory()->create(['stock' => $stock]);
        $order = Order::create([
            'customer_name' => 'Cliente',
            'customer_email' => 'cliente@example.com',
            'total' => 10 * $quantity,
            'status' => Order::STATUS_PENDING,
            'transaction_id' => 'txn_test',
            'card_last_digit' => $lastDigit,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => 10,
            'subtotal' => 10 * $quantity,
        ]);

        return [$order, $product];
    }

    public function test_command_processes_pending_orders_by_card_rule(): void
    {
        // Even last digit -> approved, stock deducted.
        [$approvedOrder, $approvedProduct] = $this->pendingOrder(lastDigit: 2, stock: 10, quantity: 2);
        // Odd last digit -> declined, stock untouched.
        [$declinedOrder, $declinedProduct] = $this->pendingOrder(lastDigit: 3, stock: 10, quantity: 2);

        $this->artisan('app:simulate-payment-webhook')->assertSuccessful();

        $this->assertEquals(Order::STATUS_PAID, $approvedOrder->fresh()->status);
        $this->assertEquals(8, $approvedProduct->fresh()->stock);

        $this->assertEquals(Order::STATUS_FAILED, $declinedOrder->fresh()->status);
        $this->assertEquals(10, $declinedProduct->fresh()->stock);
    }

    public function test_command_ignores_orders_already_in_final_state(): void
    {
        $product = Product::factory()->create(['stock' => 10]);
        $order = Order::create([
            'customer_name' => 'Cliente',
            'customer_email' => 'cliente@example.com',
            'total' => 20,
            'status' => Order::STATUS_PAID,
            'transaction_id' => 'txn_test',
            'card_last_digit' => 2,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 10, 'subtotal' => 20,
        ]);

        $this->artisan('app:simulate-payment-webhook')
            ->expectsOutputToContain('Nenhum pedido pendente.')
            ->assertSuccessful();

        $this->assertEquals(10, $product->fresh()->stock);
    }
}

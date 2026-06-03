<?php

namespace App\Services\Payment;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Core payment-confirmation logic shared by the webhook endpoint and the
 * simulation command. Owns status transitions, stock deduction and idempotency.
 */
class PaymentProcessor
{
    /**
     * Apply a gateway confirmation to an order.
     *
     * @param  string  $gatewayStatus  GatewayResult::STATUS_APPROVED | STATUS_DECLINED
     */
    public function process(Order $order, string $gatewayStatus): Order
    {
        // Idempotency: an order already in a final state is never reprocessed.
        if ($order->isFinal()) {
            return $order;
        }

        return DB::transaction(function () use ($order, $gatewayStatus) {
            // Re-read under lock to avoid a race with a concurrent confirmation.
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->isFinal()) {
                return $locked ?? $order;
            }

            if ($gatewayStatus === GatewayResult::STATUS_APPROVED) {
                $this->markPaid($locked);
            } else {
                $locked->status = Order::STATUS_FAILED;
                $locked->save();
            }

            return $locked->refresh();
        });
    }

    /**
     * Mark the order paid and deduct the purchased quantities from stock.
     */
    protected function markPaid(Order $order): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            $product = $item->product()->lockForUpdate()->first();

            if ($product === null) {
                continue;
            }

            // Stock availability was validated at checkout; clamp at zero as a
            // safety net against concurrent oversell.
            $product->stock = max(0, $product->stock - $item->quantity);
            $product->save();
        }

        $order->status = Order::STATUS_PAID;
        $order->save();
    }
}

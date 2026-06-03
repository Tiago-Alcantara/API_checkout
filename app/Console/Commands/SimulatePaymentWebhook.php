<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Payment\FakePaymentGateway;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\PaymentProcessor;
use Illuminate\Console\Command;

/**
 * Simulates the gateway sending payment confirmations for every pending order.
 *
 * Reuses the same rule as the gateway (card last digit even -> approved, odd ->
 * declined) and the same PaymentProcessor as the webhook endpoint, so status
 * transitions, stock deduction and idempotency behave identically.
 */
class SimulatePaymentWebhook extends Command
{
    protected $signature = 'app:simulate-payment-webhook';

    protected $description = 'Simulate the gateway confirming all pending orders';

    public function handle(FakePaymentGateway $gateway, PaymentProcessor $processor): int
    {
        $pending = Order::where('status', Order::STATUS_PENDING)->get();

        if ($pending->isEmpty()) {
            $this->info('Nenhum pedido pendente.');

            return self::SUCCESS;
        }

        $approved = 0;
        $declined = 0;

        foreach ($pending as $order) {
            $status = $gateway->isApproved($order->card_last_digit)
                ? GatewayResult::STATUS_APPROVED
                : GatewayResult::STATUS_DECLINED;

            $processor->process($order, $status);

            $status === GatewayResult::STATUS_APPROVED ? $approved++ : $declined++;
            $this->line("Pedido #{$order->id}: {$status}");
        }

        $this->info("Processados {$pending->count()} pedidos: {$approved} aprovados, {$declined} recusados.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Payment;

use App\Models\Order;
use Illuminate\Support\Str;

/**
 * Simulated external payment gateway.
 *
 * Approval rule: last digit of the card number even -> approved, odd -> declined.
 * Mimics the latency of a real HTTP call with a 1-2s delay.
 */
class FakePaymentGateway
{
    /**
     * @param  array{card_number?: string}  $creditCard
     */
    public function charge(Order $order, array $creditCard): GatewayResult
    {
        $this->simulateNetworkLatency();

        $transactionId = $this->fakeTransactionId();
        $lastDigit = $this->lastDigit($creditCard['card_number'] ?? '');

        return $this->isApproved($lastDigit)
            ? GatewayResult::approved($transactionId)
            : GatewayResult::declined($transactionId);
    }

    /**
     * Approval is driven only by the card's last digit, so it can be replayed
     * deterministically by the webhook simulation command.
     */
    public function isApproved(int $lastDigit): bool
    {
        return $lastDigit % 2 === 0;
    }

    public function lastDigit(string $cardNumber): int
    {
        $digits = preg_replace('/\D/', '', $cardNumber);

        return (int) substr($digits, -1);
    }

    protected function fakeTransactionId(): string
    {
        return 'txn_'.Str::lower(Str::random(24));
    }

    protected function simulateNetworkLatency(): void
    {
        // Skipped during tests to keep the suite fast.
        if (app()->runningUnitTests()) {
            return;
        }

        sleep(random_int(1, 2));
    }
}

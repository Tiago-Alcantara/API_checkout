<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\Payment\FakePaymentGateway;
use Tests\TestCase;

class FakePaymentGatewayTest extends TestCase
{
    public function test_even_last_digit_is_approved(): void
    {
        $gateway = new FakePaymentGateway;

        $this->assertTrue($gateway->isApproved(0));
        $this->assertTrue($gateway->isApproved(8));
    }

    public function test_odd_last_digit_is_declined(): void
    {
        $gateway = new FakePaymentGateway;

        $this->assertFalse($gateway->isApproved(1));
        $this->assertFalse($gateway->isApproved(7));
    }

    public function test_extracts_last_digit_from_card_number(): void
    {
        $gateway = new FakePaymentGateway;

        $this->assertSame(4, $gateway->lastDigit('4111 1111 1111 1114'));
        $this->assertSame(3, $gateway->lastDigit('4242424242424243'));
    }

    public function test_charge_returns_transaction_id_and_matches_card_rule(): void
    {
        $gateway = new FakePaymentGateway;
        $order = new Order;

        $approved = $gateway->charge($order, ['card_number' => '4111111111111112']);
        $this->assertTrue($approved->approved);
        $this->assertStringStartsWith('txn_', $approved->transactionId);

        $declined = $gateway->charge($order, ['card_number' => '4111111111111111']);
        $this->assertFalse($declined->approved);
    }
}

<?php

namespace App\Services\Payment;

/**
 * Immutable result returned by the payment gateway.
 */
class GatewayResult
{
    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public function __construct(
        public readonly bool $approved,
        public readonly string $transactionId,
        public readonly string $status,
    ) {}

    public static function approved(string $transactionId): self
    {
        return new self(true, $transactionId, self::STATUS_APPROVED);
    }

    public static function declined(string $transactionId): self
    {
        return new self(false, $transactionId, self::STATUS_DECLINED);
    }
}

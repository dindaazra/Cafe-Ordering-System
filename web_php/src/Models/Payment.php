<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use DateTimeImmutable;

abstract class Payment
{
    private string $paymentId;
    private float $amount;
    private PaymentStatus $status;
    private ?DateTimeImmutable $paidAt = null;

    public function __construct(string $paymentId, float $amount)
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Payment amount cannot be negative.');
        }

        $this->paymentId = $paymentId;
        $this->amount = $amount;
        $this->status = PaymentStatus::PENDING;
    }

    abstract public function pay(): bool;

    abstract public function getMethodName(): string;

    protected function markSuccess(): void
    {
        $this->status = PaymentStatus::SUCCESS;
        $this->paidAt = new DateTimeImmutable();
    }

    protected function markFailed(): void
    {
        $this->status = PaymentStatus::FAILED;
        $this->paidAt = null;
    }

    public function getPaymentId(): string
    {
        return $this->paymentId;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }
}

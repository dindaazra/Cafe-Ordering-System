<?php

declare(strict_types=1);

namespace App\Models;

class CashPayment extends Payment
{
    private float $cashGiven;
    private float $change = 0.0;

    public function __construct(string $paymentId, float $amount, float $cashGiven)
    {
        parent::__construct($paymentId, $amount);
        $this->cashGiven = $cashGiven;
    }

    public function pay(): bool
    {
        if ($this->getAmount() <= 0 || $this->cashGiven < $this->getAmount()) {
            $this->change = 0.0;
            $this->markFailed();
            return false;
        }

        $this->change = $this->cashGiven - $this->getAmount();
        $this->markSuccess();
        return true;
    }

    public function getMethodName(): string
    {
        return 'Cash';
    }

    public function getCashGiven(): float
    {
        return $this->cashGiven;
    }

    public function getChange(): float
    {
        return $this->change;
    }
}

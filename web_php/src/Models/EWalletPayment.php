<?php

declare(strict_types=1);

namespace App\Models;

class EWalletPayment extends Payment
{
    private string $provider;
    private string $accountNumber;

    public function __construct(
        string $paymentId,
        float $amount,
        string $provider,
        string $accountNumber
    ) {
        parent::__construct($paymentId, $amount);
        $this->provider = trim($provider);
        $this->accountNumber = trim($accountNumber);
    }

    public function pay(): bool
    {
        $validAccount = strlen(preg_replace('/\D/', '', $this->accountNumber) ?? '') >= 8;

        if ($this->getAmount() <= 0 || $this->provider === '' || !$validAccount) {
            $this->markFailed();
            return false;
        }

        $this->markSuccess();
        return true;
    }

    public function getMethodName(): string
    {
        return 'E-Wallet (' . $this->provider . ')';
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getAccountNumber(): string
    {
        return $this->accountNumber;
    }
}

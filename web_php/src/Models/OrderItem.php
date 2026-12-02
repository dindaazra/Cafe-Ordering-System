<?php

declare(strict_types=1);

namespace App\Models;

class OrderItem
{
    private MenuItem $menuItem;
    private int $quantity;

    public function __construct(MenuItem $menuItem, int $quantity)
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero.');
        }

        $this->menuItem = $menuItem;
        $this->quantity = $quantity;
    }

    public function getSubtotal(): float
    {
        return $this->menuItem->getPrice() * $this->quantity;
    }

    public function increaseQuantity(int $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Increase amount must be greater than zero.');
        }

        $this->quantity += $amount;
    }

    public function getMenuItem(): MenuItem
    {
        return $this->menuItem;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }
}

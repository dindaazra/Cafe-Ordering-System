<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use DateTimeImmutable;

class Order
{
    private string $orderId;
    private Customer $customer;

    /** @var OrderItem[] */
    private array $items = [];

    private OrderStatus $status;
    private ?Payment $payment = null;
    private DateTimeImmutable $createdAt;

    public function __construct(string $orderId, Customer $customer)
    {
        $this->orderId = $orderId;
        $this->customer = $customer;
        $this->status = OrderStatus::PENDING;
        $this->createdAt = new DateTimeImmutable();
    }

    public function addItem(MenuItem $menuItem, int $quantity): void
    {
        if ($this->status !== OrderStatus::PENDING) {
            throw new \LogicException('Items can only be added to a PENDING order.');
        }

        if (!$menuItem->isAvailable()) {
            throw new \InvalidArgumentException("Menu item '{$menuItem->getName()}' is currently unavailable.");
        }

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero.');
        }

        foreach ($this->items as $existingItem) {
            if ($existingItem->getMenuItem()->getId() === $menuItem->getId()) {
                $existingItem->increaseQuantity($quantity);
                return;
            }
        }

        $this->items[] = new OrderItem($menuItem, $quantity);
    }

    public function removeItem(string $menuItemId): bool
    {
        if ($this->status !== OrderStatus::PENDING) {
            return false;
        }

        foreach ($this->items as $index => $item) {
            if ($item->getMenuItem()->getId() === $menuItemId) {
                array_splice($this->items, $index, 1);
                return true;
            }
        }

        return false;
    }

    public function calculateTotal(): float
    {
        $total = 0.0;
        foreach ($this->items as $item) {
            $total += $item->getSubtotal();
        }

        return $total;
    }

    public function checkout(Payment $payment): bool
    {
        if ($this->status !== OrderStatus::PENDING) {
            throw new \LogicException('Only PENDING orders can be checked out.');
        }

        if (empty($this->items)) {
            throw new \LogicException('Cannot checkout an empty order.');
        }

        $expectedTotal = $this->calculateTotal();
        if (abs($payment->getAmount() - $expectedTotal) > 0.001) {
            throw new \InvalidArgumentException('Payment amount does not match the order total.');
        }

        $this->payment = $payment;

        if ($payment->pay()) {
            $this->status = OrderStatus::PAID;
            return true;
        }

        return false;
    }

    public function markProcessing(): void
    {
        if ($this->status !== OrderStatus::PAID) {
            throw new \LogicException('Only PAID orders can be marked as PROCESSING.');
        }

        $this->status = OrderStatus::PROCESSING;
    }

    public function markCompleted(): void
    {
        if ($this->status !== OrderStatus::PROCESSING) {
            throw new \LogicException('Only PROCESSING orders can be marked as COMPLETED.');
        }

        $this->status = OrderStatus::COMPLETED;
    }

    public function cancel(): void
    {
        if ($this->status === OrderStatus::COMPLETED || $this->status === OrderStatus::CANCELLED) {
            throw new \LogicException("Cannot cancel an order that is already {$this->status->value}.");
        }

        $this->status = OrderStatus::CANCELLED;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    /**
     * @return OrderItem[]
     */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}

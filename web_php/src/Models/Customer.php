<?php

declare(strict_types=1);

namespace App\Models;

class Customer extends User
{
    private string $phone;

    /** @var Order[] */
    private array $orderHistory = [];

    public function __construct(
        string $id,
        string $name,
        string $email,
        string $password,
        string $phone
    ) {
        parent::__construct($id, $name, $email, $password);
        $this->phone = $phone;
    }

    public function createOrder(): Order
    {
        $orderId = 'ORD-' . strtoupper(bin2hex(random_bytes(3)));
        $order = new Order($orderId, $this);
        $this->orderHistory[] = $order;

        return $order;
    }

    /**
     * @return Order[]
     */
    public function getOrderHistory(): array
    {
        return $this->orderHistory;
    }

    public function getRole(): string
    {
        return 'Customer';
    }

    public function getPhone(): string
    {
        return $this->phone;
    }
}

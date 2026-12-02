<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MenuCategory;

class MenuItem
{
    private string $id;
    private string $name;
    private float $price;
    private bool $available;
    private MenuCategory $category;

    public function __construct(
        string $id,
        string $name,
        float $price,
        MenuCategory $category,
        bool $available = true
    ) {
        if ($price < 0) {
            throw new \InvalidArgumentException('Price cannot be negative.');
        }

        $this->id = $id;
        $this->name = $name;
        $this->price = $price;
        $this->category = $category;
        $this->available = $available;
    }

    public function updatePrice(float $newPrice): void
    {
        if ($newPrice < 0) {
            throw new \InvalidArgumentException('Price cannot be negative.');
        }

        $this->price = $newPrice;
    }

    public function setAvailable(bool $available): void
    {
        $this->available = $available;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPrice(): float
    {
        return $this->price;
    }

    public function getCategory(): MenuCategory
    {
        return $this->category;
    }
}

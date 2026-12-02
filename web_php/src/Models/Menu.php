<?php

declare(strict_types=1);

namespace App\Models;

class Menu
{
    /** @var array<string, MenuItem> */
    private array $items = [];

    public function addItem(MenuItem $item): void
    {
        $this->items[$item->getId()] = $item;
    }

    public function removeItem(string $itemId): bool
    {
        if (!isset($this->items[$itemId])) {
            return false;
        }

        unset($this->items[$itemId]);
        return true;
    }

    public function findById(string $itemId): ?MenuItem
    {
        return $this->items[$itemId] ?? null;
    }

    /**
     * @return MenuItem[]
     */
    public function getAvailableItems(): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(MenuItem $item): bool => $item->isAvailable()
        ));
    }

    /**
     * @return array<string, MenuItem>
     */
    public function getAllItems(): array
    {
        return $this->items;
    }

    public function display(): void
    {
        if (empty($this->items)) {
            echo "Menu is empty.\n";
            return;
        }

        foreach ($this->items as $item) {
            $status = $item->isAvailable() ? 'Available' : 'Sold Out';
            echo sprintf(
                "[%s] %s (%s) - Rp %s [%s]\n",
                $item->getId(),
                $item->getName(),
                $item->getCategory()->value,
                number_format($item->getPrice(), 0, ',', '.'),
                $status
            );
        }
    }
}

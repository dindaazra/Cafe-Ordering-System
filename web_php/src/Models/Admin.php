<?php

declare(strict_types=1);

namespace App\Models;

class Admin extends User
{
    private Menu $menu;

    public function __construct(
        string $id,
        string $name,
        string $email,
        string $password,
        Menu $menu
    ) {
        parent::__construct($id, $name, $email, $password);
        $this->menu = $menu;
    }

    public function addMenuItem(MenuItem $item): void
    {
        $this->menu->addItem($item);
    }

    public function updateMenuPrice(string $itemId, float $newPrice): void
    {
        $item = $this->menu->findById($itemId);
        if ($item === null) {
            throw new \InvalidArgumentException("Menu item '{$itemId}' not found.");
        }

        $item->updatePrice($newPrice);
    }

    public function setMenuAvailability(string $itemId, bool $available): void
    {
        $item = $this->menu->findById($itemId);
        if ($item === null) {
            throw new \InvalidArgumentException("Menu item '{$itemId}' not found.");
        }

        $item->setAvailable($available);
    }

    public function removeMenuItem(string $itemId): void
    {
        if (!$this->menu->removeItem($itemId)) {
            throw new \InvalidArgumentException("Menu item '{$itemId}' not found.");
        }
    }

    public function getRole(): string
    {
        return 'Admin';
    }

    public function getMenu(): Menu
    {
        return $this->menu;
    }
}

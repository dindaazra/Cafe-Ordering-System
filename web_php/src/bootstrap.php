<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

use App\Enums\MenuCategory;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\MenuItem;

function createInitialCafeState(): array
{
    $menu = new Menu();

    $seedItems = [
        new MenuItem('M01', 'Caramel Macchiato', 32000, MenuCategory::DRINK, true),
        new MenuItem('M02', 'Iced Americano', 24000, MenuCategory::DRINK, true),
        new MenuItem('M03', 'Matcha Latte', 30000, MenuCategory::DRINK, true),
        new MenuItem('M04', 'Chicken Katsu Rice Bowl', 42000, MenuCategory::FOOD, true),
        new MenuItem('M05', 'Truffle Fries', 28000, MenuCategory::FOOD, true),
        new MenuItem('M06', 'Beef Croissant Sandwich', 38000, MenuCategory::FOOD, true),
        new MenuItem('M07', 'Tiramisu Slice', 35000, MenuCategory::DESSERT, true),
        new MenuItem('M08', 'Burnt Cheesecake', 39000, MenuCategory::DESSERT, false),
    ];

    foreach ($seedItems as $item) {
        $menu->addItem($item);
    }

    $admin = new Admin(
        'ADM-01',
        'Rina (Cafe Admin)',
        'admin@cafe.test',
        'admin123',
        $menu
    );

    $customers = [
        'CUST-01' => new Customer(
            'CUST-01',
            'Dinda Azra',
            'dinda@cafe.test',
            'customer123',
            '081234567890'
        ),
        'CUST-02' => new Customer(
            'CUST-02',
            'Budi Santoso',
            'budi@cafe.test',
            'customer123',
            '089876543210'
        ),
    ];

    return [
        'menu' => $menu,
        'admin' => $admin,
        'customers' => $customers,
        'currentUserId' => null,
        'currentRole' => null,
        'activeOrderId' => null,
    ];
}

function getCafeState(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['cafe_state']) || !is_array($_SESSION['cafe_state'])) {
        $_SESSION['cafe_state'] = createInitialCafeState();
    }

    return $_SESSION['cafe_state'];
}

function saveCafeState(array $state): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $_SESSION['cafe_state'] = $state;
}

function formatRupiah(float $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

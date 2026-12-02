<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use App\Enums\MenuCategory;
use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\CashPayment;
use App\Models\Customer;
use App\Models\EWalletPayment;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Order;

$state = getCafeState();

/** @var Menu $menu */
$menu = $state['menu'];
/** @var Admin $admin */
$admin = $state['admin'];
/** @var array<string, Customer> $customers */
$customers = $state['customers'];

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirectWithFlash(string $type, string $message): never
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: index.php');
    exit;
}

function findOrderInState(array $state, string $orderId): ?Order
{
    foreach ($state['customers'] as $customer) {
        foreach ($customer->getOrderHistory() as $order) {
            if ($order->getOrderId() === $orderId) {
                return $order;
            }
        }
    }

    return null;
}

function statusBadgeClass(string $status): string
{
    return match (strtoupper($status)) {
        'FOOD' => 'badge-food',
        'DRINK' => 'badge-drink',
        'DESSERT' => 'badge-dessert',
        'PENDING' => 'badge-pending',
        'PAID' => 'badge-paid',
        'PROCESSING' => 'badge-processing',
        'COMPLETED' => 'badge-completed',
        'SUCCESS' => 'badge-success',
        'CANCELLED' => 'badge-cancelled',
        'FAILED' => 'badge-failed',
        default => 'badge-pending',
    };
}

$currentUser = null;
if ($state['currentRole'] === 'Admin') {
    $currentUser = $admin;
} elseif ($state['currentRole'] === 'Customer' && isset($customers[$state['currentUserId']])) {
    $currentUser = $customers[$state['currentUserId']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    try {
        switch ($action) {
            case 'login':
                $email = trim((string) ($_POST['email'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');

                if ($admin->login($email, $password)) {
                    $state['currentUserId'] = $admin->getId();
                    $state['currentRole'] = $admin->getRole();
                    $state['activeOrderId'] = null;
                    saveCafeState($state);
                    redirectWithFlash('success', "Welcome back, {$admin->getName()} ({$admin->getRole()})!");
                }

                foreach ($customers as $customer) {
                    if ($customer->login($email, $password)) {
                        $state['currentUserId'] = $customer->getId();
                        $state['currentRole'] = $customer->getRole();
                        $state['activeOrderId'] = null;
                        saveCafeState($state);
                        redirectWithFlash('success', "Welcome, {$customer->getName()} ({$customer->getRole()})!");
                    }
                }

                redirectWithFlash('error', 'Invalid email or password.');

            case 'logout':
                $state['currentUserId'] = null;
                $state['currentRole'] = null;
                $state['activeOrderId'] = null;
                saveCafeState($state);
                redirectWithFlash('success', 'You have been logged out.');

            case 'reset_demo':
                $state = createInitialCafeState();
                saveCafeState($state);
                redirectWithFlash('success', 'Demo data has been reset to initial state.');

            case 'create_order':
                if (!$currentUser instanceof Customer) {
                    throw new \RuntimeException('Only customers can create orders.');
                }
                $order = $currentUser->createOrder();
                $state['activeOrderId'] = $order->getOrderId();
                saveCafeState($state);
                redirectWithFlash('success', "Order {$order->getOrderId()} created.");

            case 'add_to_order':
                if (!$currentUser instanceof Customer) {
                    throw new \RuntimeException('Only customers can add items to an order.');
                }

                $itemId = (string) ($_POST['item_id'] ?? '');
                $quantity = (int) ($_POST['quantity'] ?? 1);
                $menuItem = $menu->findById($itemId);
                if ($menuItem === null) {
                    throw new \InvalidArgumentException('Menu item not found.');
                }

                $activeOrder = null;
                if ($state['activeOrderId'] !== null) {
                    $candidate = findOrderInState($state, (string) $state['activeOrderId']);
                    if ($candidate !== null && $candidate->getStatus() === OrderStatus::PENDING) {
                        $activeOrder = $candidate;
                    }
                }

                if ($activeOrder === null) {
                    $activeOrder = $currentUser->createOrder();
                    $state['activeOrderId'] = $activeOrder->getOrderId();
                }

                $activeOrder->addItem($menuItem, $quantity);
                saveCafeState($state);
                redirectWithFlash('success', "Added {$quantity}x {$menuItem->getName()} to order {$activeOrder->getOrderId()}.");

            case 'remove_order_item':
                if (!$currentUser instanceof Customer) {
                    throw new \RuntimeException('Unauthorized action.');
                }

                $orderId = (string) ($_POST['order_id'] ?? '');
                $itemId = (string) ($_POST['item_id'] ?? '');
                $order = findOrderInState($state, $orderId);
                if ($order === null || $order->getCustomer()->getId() !== $currentUser->getId()) {
                    throw new \RuntimeException('Order not found.');
                }

                if ($order->removeItem($itemId)) {
                    saveCafeState($state);
                    redirectWithFlash('success', 'Item removed from order.');
                }

                redirectWithFlash('error', 'Failed to remove item from order.');

            case 'checkout_order':
                if (!$currentUser instanceof Customer) {
                    throw new \RuntimeException('Only customers can checkout orders.');
                }

                $orderId = (string) ($_POST['order_id'] ?? '');
                $order = findOrderInState($state, $orderId);
                if ($order === null || $order->getCustomer()->getId() !== $currentUser->getId()) {
                    throw new \RuntimeException('Order not found.');
                }

                $method = (string) ($_POST['payment_method'] ?? 'cash');
                $total = $order->calculateTotal();
                $paymentId = 'PAY-' . strtoupper(bin2hex(random_bytes(3)));

                if ($method === 'cash') {
                    $cashGiven = (float) ($_POST['cash_given'] ?? 0);
                    $payment = new CashPayment($paymentId, $total, $cashGiven);
                } elseif ($method === 'ewallet') {
                    $provider = (string) ($_POST['provider'] ?? '');
                    $accountNumber = (string) ($_POST['account_number'] ?? '');
                    $payment = new EWalletPayment($paymentId, $total, $provider, $accountNumber);
                } else {
                    throw new \InvalidArgumentException('Unsupported payment method.');
                }

                $success = $order->checkout($payment);
                saveCafeState($state);

                if ($success) {
                    $state['activeOrderId'] = null;
                    saveCafeState($state);
                    $msg = "Payment via {$payment->getMethodName()} succeeded! Order {$order->getOrderId()} is now PAID.";
                    if ($payment instanceof CashPayment) {
                        $msg .= ' Change: ' . formatRupiah($payment->getChange());
                    }
                    redirectWithFlash('success', $msg);
                }

                redirectWithFlash('error', "Payment via {$payment->getMethodName()} failed. Please check your payment details (cash must cover total, e-wallet account needs at least 8 digits).");

            case 'cancel_order':
                if ($currentUser === null) {
                    throw new \RuntimeException('Please log in first.');
                }

                $orderId = (string) ($_POST['order_id'] ?? '');
                $order = findOrderInState($state, $orderId);
                if ($order === null) {
                    throw new \RuntimeException('Order not found.');
                }

                if ($currentUser instanceof Customer && $order->getCustomer()->getId() !== $currentUser->getId()) {
                    throw new \RuntimeException('Unauthorized.');
                }

                $order->cancel();
                if ($state['activeOrderId'] === $orderId) {
                    $state['activeOrderId'] = null;
                }
                saveCafeState($state);
                redirectWithFlash('success', "Order {$orderId} has been cancelled.");

            case 'admin_add_item':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can add menu items.');
                }

                $id = strtoupper(trim((string) ($_POST['id'] ?? '')));
                $name = trim((string) ($_POST['name'] ?? ''));
                $price = (float) ($_POST['price'] ?? 0);
                $category = MenuCategory::from((string) ($_POST['category'] ?? 'FOOD'));
                $available = isset($_POST['available']);

                if ($id === '' || $name === '') {
                    throw new \InvalidArgumentException('Item ID and name are required.');
                }

                $admin->addMenuItem(new MenuItem($id, $name, $price, $category, $available));
                saveCafeState($state);
                redirectWithFlash('success', "Menu item [{$id}] {$name} added.");

            case 'admin_update_price':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can update prices.');
                }

                $itemId = (string) ($_POST['item_id'] ?? '');
                $newPrice = (float) ($_POST['new_price'] ?? 0);
                $admin->updateMenuPrice($itemId, $newPrice);
                saveCafeState($state);
                redirectWithFlash('success', "Updated price for item {$itemId} to " . formatRupiah($newPrice) . '.');

            case 'admin_toggle_availability':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can change availability.');
                }

                $itemId = (string) ($_POST['item_id'] ?? '');
                $available = ((string) ($_POST['available'] ?? '0')) === '1';
                $admin->setMenuAvailability($itemId, $available);
                saveCafeState($state);
                redirectWithFlash('success', "Updated availability for item {$itemId}.");

            case 'admin_remove_item':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can remove menu items.');
                }

                $itemId = (string) ($_POST['item_id'] ?? '');
                $admin->removeMenuItem($itemId);
                saveCafeState($state);
                redirectWithFlash('success', "Removed menu item {$itemId}.");

            case 'admin_mark_processing':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can update order status.');
                }

                $orderId = (string) ($_POST['order_id'] ?? '');
                $order = findOrderInState($state, $orderId);
                if ($order === null) {
                    throw new \RuntimeException('Order not found.');
                }

                $order->markProcessing();
                saveCafeState($state);
                redirectWithFlash('success', "Order {$orderId} is now PROCESSING.");

            case 'admin_mark_completed':
                if (!$currentUser instanceof Admin) {
                    throw new \RuntimeException('Only admin can complete orders.');
                }

                $orderId = (string) ($_POST['order_id'] ?? '');
                $order = findOrderInState($state, $orderId);
                if ($order === null) {
                    throw new \RuntimeException('Order not found.');
                }

                $order->markCompleted();
                saveCafeState($state);
                redirectWithFlash('success', "Order {$orderId} is now COMPLETED.");

            default:
                redirectWithFlash('error', 'Unknown action.');
        }
    } catch (\Throwable $e) {
        redirectWithFlash('error', $e->getMessage());
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$categoryFilter = strtoupper((string) ($_GET['category'] ?? 'ALL'));
$activeOrder = null;
if ($currentUser instanceof Customer && $state['activeOrderId'] !== null) {
    $candidate = findOrderInState($state, (string) $state['activeOrderId']);
    if ($candidate !== null && $candidate->getStatus() === OrderStatus::PENDING) {
        $activeOrder = $candidate;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cafe Ordering System (Native PHP OOP)</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
    <div class="brand">
        <div>
            <h1>Cafe Ordering System</h1>
            <div class="brand-sub">Native PHP 8.2 OOP &bull; Class Diagram Implementation</div>
        </div>
    </div>
    <div class="topbar-actions">
        <?php if ($currentUser !== null): ?>
            <span class="user-pill">
                <?= esc($currentUser->getName()) ?> (<?= esc($currentUser->getRole()) ?>)
            </span>
            <form method="post" style="display:inline;">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-light btn-sm">Logout</button>
            </form>
        <?php endif; ?>
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="reset_demo">
            <button type="submit" class="btn btn-light btn-sm">Reset Demo Data</button>
        </form>
    </div>
</header>

<main class="container">
    <?php if (is_array($flash)): ?>
        <div class="flash <?= $flash['type'] === 'success' ? 'flash-success' : 'flash-error' ?>">
            <?= esc((string) $flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($currentUser === null): ?>
        <div class="login-wrap">
            <div class="card">
                <h2 class="card-title">Sign In</h2>
                <form method="post" id="login-form">
                    <input type="hidden" name="action" value="login">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required placeholder="e.g. dinda@cafe.test">
                    </div>
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required placeholder="Enter password">
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Login</button>
                </form>

                <div class="demo-box">
                    <strong>Akun Demo (klik untuk isi otomatis):</strong>
                    <div class="demo-actions">
                        <button type="button" class="btn btn-outline btn-sm"
                                onclick="fillLogin('dinda@cafe.test', 'customer123')">
                            Customer (Dinda)
                        </button>
                        <button type="button" class="btn btn-outline btn-sm"
                                onclick="fillLogin('budi@cafe.test', 'customer123')">
                            Customer (Budi)
                        </button>
                        <button type="button" class="btn btn-outline btn-sm"
                                onclick="fillLogin('admin@cafe.test', 'admin123')">
                            Admin (Rina)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($currentUser instanceof Customer): ?>
        <?php
        $availableItems = $menu->getAvailableItems();
        $filteredItems = array_filter($availableItems, static function (MenuItem $item) use ($categoryFilter): bool {
            return $categoryFilter === 'ALL' || $item->getCategory()->value === $categoryFilter;
        });
        $orderHistory = array_reverse($currentUser->getOrderHistory());
        ?>
        <div class="grid-2">
            <div>
                <div class="card">
                    <div class="card-title">
                        <span>Menu Tersedia</span>
                        <span class="muted"><?= count($availableItems) ?> item tersedia</span>
                    </div>

                    <div class="filter-tabs">
                        <?php foreach (['ALL', 'FOOD', 'DRINK', 'DESSERT'] as $cat): ?>
                            <a href="?category=<?= esc($cat) ?>"
                               class="filter-tab <?= $categoryFilter === $cat ? 'active' : '' ?>">
                                <?= esc($cat) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="menu-grid">
                        <?php foreach ($filteredItems as $item): ?>
                            <div class="menu-card">
                                <div>
                                    <span class="badge <?= statusBadgeClass($item->getCategory()->value) ?>">
                                        <?= esc($item->getCategory()->value) ?>
                                    </span>
                                    <h3><?= esc($item->getName()) ?></h3>
                                    <div class="muted">ID: <?= esc($item->getId()) ?></div>
                                </div>
                                <div>
                                    <div class="price" style="margin-bottom:0.6rem;">
                                        <?= esc(formatRupiah($item->getPrice())) ?>
                                    </div>
                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="action" value="add_to_order">
                                        <input type="hidden" name="item_id" value="<?= esc($item->getId()) ?>">
                                        <input type="number" name="quantity" value="1" min="1" max="50" required>
                                        <button type="submit" class="btn btn-primary btn-sm" style="flex:1;">+ Tambah</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div>
                <div class="card">
                    <div class="card-title">
                        <span>Pesanan Aktif</span>
                        <?php if ($activeOrder !== null): ?>
                            <span class="badge <?= statusBadgeClass($activeOrder->getStatus()->value) ?>">
                                <?= esc($activeOrder->getStatus()->value) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($activeOrder === null): ?>
                        <p class="muted" style="margin-bottom:1rem;">
                            Belum ada pesanan aktif. Pilih menu di sebelah kiri atau buat pesanan baru.
                        </p>
                        <form method="post">
                            <input type="hidden" name="action" value="create_order">
                            <button type="submit" class="btn btn-primary" style="width:100%;">Buat Pesanan Baru</button>
                        </form>
                    <?php else: ?>
                        <div class="muted" style="margin-bottom:0.75rem;">
                            Order ID: <strong><?= esc($activeOrder->getOrderId()) ?></strong>
                        </div>

                        <?php if (empty($activeOrder->getItems())): ?>
                            <p class="muted">Keranjang pesanan masih kosong. Tambahkan item dari menu.</p>
                        <?php else: ?>
                            <table>
                                <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Subtotal</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($activeOrder->getItems() as $orderItem): ?>
                                    <tr>
                                        <td><?= esc($orderItem->getMenuItem()->getName()) ?></td>
                                        <td><?= $orderItem->getQuantity() ?></td>
                                        <td><?= esc(formatRupiah($orderItem->getSubtotal())) ?></td>
                                        <td>
                                            <form method="post">
                                                <input type="hidden" name="action" value="remove_order_item">
                                                <input type="hidden" name="order_id" value="<?= esc($activeOrder->getOrderId()) ?>">
                                                <input type="hidden" name="item_id" value="<?= esc($orderItem->getMenuItem()->getId()) ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>

                            <div class="total-row">
                                <span>Total</span>
                                <span><?= esc(formatRupiah($activeOrder->calculateTotal())) ?></span>
                            </div>

                            <form method="post" class="payment-box">
                                <input type="hidden" name="action" value="checkout_order">
                                <input type="hidden" name="order_id" value="<?= esc($activeOrder->getOrderId()) ?>">

                                <div class="radio-row">
                                    <label>
                                        <input type="radio" name="payment_method" value="cash" checked onchange="togglePaymentFields()">
                                        Cash
                                    </label>
                                    <label>
                                        <input type="radio" name="payment_method" value="ewallet" onchange="togglePaymentFields()">
                                        E-Wallet
                                    </label>
                                </div>

                                <div id="cash-fields" class="form-group">
                                    <label for="cash_given">Uang Tunai Diberikan (Rp)</label>
                                    <input type="number" id="cash_given" name="cash_given"
                                           min="0" step="1000"
                                           value="<?= (int) $activeOrder->calculateTotal() ?>">
                                </div>

                                <div id="ewallet-fields" style="display:none;">
                                    <div class="form-group">
                                        <label for="provider">Provider E-Wallet</label>
                                        <select id="provider" name="provider">
                                            <option value="GoPay">GoPay</option>
                                            <option value="OVO">OVO</option>
                                            <option value="DANA">DANA</option>
                                            <option value="ShopeePay">ShopeePay</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="account_number">Nomor Akun / HP</label>
                                        <input type="text" id="account_number" name="account_number"
                                               value="<?= esc($currentUser->getPhone()) ?>">
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-success" style="width:100%;">
                                    Bayar & Checkout
                                </button>
                            </form>
                        <?php endif; ?>

                        <form method="post" style="margin-top:0.75rem;">
                            <input type="hidden" name="action" value="cancel_order">
                            <input type="hidden" name="order_id" value="<?= esc($activeOrder->getOrderId()) ?>">
                            <button type="submit" class="btn btn-outline btn-sm" style="width:100%;">Batalkan Pesanan</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <h2 class="card-title">Riwayat Pesanan</h2>
                    <?php if (empty($orderHistory)): ?>
                        <p class="muted">Belum ada riwayat pesanan.</p>
                    <?php else: ?>
                        <?php foreach ($orderHistory as $hist): ?>
                            <div style="border-bottom:1px solid var(--border); padding:0.75rem 0;">
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <strong><?= esc($hist->getOrderId()) ?></strong>
                                    <span class="badge <?= statusBadgeClass($hist->getStatus()->value) ?>">
                                        <?= esc($hist->getStatus()->value) ?>
                                    </span>
                                </div>
                                <div class="muted" style="margin:0.25rem 0;">
                                    <?= esc($hist->getCreatedAt()->format('d M Y H:i:s')) ?> &bull;
                                    Total: <strong><?= esc(formatRupiah($hist->calculateTotal())) ?></strong>
                                </div>
                                <?php if ($hist->getPayment() !== null): ?>
                                    <?php $pay = $hist->getPayment(); ?>
                                    <div class="muted">
                                        Metode: <?= esc($pay->getMethodName()) ?>
                                        <span class="badge <?= statusBadgeClass($pay->getStatus()->value) ?>">
                                            <?= esc($pay->getStatus()->value) ?>
                                        </span>
                                        <?php if ($pay instanceof CashPayment && $pay->getChange() > 0): ?>
                                            (Kembalian: <?= esc(formatRupiah($pay->getChange())) ?>)
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php elseif ($currentUser instanceof Admin): ?>
        <?php
        $allMenuItems = $menu->getAllItems();
        $allOrders = [];
        foreach ($customers as $customer) {
            foreach ($customer->getOrderHistory() as $order) {
                $allOrders[] = $order;
            }
        }
        usort($allOrders, static fn(Order $a, Order $b): int => $b->getCreatedAt() <=> $a->getCreatedAt());
        ?>
        <div class="grid-2">
            <div class="card">
                <div class="card-title">
                    <span>Kelola Daftar Menu</span>
                    <span class="muted"><?= count($allMenuItems) ?> item total</span>
                </div>
                <table>
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama & Kategori</th>
                        <th>Harga</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allMenuItems as $item): ?>
                        <tr>
                            <td><strong><?= esc($item->getId()) ?></strong></td>
                            <td>
                                <div><?= esc($item->getName()) ?></div>
                                <span class="badge <?= statusBadgeClass($item->getCategory()->value) ?>">
                                    <?= esc($item->getCategory()->value) ?>
                                </span>
                            </td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="action" value="admin_update_price">
                                    <input type="hidden" name="item_id" value="<?= esc($item->getId()) ?>">
                                    <input type="number" name="new_price" value="<?= (int) $item->getPrice() ?>" min="0" step="1000" style="width:105px;">
                                    <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                                </form>
                            </td>
                            <td>
                                <form method="post">
                                    <input type="hidden" name="action" value="admin_toggle_availability">
                                    <input type="hidden" name="item_id" value="<?= esc($item->getId()) ?>">
                                    <input type="hidden" name="available" value="<?= $item->isAvailable() ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-sm <?= $item->isAvailable() ? 'btn-success' : 'btn-warning' ?>">
                                        <?= $item->isAvailable() ? 'Available' : 'Sold Out' ?>
                                    </button>
                                </form>
                            </td>
                            <td>
                                <form method="post" onsubmit="return confirm('Hapus menu ini?');">
                                    <input type="hidden" name="action" value="admin_remove_item">
                                    <input type="hidden" name="item_id" value="<?= esc($item->getId()) ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div>
                <div class="card">
                    <h2 class="card-title">Tambah Menu Baru</h2>
                    <form method="post">
                        <input type="hidden" name="action" value="admin_add_item">
                        <div class="form-group">
                            <label for="id">ID Menu</label>
                            <input type="text" id="id" name="id" required placeholder="e.g. M09">
                        </div>
                        <div class="form-group">
                            <label for="name">Nama Menu</label>
                            <input type="text" id="name" name="name" required placeholder="e.g. Hazelnut Latte">
                        </div>
                        <div class="form-group">
                            <label for="price">Harga (Rp)</label>
                            <input type="number" id="price" name="price" min="0" step="1000" required placeholder="30000">
                        </div>
                        <div class="form-group">
                            <label for="category">Kategori</label>
                            <select id="category" name="category">
                                <?php foreach (MenuCategory::cases() as $cat): ?>
                                    <option value="<?= esc($cat->value) ?>"><?= esc($cat->value) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="display:flex; align-items:center; gap:0.5rem;">
                                <input type="checkbox" name="available" checked style="width:auto;">
                                Tersedia (Available)
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary" style="width:100%;">Tambah MenuItem</button>
                    </form>
                </div>

                <div class="card">
                    <h2 class="card-title">Antrean Pesanan Pelanggan</h2>
                    <?php if (empty($allOrders)): ?>
                        <p class="muted">Belum ada pesanan dari pelanggan.</p>
                    <?php else: ?>
                        <?php foreach ($allOrders as $order): ?>
                            <div style="border-bottom:1px solid var(--border); padding:0.75rem 0;">
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <strong><?= esc($order->getOrderId()) ?></strong>
                                    <span class="badge <?= statusBadgeClass($order->getStatus()->value) ?>">
                                        <?= esc($order->getStatus()->value) ?>
                                    </span>
                                </div>
                                <div class="muted" style="margin:0.25rem 0;">
                                    Pelanggan: <?= esc($order->getCustomer()->getName()) ?> &bull;
                                    Total: <strong><?= esc(formatRupiah($order->calculateTotal())) ?></strong>
                                </div>
                                <div style="display:flex; gap:0.4rem; margin-top:0.5rem; flex-wrap:wrap;">
                                    <?php if ($order->getStatus() === OrderStatus::PAID): ?>
                                        <form method="post">
                                            <input type="hidden" name="action" value="admin_mark_processing">
                                            <input type="hidden" name="order_id" value="<?= esc($order->getOrderId()) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Proses Pesanan</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($order->getStatus() === OrderStatus::PROCESSING): ?>
                                        <form method="post">
                                            <input type="hidden" name="action" value="admin_mark_completed">
                                            <input type="hidden" name="order_id" value="<?= esc($order->getOrderId()) ?>">
                                            <button type="submit" class="btn btn-success btn-sm">Selesaikan</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($order->getStatus() === OrderStatus::PENDING || $order->getStatus() === OrderStatus::PAID): ?>
                                        <form method="post">
                                            <input type="hidden" name="action" value="cancel_order">
                                            <input type="hidden" name="order_id" value="<?= esc($order->getOrderId()) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Batalkan</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<script>
function fillLogin(email, password) {
    document.getElementById('email').value = email;
    document.getElementById('password').value = password;
}

function togglePaymentFields() {
    const selected = document.querySelector('input[name="payment_method"]:checked');
    if (!selected) return;
    const isCash = selected.value === 'cash';
    document.getElementById('cash-fields').style.display = isCash ? 'block' : 'none';
    document.getElementById('ewallet-fields').style.display = isCash ? 'none' : 'block';
}
</script>
</body>
</html>

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Enums\MenuCategory;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\CashPayment;
use App\Models\Customer;
use App\Models\EWalletPayment;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Order;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

// 1. Test Menu & Admin
$menu = new Menu();
$admin = new Admin('ADM-1', 'Admin', 'admin@cafe.test', 'secret', $menu);
assertTrue($admin->getRole() === 'Admin', 'Admin::getRole() should return Admin');
assertTrue($admin->login('admin@cafe.test', 'secret'), 'Admin::login() valid credentials');
assertTrue(!$admin->login('admin@cafe.test', 'wrong'), 'Admin::login() invalid credentials');

$coffee = new MenuItem('M01', 'Americano', 25000, MenuCategory::DRINK, true);
$cake = new MenuItem('M02', 'Cheesecake', 35000, MenuCategory::DESSERT, true);
$pasta = new MenuItem('M03', 'Carbonara', 45000, MenuCategory::FOOD, false);

$admin->addMenuItem($coffee);
$admin->addMenuItem($cake);
$admin->addMenuItem($pasta);

assertTrue($menu->findById('M01') === $coffee, 'Menu::findById() finds added item');
assertTrue(count($menu->getAvailableItems()) === 2, 'Menu::getAvailableItems() excludes unavailable items');

$admin->updateMenuPrice('M01', 27000);
assertTrue($coffee->getPrice() === 27000.0, 'Admin::updateMenuPrice() updates item price');

$admin->setMenuAvailability('M03', true);
assertTrue($pasta->isAvailable(), 'Admin::setMenuAvailability() enables item');
assertTrue(count($menu->getAvailableItems()) === 3, 'Menu::getAvailableItems() now has 3 items');

$admin->removeMenuItem('M03');
assertTrue($menu->findById('M03') === null, 'Admin::removeMenuItem() removes item');

// Capture Menu::display() output
ob_start();
$menu->display();
$displayOutput = (string) ob_get_clean();
assertTrue(str_contains($displayOutput, 'Americano'), 'Menu::display() outputs item name');

// 2. Test Customer, Order, OrderItem, CashPayment
$customer = new Customer('CUST-1', 'Dinda', 'dinda@cafe.test', 'pass123', '081234567890');
assertTrue($customer->getRole() === 'Customer', 'Customer::getRole() should return Customer');
assertTrue($customer->login('dinda@cafe.test', 'pass123'), 'Customer::login() valid credentials');

$order1 = $customer->createOrder();
assertTrue($order1 instanceof Order, 'Customer::createOrder() returns Order');
assertTrue($order1->getStatus() === OrderStatus::PENDING, 'New order starts as PENDING');
assertTrue(count($customer->getOrderHistory()) === 1, 'Order added to customer orderHistory');

$order1->addItem($coffee, 2); // 54,000
$order1->addItem($coffee, 1); // +27,000 => qty 3 = 81,000
$order1->addItem($cake, 1);   // +35,000 => total 116,000
assertTrue(count($order1->getItems()) === 2, 'Duplicate MenuItem merges into single OrderItem');
assertTrue($order1->calculateTotal() === 116000.0, 'Order::calculateTotal() computes 116000');

assertTrue($order1->removeItem('M02'), 'Order::removeItem() removes existing item');
assertTrue(!$order1->removeItem('NONEXISTENT'), 'Order::removeItem() returns false for missing item');
assertTrue($order1->calculateTotal() === 81000.0, 'Total updated to 81000 after removal');

// Failed cash payment (insufficient cash)
$badCash = new CashPayment('PAY-1', 81000, 50000);
assertTrue(!$order1->checkout($badCash), 'CashPayment fails when cashGiven < amount');
assertTrue($badCash->getStatus() === PaymentStatus::FAILED, 'Failed payment status is FAILED');
assertTrue($order1->getStatus() === OrderStatus::PENDING, 'Order remains PENDING after failed payment');

// Successful cash payment
$goodCash = new CashPayment('PAY-2', 81000, 100000);
assertTrue($order1->checkout($goodCash), 'CashPayment succeeds when cashGiven >= amount');
assertTrue($goodCash->getStatus() === PaymentStatus::SUCCESS, 'Successful payment status is SUCCESS');
assertTrue($goodCash->getChange() === 19000.0, 'CashPayment calculates change correctly');
assertTrue($goodCash->getMethodName() === 'Cash', 'CashPayment::getMethodName() returns Cash');
assertTrue($goodCash->getPaidAt() !== null, 'Payment::paidAt is set on success');
assertTrue($order1->getStatus() === OrderStatus::PAID, 'Order status becomes PAID');

$order1->markProcessing();
assertTrue($order1->getStatus() === OrderStatus::PROCESSING, 'Order status becomes PROCESSING');

$order1->markCompleted();
assertTrue($order1->getStatus() === OrderStatus::COMPLETED, 'Order status becomes COMPLETED');

// 3. Test EWalletPayment and Order::cancel()
$order2 = $customer->createOrder();
$order2->addItem($cake, 2); // 70,000

$badWallet = new EWalletPayment('PAY-3', 70000, 'GoPay', '123');
assertTrue(!$order2->checkout($badWallet), 'EWalletPayment fails with invalid short accountNumber');

$goodWallet = new EWalletPayment('PAY-4', 70000, 'GoPay', '081234567890');
assertTrue($order2->checkout($goodWallet), 'EWalletPayment succeeds with valid accountNumber');
assertTrue($goodWallet->getMethodName() === 'E-Wallet (GoPay)', 'EWalletPayment::getMethodName() formats provider');
assertTrue($order2->getStatus() === OrderStatus::PAID, 'Order2 is PAID');

$order3 = $customer->createOrder();
$order3->addItem($coffee, 1);
$order3->cancel();
assertTrue($order3->getStatus() === OrderStatus::CANCELLED, 'Order::cancel() sets status to CANCELLED');

echo "ALL TESTS PASSED (" . count($customer->getOrderHistory()) . " orders verified).\n";

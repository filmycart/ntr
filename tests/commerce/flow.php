<?php
// Included by integration.php after creating an isolated test database.
if (!isset($db) || !($db instanceof mysqli)) throw new RuntimeException('Test database required.');
require_once __DIR__.'/../../includes/commerce/razorpay.php';
require_once __DIR__.'/../../includes/commerce/order-actions.php';
$GLOBALS['env'] = ['STOREFRONT_DEFAULT_TAX_CLASS_ID'=>'1'];
$_SESSION = [];
function flowCheck($condition, string $label): void {
    if (!$condition) throw new RuntimeException('Failed: '.$label);
}
function flowReject(callable $work, string $label): void {
    try { $work(); } catch (SfError $e) { return; }
    throw new RuntimeException('Expected rejection: '.$label);
}
sfAdd($db, '1', 2, '1');
$_SESSION['login'] = '1';
sfAdoptGuest($db);
sfSetCoupon($db, 'SAVE10');
$cart = sfCart($db);
$a = sfAddress(['name'=>'Test User','email'=>'test@example.com','phone'=>'9876543210','address1'=>'Street',
    'city'=>'Bengaluru','state'=>'Karnataka','postal_code'=>'560001','country_code'=>'IN']);
$q = sfQuote($db, $cart, $a);
flowCheck($q['subtotal'] === 18000 && $q['discount'] === 1800 && $q['tax'] === 810, 'prices, coupon and tax');
flowCheck($q['shipping'][0]['amount'] === 2000, 'delivery');
// A missing or inactive rate must never result in free or unrestricted shipping.
sfWrite($db, 'UPDATE shipping_rates SET status=2 WHERE id=?', ['1']);
flowReject(fn()=>sfQuote($db, $cart, $a), 'inactive delivery rate');
sfWrite($db, 'UPDATE shipping_rates SET status=1,max_weight=1 WHERE id=?', ['1']);
flowReject(fn()=>sfQuote($db, $cart, $a), 'cart exceeds delivery weight');
sfWrite($db, 'UPDATE shipping_rates SET max_weight=NULL WHERE id=?', ['1']);
sfWrite($db, 'UPDATE shipping_zones SET postal_pattern=? WHERE id=?', ['60*','1']);
flowReject(fn()=>sfQuote($db, $cart, $a), 'PIN outside zone');
sfWrite($db, 'UPDATE shipping_zones SET postal_pattern=NULL WHERE id=?', ['1']);

$hash = sfQuoteHash($cart, $a, $q);
sfWrite($db, 'UPDATE product_variants SET sale_price=? WHERE id=?', ['95.00','1']);
flowReject(fn()=>sfPlace($db, $a, $q['shipping'][0]['id'], '1', $hash), 'changed price');
sfWrite($db, 'UPDATE product_variants SET sale_price=? WHERE id=?', ['90.00','1']);
sfWrite($db, 'UPDATE product_variants SET stock=? WHERE id=?', ['1','1']);
flowReject(fn()=>sfPlace($db, $a, $q['shipping'][0]['id'], '1', $hash), 'insufficient stock');
sfWrite($db, 'UPDATE product_variants SET stock=? WHERE id=?', ['10','1']);
$id = sfPlace($db, $a, $q['shipping'][0]['id'], '1', $hash, true);
flowCheck((int)sfOne($db, 'SELECT COUNT(*) AS n FROM customer_addresses')['n'] === 1, 'saved address');
flowCheck((int)sfOne($db, 'SELECT stock FROM product_variants WHERE id=?', ['1'])['stock'] === 8, 'stock deduction');
$order = sfOwnedOrder($db, $id);
flowCheck($order['grand_total'] === '190.10', 'order total');
flowReject(fn()=>sfPlace($db, $a, $q['shipping'][0]['id'], '1', $hash), 'duplicate checkout');
sfTransaction($db, function () use ($db,$id) { sfCancelOrderLocked($db, sfOwnedOrder($db, $id, true)); });
flowCheck((int)sfOne($db, 'SELECT stock FROM product_variants WHERE id=?', ['1'])['stock'] === 10, 'stock restoration');
flowReject(fn()=>sfTransaction($db, fn()=>sfCancelOrderLocked($db, sfOwnedOrder($db, $id, true))), 'duplicate cancellation');
echo "Checkout flow passed.\n";

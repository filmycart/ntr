<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') sfRedirect('shoping-cart.php');
try {
    sfCheckCsrf($_POST['csrf'] ?? null);
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        sfAdd($conn, sfId($_POST['variant_id'] ?? ''), sfQuantity($_POST['quantity'] ?? ''), sfId($_POST['product_id'] ?? ''));
        sfFlash('Product added to your cart.');
    } elseif ($action === 'update' || $action === 'remove') {
        sfChange($conn, sfId($_POST['item_id'] ?? ''), $action === 'remove' ? null : sfQuantity($_POST['quantity'] ?? ''));
        sfFlash($action === 'remove' ? 'Product removed.' : 'Quantity updated.');
    } elseif ($action === 'import') {
        [$added,$skipped] = sfImportLegacy($conn);
        sfFlash($added.' old cart item(s) imported. '.$skipped.' could not be imported; add those products again.', $skipped > 0);
    } elseif ($action === 'coupon' || $action === 'remove_coupon') {
        require_once __DIR__.'/includes/commerce/razorpay.php';
        $code = $action === 'remove_coupon' ? '' : strtoupper(sfInput($_POST['code'] ?? '', 50, 'coupon code'));
        sfSetCoupon($conn, $code);
        sfFlash($code === '' ? 'Coupon removed.' : 'Coupon applied.');
    } else throw new SfError('Invalid cart action.');
} catch (Throwable $e) {
    sfFlash(sfPublicError($e), true);
}
sfRedirect('shoping-cart.php');

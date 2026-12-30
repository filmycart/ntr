<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
require_once __DIR__.'/includes/commerce/shiprocket.php';
if (!sfUserId()) sfRedirect('login_home.php');
$sfOrder = null;
$sfError = null;
$sfItems = [];
$sfPayment = null;
$sfSnapshot = [];
$sfPayConfig = null;
$sfCanCancel = false;
$sfShipment = null;
try {
    $sfOrder = sfOwnedOrder($conn, sfId($_GET['id'] ?? ''));
    $sfShipment = sfShiprocketRow($conn, (string)$sfOrder['id']);
    $sfItems = sfRows($conn, 'SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$sfOrder['id']]);
    $sfPayment = sfOne($conn, 'SELECT * FROM payment_transactions WHERE order_id=? ORDER BY id DESC LIMIT 1', [$sfOrder['id']]);
    $sfSnapshot = json_decode((string)$sfOrder['shipping_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $sfCanCancel = $sfOrder['status'] === 'pending' && (
        ($sfSnapshot['mode'] ?? '') === 'offline' ||
        (($sfSnapshot['mode'] ?? '') === 'online' && !sfOne($conn, 'SELECT order_id FROM storefront_gateway_orders WHERE order_id=?', [$sfOrder['id']]))
    );
    if ($sfShipment) $sfCanCancel = false;
    if (($sfSnapshot['mode'] ?? '') === 'online' && $sfOrder['status'] === 'pending' && ($sfPayment['status'] ?? '') === 'pending') {
        if (sfRazorConfigured()) {
            $sfPayConfig = ['csrf'=>sfCsrf(), 'local_order_id'=>(string)$sfOrder['id']];
        } else $sfError = 'Online payment is currently unavailable. Please contact the store.';
    }
} catch (Throwable $e) { $sfError = sfPublicError($e); }
$sfFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="container nt-commerce p-t-35 p-b-70">
    <nav class="bread-crumb p-b-25"><a href="index.php">Home</a> / <a href="order-list.php">Orders</a> / Order details</nav>
    <?php if ($sfFlash): ?><div class="alert <?= $sfFlash[1] ? 'alert-danger' : 'alert-success' ?>" role="status"><?= sfEscape($sfFlash[0]) ?></div><?php endif; ?>
    <?php if ($sfError): ?><div class="alert alert-warning" role="alert"><?= sfEscape($sfError) ?></div><?php endif; ?>
    <?php if ($sfOrder): ?>
        <h1 class="mtext-109">Order <?= sfEscape($sfOrder['order_number']) ?></h1>
        <p>Status: <?= sfEscape(ucfirst($sfOrder['status'])) ?> · Payment: <?= sfEscape(ucfirst($sfPayment['status'] ?? 'pending')) ?></p>
        <?php foreach ($sfItems as $sfI): ?>
            <p class="border-bottom py-2"><?= sfEscape($sfI['product_name']) ?> × <?= (int)$sfI['quantity'] ?>
                <span class="float-right"><?= sfEscape(sfMoney(sfMinor($sfI['line_total']))) ?></span></p>
        <?php endforeach; ?>
        <div class="border rounded p-3 mt-3">
            <?php foreach (['Subtotal'=>'subtotal','Discount'=>'discount_amount','Tax'=>'tax_amount','Delivery'=>'shipping_amount','Total'=>'grand_total'] as $sfLabel=>$sfField): ?>
                <p><?= sfEscape($sfLabel) ?> <strong class="float-right"><?= sfEscape(sfMoney(sfMinor($sfOrder[$sfField]))) ?></strong></p>
            <?php endforeach; ?>
        </div>
        <?php if (isset($sfSnapshot['address'])): $sfA = $sfSnapshot['address']; ?>
            <h2 class="mtext-106 mt-4">Delivery Details</h2>
            <p><?= sfEscape($sfA['name']) ?><br><?= sfEscape($sfA['address1'].' '.$sfA['address2']) ?><br>
                <?= sfEscape($sfA['city'].', '.$sfA['state'].' '.$sfA['postal_code'].' '.$sfA['country_code']) ?><br>
                <?= sfEscape($sfSnapshot['method'] ?? '') ?> · <?= sfEscape($sfSnapshot['payment_method'] ?? '') ?></p>
        <?php endif; ?>
        <?php if (!empty($sfShipment['awb'])): ?>
            <h2 class="mtext-106 mt-4">Shipment tracking</h2>
            <p>Courier: <?= sfEscape($sfShipment['courier'] ?? 'Shiprocket') ?><br>
                AWB: <?= sfEscape($sfShipment['awb']) ?><br>
                Status: <?= sfEscape($sfShipment['tracking_status'] ?: 'Awaiting tracking update') ?></p>
        <?php endif; ?>
        <?php if ($sfPayConfig): ?>
            <button type="button" class="btn btn-dark" id="sf-pay">Pay securely</button>
            <p id="sf-pay-message" class="mt-2" role="status"></p>
            <script id="sf-pay-config" type="application/json"><?= json_encode($sfPayConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
            <script defer src="js/storefront-payment.js"></script>
        <?php endif; ?>
        <?php if ($sfCanCancel): ?>
            <form method="post" action="commerce-order-cancel.php" class="mt-3">
                <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                <input type="hidden" name="order_id" value="<?= sfEscape($sfOrder['id']) ?>">
                <button class="btn btn-outline-danger" type="submit">Cancel pending order</button>
            </form>
        <?php endif; ?>
        <?php if (($sfSnapshot['mode'] ?? '') === 'offline'): ?><p class="mt-3">Payment is due on delivery.</p><?php endif; ?>
    <?php endif; ?>
    <a class="btn btn-link mt-3" href="order-list.php">View my orders</a>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

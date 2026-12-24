<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
require_once __DIR__.'/includes/commerce/order-actions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !sfUserId()) sfRedirect('login_home.php');
try {
    sfCheckCsrf($_POST['csrf'] ?? null);
    $id = sfId($_POST['order_id'] ?? '');
    sfTransaction($conn, function () use ($conn,$id) {
        $order = sfOwnedOrder($conn, $id, true);
        if ($order['status'] !== 'pending') throw new SfError('Only pending orders can be cancelled here.');
        sfCancelOrderLocked($conn, $order);
    });
    sfFlash('Order cancelled and stock restored.');
} catch (Throwable $e) {
    sfFlash(sfPublicError($e), true);
}
sfRedirect(isset($id) ? 'order.php?id='.$id : 'order-list.php');

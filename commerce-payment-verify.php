<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !sfUserId()) throw new SfError('Sign in to verify payment.');
    sfCheckCsrf($_POST['csrf'] ?? null);
    $id = sfId($_POST['order_id'] ?? '');
    sfOwnedOrder($conn, $id);
    $map = sfOne($conn, 'SELECT gateway_order_id FROM storefront_gateway_orders WHERE order_id=?', [$id]);
    $payment = $_POST['payment_id'] ?? '';
    $signature = $_POST['signature'] ?? '';
    if (!$map || !is_string($payment) || !preg_match('/^pay_[A-Za-z0-9]+$/D', $payment) ||
        !is_string($signature) || !hash_equals(hash_hmac('sha256', $map['gateway_order_id'].'|'.$payment, sfConfig('RAZORPAY_KEY_SECRET')), $signature)) {
        throw new SfError('Payment signature could not be verified.');
    }
    sfConfirmPayment($conn, $map['gateway_order_id'], $payment);
    echo json_encode(['ok'=>true,'redirect'=>'order.php?id='.$id]);
} catch (Throwable $e) {
    http_response_code($e instanceof SfError ? 422 : 500);
    echo json_encode(['ok'=>false,'message'=>sfPublicError($e)]);
}

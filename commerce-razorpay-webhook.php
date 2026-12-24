<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
    $secret = sfConfig('RAZORPAY_WEBHOOK_SECRET');
    $raw = file_get_contents('php://input', false, null, 0, 1048577);
    $signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
    if ($secret === '' || !is_string($raw) || strlen($raw) > 1048576 ||
        !hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
        http_response_code(403); exit;
    }
    $event = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (in_array($event['event'] ?? '', ['payment.captured','order.paid'], true)) {
        $p = $event['payload']['payment']['entity'] ?? [];
        if (isset($p['order_id'], $p['id']) && sfOne($conn, 'SELECT order_id FROM storefront_gateway_orders WHERE gateway_order_id=?', [$p['order_id']])) {
            sfConfirmPayment($conn, $p['order_id'], $p['id']);
        }
    }
    echo '{"ok":true}';
} catch (Throwable $e) {
    error_log('Razorpay webhook: '.get_class($e).' '.$e->getCode());
    http_response_code(500);
    echo '{"ok":false}';
}

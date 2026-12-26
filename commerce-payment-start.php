<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !sfUserId()) throw new SfError('Sign in to start payment.');
    sfCheckCsrf($_POST['csrf'] ?? null);
    $id = sfId($_POST['order_id'] ?? '');
    $config = sfGatewayOrder($conn, $id);
    $order = sfOwnedOrder($conn, $id);
    $snapshot = json_decode((string)$order['shipping_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $config['prefill'] = ['name'=>$snapshot['address']['name'],'email'=>$snapshot['address']['email'],
        'contact'=>$snapshot['address']['phone']];
    echo json_encode(['ok'=>true,'config'=>$config], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code($e instanceof SfError ? 422 : 500);
    echo json_encode(['ok'=>false,'message'=>sfPublicError($e)]);
}

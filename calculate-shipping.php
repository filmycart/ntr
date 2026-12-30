<?php
declare(strict_types=1);
// Authenticated checkout quote endpoint. Prices and addresses come from the server.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    require_once __DIR__.'/site_connection.php';
    require_once __DIR__.'/includes/commerce/shiprocket.php';
    require_once __DIR__.'/includes/commerce/checkout.php';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['success'=>false,'message'=>'POST required.']);
        exit;
    }
    if (!sfUserId()) {
        http_response_code(401);
        echo json_encode(['success'=>false,'message'=>'Sign in to review delivery.']);
        exit;
    }
    sfCheckCsrf($_POST['csrf'] ?? null);
    $address = $_SESSION['sf_checkout']['address'] ?? null;
    $cart = sfCart($conn);
    if (!is_array($address) || !$cart) throw new SfError('Review your checkout address and cart first.');
    $quote = sfQuote($conn, $cart, $address);
    echo json_encode(['success'=>true,'shipping'=>$quote['shipping']], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code($e instanceof SfError ? 422 : 500);
    echo json_encode(['success'=>false,'message'=>isset($e) && function_exists('sfPublicError') ? sfPublicError($e) : 'Delivery quote unavailable.']);
}

<?php
require_once __DIR__.'/checkout.php';

function sfRazorConfigured(): bool {
    return extension_loaded('curl') && trim(sfConfig('RAZORPAY_KEY_ID')) !== '' && trim(sfConfig('RAZORPAY_KEY_SECRET')) !== '';
}
function sfRazorRequest(string $path, ?array $body = null): array {
    if (!sfRazorConfigured()) throw new SfError('Online payment is unavailable. Contact the store.');
    $ch = curl_init('https://api.razorpay.com/v1/'.$path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>25,
        CURLOPT_USERPWD=>sfConfig('RAZORPAY_KEY_ID').':'.sfConfig('RAZORPAY_KEY_SECRET'),
        CURLOPT_HTTPAUTH=>CURLAUTH_BASIC, CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($raw) || $status < 200 || $status >= 300) {
        throw new SfError('The payment provider is unavailable. Your order remains pending.');
    }
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new SfError('Invalid payment provider response.');
    return $data;
}
function sfOwnedOrder(mysqli $db, string $id, bool $lock = false): array {
    $cid = sfCustomer($db, false);
    if (!$cid) throw new SfError('Order not found.');
    $order = sfOne($db, 'SELECT * FROM orders WHERE id=? AND customer_id=?'.($lock ? ' FOR UPDATE' : ''), [$id,$cid]);
    if (!$order) throw new SfError('Order not found.');
    return $order;
}
function sfGatewayOrder(mysqli $db, string $id): array {
    return sfTransaction($db, function () use ($db,$id) {
        $order = sfOwnedOrder($db, $id, true);
        $snapshot = json_decode((string)$order['shipping_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        if (($snapshot['mode'] ?? '') !== 'online' || strtolower($snapshot['provider'] ?? '') !== 'razorpay' ||
            $order['status'] !== 'pending') throw new SfError('This order cannot be paid online.');
        $existing = sfOne($db, 'SELECT * FROM storefront_gateway_orders WHERE order_id=?', [$id]);
        $amount = sfMinor($order['grand_total']);
        if (!$existing) {
            $remote = sfRazorRequest('orders', ['amount'=>$amount,'currency'=>'INR','receipt'=>$order['order_number'],
                'notes'=>['store_order'=>(string)$order['order_number']]]);
            $gatewayId = $remote['id'] ?? '';
            if (!is_string($gatewayId) || !preg_match('/^order_[A-Za-z0-9]+$/D', $gatewayId) ||
                (int)($remote['amount'] ?? -1) !== $amount || ($remote['currency'] ?? '') !== 'INR') {
                throw new SfError('Invalid payment provider response. Contact the store.');
            }
            sfWrite($db, 'INSERT INTO storefront_gateway_orders (order_id,gateway_order_id) VALUES (?,?)', [$id,$gatewayId]);
        } else $gatewayId = $existing['gateway_order_id'];
        return ['key'=>sfConfig('RAZORPAY_KEY_ID'),'order_id'=>$gatewayId,'amount'=>$amount,'currency'=>'INR',
            'name'=>'Nachiyaar Traders','description'=>$order['order_number']];
    });
}
// Called after a verified browser signature or a verified webhook. Fetching the
// payment also checks capture, amount, currency and its server-side order link.
function sfConfirmPayment(mysqli $db, string $gatewayId, string $paymentId): string {
    if (!preg_match('/^order_[A-Za-z0-9]+$/D', $gatewayId) || !preg_match('/^pay_[A-Za-z0-9]+$/D', $paymentId)) {
        throw new SfError('Invalid payment reference.');
    }
    $payment = sfRazorRequest('payments/'.$paymentId);
    if (($payment['id'] ?? '') !== $paymentId || ($payment['order_id'] ?? '') !== $gatewayId ||
        ($payment['status'] ?? '') !== 'captured' || ($payment['currency'] ?? '') !== 'INR' ||
        (int)($payment['amount_refunded'] ?? 0) !== 0) throw new SfError('Payment is awaiting capture or requires review.');
    return sfTransaction($db, function () use ($db,$gatewayId,$paymentId,$payment) {
        $mapping = sfOne($db, 'SELECT * FROM storefront_gateway_orders WHERE gateway_order_id=?', [$gatewayId]);
        if (!$mapping) throw new SfError('Payment order is not registered.');
        $order = sfOne($db, 'SELECT * FROM orders WHERE id=? FOR UPDATE', [$mapping['order_id']]);
        $mapping = sfOne($db, 'SELECT * FROM storefront_gateway_orders WHERE gateway_order_id=? FOR UPDATE', [$gatewayId]);
        if (!$mapping) throw new SfError('Payment order is not registered.');
        if (!$order || (int)($payment['amount'] ?? -1) !== sfMinor($order['grand_total']) || $order['currency'] !== 'INR') {
            throw new SfError('Payment amount does not match the order.');
        }
        if ($mapping['payment_id'] === $paymentId) return (string)$order['id'];
        if ($mapping['payment_id'] !== null || $order['status'] !== 'pending') throw new SfError('Payment requires store review.');
        sfWrite($db, 'UPDATE storefront_gateway_orders SET payment_id=? WHERE order_id=?', [$paymentId,$order['id']]);
        sfWrite($db, "UPDATE payment_transactions SET transaction_reference=?,status='captured',processed_at=NOW()
            WHERE order_id=? AND LOWER(provider)='razorpay' AND status='pending'", [$paymentId,$order['id']]);
        sfWrite($db, "UPDATE orders SET status='confirmed' WHERE id=?", [$order['id']]);
        sfWrite($db, "INSERT INTO order_status_history (order_id,old_status,new_status,comment)
            VALUES (?,'pending','confirmed','Razorpay capture verified')", [$order['id']]);
        return (string)$order['id'];
    });
}

<?php
require_once __DIR__.'/commerce.php';
require_once __DIR__.'/shiprocket.php';

// The caller must hold the order row lock in an open transaction.
function sfCancelOrderLocked(mysqli $db, array $order, ?string $adminId = null): void {
    if (sfShiprocketRow($db, (string)$order['id'])) {
        throw new SfError('This order has a Shiprocket shipment or pending request. Review it in Shiprocket before cancellation.');
    }
    $snapshot = json_decode((string)($order['shipping_snapshot'] ?? ''), true);
    if (!is_array($snapshot) || !in_array($snapshot['mode'] ?? '', ['offline','online'], true) ||
        !in_array($order['status'], ['pending','confirmed'], true)) {
        throw new SfError('This order cannot be cancelled automatically.');
    }
    if ($snapshot['mode'] === 'online' &&
        ($order['status'] !== 'pending' || sfOne($db, 'SELECT order_id FROM storefront_gateway_orders WHERE order_id=? FOR UPDATE', [$order['id']]))) {
        throw new SfError('Online payments require store review before cancellation.');
    }
    $paid = sfOne($db, "SELECT id FROM payment_transactions WHERE order_id=? AND status IN ('authorized','captured','refunded') LIMIT 1", [$order['id']]);
    if ($paid) throw new SfError('This order requires payment review before cancellation.');
    $items = sfRows($db, 'SELECT variant_id,quantity FROM order_items WHERE order_id=? ORDER BY variant_id', [$order['id']]);
    if (!$items) throw new SfError('Order items are missing. Contact the store.');
    foreach ($items as $item) {
        if (!$item['variant_id']) throw new SfError('An order variant is missing. Contact the store.');
        $v = sfOne($db, 'SELECT id,stock FROM product_variants WHERE id=? FOR UPDATE', [$item['variant_id']]);
        if (!$v) throw new SfError('An order variant is missing. Contact the store.');
        $before = (int)$v['stock'];
        $after = $before + (int)$item['quantity'];
        if ($after > 4294967295) throw new SfError('Stock adjustment exceeds the supported limit.');
        sfWrite($db, 'UPDATE product_variants SET stock=? WHERE id=?', [$after,$v['id']]);
        sfWrite($db, "INSERT INTO inventory_transactions (variant_id,movement,delta,stock_before,stock_after,reference_type,reference_id,reason,admin_id)
            VALUES (?,'return',?,?,?,'orders',?,'Cancelled storefront order',?)",
            [$v['id'],$item['quantity'],$before,$after,$order['id'],$adminId]);
    }
    sfWrite($db, "UPDATE orders SET status='cancelled' WHERE id=?", [$order['id']]);
    sfWrite($db, "UPDATE payment_transactions SET status='cancelled',processed_at=NOW() WHERE order_id=? AND status='pending'", [$order['id']]);
    sfWrite($db, 'INSERT INTO order_status_history (order_id,old_status,new_status,comment,admin_id) VALUES (?,?,\'cancelled\',?,?)',
        [$order['id'],$order['status'],'Storefront order cancelled',$adminId]);
}

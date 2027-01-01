<?php
declare(strict_types=1);
require_once __DIR__.'/shiprocket.php';

function sfSrDimensions(array $input): array {
    $out = [];
    foreach (['length','breadth','height'] as $key) {
        $v = $input[$key] ?? '';
        if (!is_numeric($v) || !is_finite((float)$v) || (float)$v < 0.5 || (float)$v > 1000) {
            throw new SfError('Enter valid packed dimensions in centimetres.');
        }
        $out[$key] = (float)$v;
    }
    $w = $input['weight'] ?? '';
    if (!is_numeric($w) || !is_finite((float)$w) || (float)$w <= 0 || (float)$w > 1000) throw new SfError('Enter a valid packed weight in kg.');
    $out['weight'] = (float)$w;
    return $out;
}
function sfSrOrderData(mysqli $db, string $id): array {
    $o = sfOne($db, 'SELECT * FROM orders WHERE id=? FOR UPDATE', [$id]);
    if (!$o || !in_array($o['status'], ['confirmed','processing'], true)) throw new SfError('Only confirmed or processing orders can be shipped.');
    $s = json_decode((string)$o['shipping_snapshot'], true);
    $a = $s['address'] ?? [];
    if (($a['country_code'] ?? '') !== 'IN' || !preg_match('/^[1-9][0-9]{5}$/D', (string)($a['postal_code'] ?? ''))) {
        throw new SfError('This integration supports domestic Indian addresses only.');
    }
    $phone = preg_replace('/\D/', '', (string)($a['phone'] ?? ''));
    if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
    if (!preg_match('/^[6-9][0-9]{9}$/D', $phone)) throw new SfError('A valid 10-digit Indian phone number is required.');
    $a['phone'] = $phone;
    $mode = $s['mode'] ?? '';
    $provider = strtolower(str_replace([' ','-'], '_', (string)($s['provider'] ?? '')));
    $cod = $mode === 'offline' && in_array($provider, ['cod','cash_on_delivery'], true);
    if (!$cod && ($mode !== 'online' || !sfOne($db, "SELECT id FROM payment_transactions WHERE order_id=? AND status='captured' LIMIT 1", [$id]))) {
        throw new SfError('The order must be COD or have a captured online payment.');
    }
    return [$o,$a,$cod];
}
function sfSrPayload(mysqli $db, array $o, array $a, bool $cod, array $dims, string $ref): array {
    $items = sfRows($db, 'SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$o['id']]);
    if (!$items) throw new SfError('Order items are missing.');
    $lines = [];
    foreach ($items as $i) {
        if ((int)$i['quantity'] < 1) throw new SfError('Invalid order quantity.');
        // line_total includes the allocated discount and tax. Use a unique reference per order line.
        $lines[] = ['name'=>mb_substr(strip_tags((string)$i['product_name']), 0, 200),
            'sku'=>'LINE-'.$i['id'], 'units'=>(int)$i['quantity'],
            'selling_price'=>round(sfMinor($i['line_total']) / 100 / (int)$i['quantity'], 4)];
    }
    $names = preg_split('/\s+/u', trim((string)$a['name']), 2) ?: [];
    return [
        'order_id'=>$ref, 'order_date'=>(new DateTimeImmutable((string)$o['created_at']))->format('Y-m-d'),
        'pickup_location'=>sfConfig('SHIPROCKET_PICKUP_LOCATION'),
        'billing_customer_name'=>$names[0] ?? $a['name'], 'billing_last_name'=>$names[1] ?? '',
        'billing_address'=>$a['address1'], 'billing_address_2'=>$a['address2'] ?? '',
        'billing_city'=>$a['city'], 'billing_state'=>$a['state'], 'billing_country'=>'India',
        'billing_pincode'=>$a['postal_code'], 'billing_phone'=>$a['phone'], 'billing_email'=>$a['email'],
        'shipping_is_billing'=>true, 'order_items'=>$lines, 'payment_method'=>$cod ? 'COD' : 'Prepaid',
        'sub_total'=>(float)(sfMinor($o['grand_total']) - sfMinor($o['shipping_amount'])) / 100,
        'shipping_charges'=>(float)sfMinor($o['shipping_amount']) / 100
    ] + $dims;
}
function sfSrSaveRemote(mysqli $db, string $id, array $remote): void {
    $ship = $remote['shipments'][0] ?? [];
    if (!empty($remote['id']) && !empty($ship['id'])) {
        $awb = (string)($ship['awb'] ?? '');
        $courier = (string)($ship['courier'] ?? '');
        $state = $awb !== '' ? 'awb_assigned' : 'created';
        $previous = sfShiprocketRow($db, $id);
        if (!empty($ship['pickup_scheduled_date']) || !empty($ship['pickup_token_number']) ||
            ($awb !== '' && ($previous['awb'] ?? '') === $awb && ($previous['state'] ?? '') === 'pickup_requested')) {
            $state = 'pickup_requested';
        }
        sfWrite($db, 'UPDATE shiprocket_shipments SET remote_order_id=?,remote_shipment_id=?,awb=?,courier=?,state=? WHERE order_id=?',
            [$remote['id'],$ship['id'],$awb ?: null,$courier ?: null,$state,$id]);
        return;
    }
    throw new SfError('Shiprocket has no shipment ID yet. Review the remote order.');
}
function sfSrReconcile(mysqli $db, SfShiprocket $sr, array $row): void {
    $remote = $sr->findOrder($row['channel_reference']);
    if (!$remote) throw new SfError('Remote order not found. Review the Shiprocket panel before continuing.');
    if (in_array(strtoupper((string)($remote['status'] ?? '')), ['CANCELED','CANCELLED'], true)) {
        throw new SfError('The remote order is cancelled. Review it in Shiprocket.');
    }
    sfSrSaveRemote($db, (string)$row['order_id'], $remote);
}
/** Serialize admin actions per order, without holding database row locks across HTTP. */
function sfSrAction(mysqli $db, string $id, string $action, array $input): string {
    if (!SfShiprocket::configured()) throw new SfError('Enable and configure Shiprocket first.');
    $lock = 'sr:'.substr(hash('sha256', (string)$db->server_info.':'.$id), 0, 48);
    $got = sfOne($db, 'SELECT GET_LOCK(?, 0) AS acquired', [$lock]);
    if ((int)($got['acquired'] ?? 0) !== 1) throw new SfError('Another shipment action is running. Try again shortly.');
    try {
        $sr = new SfShiprocket();
        $existing = sfShiprocketRow($db, $id);
        if ($existing && in_array($existing['state'], ['cancel_pending', 'remote_cancelled'], true)) {
            throw new SfError('Remote cancellation needs review. Do not ship or recreate this order.');
        }
        if ($action === 'create') {
            $dims = sfSrDimensions($input);
            // Reserve the local order before contacting Shiprocket. Cancellation checks this row.
            [$o,$a,$cod,$row] = sfTransaction($db, function () use ($db,$id) {
                [$o,$a,$cod] = sfSrOrderData($db, $id);
                $row = sfShiprocketRow($db, $id);
                if (!$row) {
                    $ref = 'NT-'.substr(hash('sha256', (string)$o['order_number']), 0, 32);
                    sfWrite($db, 'INSERT INTO shiprocket_shipments (order_id,channel_reference,state) VALUES (?,?,?)', [$id,$ref,'create_pending']);
                    $row = sfShiprocketRow($db, $id);
                }
                return [$o,$a,$cod,$row];
            });
            $payload = sfSrPayload($db, $o, $a, $cod, $dims, $row['channel_reference']);
            // Reconcile first after any interrupted creation. Reusing the same channel reference is idempotent.
            $remote = $sr->findOrder($row['channel_reference']);
            if ($remote) {
                sfSrReconcile($db, $sr, $row);
                return 'Existing Shiprocket order synchronized.';
            }
            if ($row['remote_order_id']) throw new SfError('Stored remote order was not found. Review the Shiprocket panel.');
            $result = $sr->post('/orders/create/adhoc', $payload);
            if ((int)($result['status_code'] ?? 0) !== 1 || empty($result['order_id']) || empty($result['shipment_id'])) throw new SfError('Creation was not confirmed. Refresh or review the Shiprocket panel.');
            sfWrite($db, "UPDATE shiprocket_shipments SET remote_order_id=?,remote_shipment_id=?,state='created' WHERE order_id=?",
                [$result['order_id'],$result['shipment_id'],$id]);
            return 'Shiprocket order created.';
        }
        $row = sfShiprocketRow($db, $id);
        if (!$row) throw new SfError('Create a Shiprocket order first.');
        if ($action === 'refresh') {
            // A reserved row may have no remote order yet.
            sfSrReconcile($db, $sr, $row);
            $row = sfShiprocketRow($db, $id);
            if (!$row['awb']) return 'Shiprocket order synchronized.';
            $tracking = $sr->get('/courier/track/awb/'.rawurlencode((string)$row['awb']));
            $status = $tracking['tracking_data']['shipment_track'][0]['current_status'] ?? null;
            if (!is_string($status) || $status === '') throw new SfError('Tracking status is unavailable. Check the Shiprocket panel.');
            sfWrite($db, 'UPDATE shiprocket_shipments SET tracking_status=?,tracking_checked_at=NOW() WHERE order_id=?',
                [mb_substr($status, 0, 150),$id]);
            return 'Tracking refreshed.';
        }
        if (!in_array($action, ['assign','pickup','couriers'], true)) throw new SfError('Invalid shipment action.');
        // Synchronize before any chargeable operation and recover an earlier timed-out response.
        sfSrReconcile($db, $sr, $row);
        $row = sfShiprocketRow($db, $id);
        [$o,$a,$cod] = sfTransaction($db, fn() => sfSrOrderData($db, $id));
        if ($action === 'couriers') return 'Order synchronized.';
        if ($action === 'assign') {
            if ($row['awb']) return 'An AWB is already assigned.';
            $courier = sfId($input['courier_id'] ?? '');
            // Ask Shiprocket using the created shipment's order details.
            $available = $sr->get('/courier/serviceability/', ['order_id'=>$row['remote_order_id']]);
            $list = $available['data']['available_courier_companies'] ?? [];
            if (!is_array($list) || !array_filter($list, fn($c) => (string)($c['courier_company_id'] ?? '') === $courier && empty($c['blocked']))) {
                throw new SfError('The selected courier is not currently available.');
            }
            sfWrite($db, "UPDATE shiprocket_shipments SET state='assign_pending' WHERE order_id=?", [$id]);
            $res = $sr->post('/courier/assign/awb', ['shipment_id'=>(int)$row['remote_shipment_id'],
                'courier_id'=>(int)$courier,'is_return'=>0]);
            if ((int)($res['awb_assign_status'] ?? 0) !== 1) throw new SfError('AWB assignment was not confirmed. Check the Shiprocket panel and refresh.');
            sfSrReconcile($db, $sr, $row);
            return 'Courier assignment confirmed.';
        }
        if (!$row['awb']) throw new SfError('Assign a courier first.');
        if ($row['state'] === 'pickup_requested') return 'Pickup is already requested.';
        // A previous pickup request may have succeeded even if the response was lost.
        if (($input['confirm_no_pickup'] ?? '') !== '1') throw new SfError('Confirm that no pickup is queued in Shiprocket before requesting pickup.');
        $body = ['shipment_id'=>[(int)$row['remote_shipment_id']]];
        $eway = trim((string)($input['eway_bill_number'] ?? ''));
        if ($eway !== '') {
            if (!preg_match('/^(?:[0-9]{12}|[0-9]{14})$/D', $eway)) throw new SfError('Invalid e-way bill number.');
            $body['eway_bill_number'] = $eway;
        }
        sfWrite($db, "UPDATE shiprocket_shipments SET state='pickup_pending' WHERE order_id=?", [$id]);
        $res = $sr->post('/courier/generate/pickup', $body);
        if ((int)($res['pickup_status'] ?? 0) !== 1) throw new SfError('Pickup was not confirmed. Review the Shiprocket panel before retrying.');
        sfWrite($db, "UPDATE shiprocket_shipments SET state='pickup_requested' WHERE order_id=?", [$id]);
        return 'Pickup requested.';
    } finally {
        try { sfOne($db, 'SELECT RELEASE_LOCK(?) AS released', [$lock]); } catch (Throwable $ignored) {}
    }
}

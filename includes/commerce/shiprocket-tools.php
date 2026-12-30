<?php
declare(strict_types=1);
require_once __DIR__.'/shiprocket-fulfillment.php';

/** Admin-only collection operations. Call only after permission and CSRF checks. */
function sfSrTool(mysqli $db, string $action, ?string $localId, array $input): array {
    if (!SfShiprocket::configured()) throw new SfError('Enable and configure Shiprocket first.');
    $sr = new SfShiprocket();
    if ($action === 'pickup_locations') return ['data'=>$sr->get('/settings/company/pickup')];
    if ($action === 'wallet') return ['data'=>$sr->get('/account/details/wallet-balance')];
    if ($action === 'orders') {
        $page = $input['page'] ?? '1';
        if (!is_string($page) || !preg_match('/^[1-9][0-9]?$/D', $page)) throw new SfError('Enter a page from 1 to 99.');
        $res = $sr->get('/orders', ['page'=>$page]);
        $orders = [];
        foreach (($res['data'] ?? []) as $o) {
            if (!is_array($o)) continue;
            $orders[] = array_intersect_key($o, array_flip(['id','channel_order_id','channel_name','status','created_at']));
        }
        return ['orders'=>$orders, 'pagination'=>$res['meta']['pagination'] ?? []];
    }
    if ($localId === null) throw new SfError('Select a local order.');
    $row = sfShiprocketRow($db, $localId);
    if (!$row || empty($row['remote_order_id']) || empty($row['remote_shipment_id'])) {
        throw new SfError('Create and synchronize the Shiprocket order first.');
    }
    $orderId = sfId($row['remote_order_id']);
    $shipmentId = sfId($row['remote_shipment_id']);
    if ($action === 'order') return ['data'=>$sr->get('/orders/show/'.$orderId)];
    if ($action === 'shipment') return ['data'=>$sr->get('/shipments/'.$shipmentId)];
    if ($action === 'track_shipment') return ['data'=>$sr->get('/courier/track/shipment/'.$shipmentId)];
    if ($action === 'track_awb') {
        if (empty($row['awb'])) throw new SfError('Assign an AWB first.');
        return ['data'=>$sr->get('/courier/track/awb/'.rawurlencode((string)$row['awb']))];
    }
    if (in_array($row['state'], ['cancel_pending','remote_cancelled'], true)) {
        throw new SfError('Remote cancellation needs review.');
    }
    if ($action === 'cancel') {
        if (($input['confirm_cancel'] ?? '') !== '1') throw new SfError('Confirm remote cancellation.');
        // Serialize against create, assignment and pickup actions.
        $lock = 'sr:'.substr(hash('sha256', (string)$db->server_info.':'.$localId), 0, 48);
        $got = sfOne($db, 'SELECT GET_LOCK(?, 0) AS acquired', [$lock]);
        if ((int)($got['acquired'] ?? 0) !== 1) throw new SfError('Another shipment action is running.');
        try {
            $fresh = sfShiprocketRow($db, $localId);
            $order = $sr->findOrder($row['channel_reference']);
            if (!$fresh || in_array($fresh['state'], ['cancel_pending','remote_cancelled'], true) ||
                !$order || (string)$order['id'] !== $orderId || !empty($fresh['awb']) ||
                !in_array(strtoupper((string)($order['status'] ?? '')), ['NEW','UNASSIGNED'], true)) {
                throw new SfError('Only an unassigned new remote order can be cancelled here. Review Shiprocket.');
            }
            $ship = $order['shipments'][0] ?? [];
            if (!empty($ship['awb']) || !empty($ship['pickup_scheduled_date']) || !empty($ship['pickup_token_number'])) {
                throw new SfError('A shipment is already assigned or scheduled. Review Shiprocket.');
            }
            sfWrite($db, "UPDATE shiprocket_shipments SET state='cancel_pending' WHERE order_id=?", [$localId]);
            $result = $sr->post('/orders/cancel', ['ids'=>[(int)$orderId]]);
            // A successful HTTP response can mean queued. Keep the local order blocked for review.
            $check = $sr->findOrder($row['channel_reference']);
            if ($check && in_array(strtoupper((string)($check['status'] ?? '')), ['CANCELED','CANCELLED'], true)) {
                sfWrite($db, "UPDATE shiprocket_shipments SET state='remote_cancelled' WHERE order_id=?", [$localId]);
            }
            return ['message'=>'Cancellation submitted. Review remote and local order status before any refund or stock adjustment.'];
        } finally {
            try { sfOne($db, 'SELECT RELEASE_LOCK(?) AS released', [$lock]); } catch (Throwable $ignored) {}
        }
    }
    $shipBody = ['shipment_id'=>[(int)$shipmentId]];
    $orderBody = ['ids'=>[(int)$orderId]];
    switch ($action) {
        case 'label':
            $res = $sr->post('/courier/generate/label', $shipBody);
            if ((int)($res['label_created'] ?? 0) !== 1) throw new SfError('Label was not created. Review Shiprocket.');
            $url = $res['label_url'] ?? ''; break;
        case 'invoice':
            $res = $sr->post('/orders/print/invoice', $orderBody);
            if (empty($res['is_invoice_created'])) throw new SfError('Invoice was not created. Review Shiprocket.');
            $url = $res['invoice_url'] ?? ''; break;
        case 'manifest':
            $res = $sr->post('/manifests/generate', $shipBody);
            if ((int)($res['status'] ?? 0) !== 1) throw new SfError('Manifest was not generated. Check AWB and pickup status.');
            $url = $res['manifest_url'] ?? ''; break;
        case 'print_manifest':
            $res = $sr->post('/manifests/print', ['order_ids'=>[$orderId]]);
            $url = $res['manifest_url'] ?? ''; break;
        default: throw new SfError('Unknown Shiprocket operation.');
    }
    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) ||
        strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
        throw new SfError('No HTTPS document URL returned. Check the Shiprocket panel for queued documents.');
    }
    return ['document_url'=>$url];
}

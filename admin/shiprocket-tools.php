<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/admin-common/core.php';
require_once __DIR__.'/../includes/commerce/shiprocket-tools.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    require __DIR__.'/connection.php';
    $conn->set_charset('utf8mb4');
    $identity = amIdentity($conn);
    if (!amCan($identity, 'orders', 'manage')) throw new RuntimeException('Permission denied', 403);
    $_SESSION['sr_csrf'] ??= bin2hex(random_bytes(32));
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [401,403], true) ? $e->getCode() : 500);
    exit('Admin access or database unavailable.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['sr_csrf'], $_POST['csrf'])) {
            throw new SfError('Session expired. Reload the page.');
        }
        $id = ($_POST['order_id'] ?? '') !== '' ? sfId($_POST['order_id']) : null;
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $result = sfSrTool($conn, $action, $id, $_POST);
        $_SESSION['sr_tool_result'] = ['result'=>$result, 'error'=>false];
        try { amAudit($conn, $identity, 'shiprocket', 'tool_'.$action, $id ?? ''); }
        catch (Throwable $ignored) { error_log('Shiprocket tool audit failed.'); }
    } catch (Throwable $e) {
        $_SESSION['sr_tool_result'] = ['result'=>['message'=>$e instanceof SfError ? $e->getMessage() : 'Request failed. Review Shiprocket and the server log.'], 'error'=>true];
        if (!$e instanceof SfError) error_log('Shiprocket tool failed: '.get_class($e).' '.$e->getCode());
    }
    header('Location: shiprocket-tools.php', true, 303);
    exit;
}
$result = $_SESSION['sr_tool_result'] ?? null;
unset($_SESSION['sr_tool_result']);
$rows = [];
$error = '';
try {
    $rows = sfRows($conn, 'SELECT o.id,o.order_number,s.remote_order_id FROM shiprocket_shipments s JOIN orders o ON o.id=s.order_id ORDER BY o.id DESC LIMIT 200');
} catch (Throwable $e) { $error = 'Import database/shiprocket.sql first.'; }
function srtH($v): string { return sfEscape($v); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Shiprocket API tools</title>
<style>
body{font:16px system-ui,sans-serif;background:#f5f7fa;color:#182230;margin:0}
main{max-width:850px;margin:auto;padding:24px}
section{background:white;border:1px solid #d5dce5;border-radius:10px;padding:18px;margin:16px 0}
form{display:grid;gap:12px} input,select,button{font:inherit;padding:9px;border:1px solid #a6b2c1;border-radius:5px}
button{background:#175cd3;color:white;cursor:pointer} pre{white-space:pre-wrap;overflow-wrap:anywhere}
.error{color:#a11919} a{color:#175cd3}
</style>
</head>
<body><main>
<a href="shiprocket.php">Back to Shiprocket fulfilment</a>
<h1>Shiprocket API tools</h1>
<?php if (!SfShiprocket::configured()): ?><p>Enable and configure Shiprocket in .env first.</p><?php endif; ?>
<?php if ($error): ?><p class="error"><?= srtH($error) ?></p><?php endif; ?>
<?php if ($result): ?>
<section class="<?= $result['error'] ? 'error' : '' ?>" role="status">
<h2>Result</h2>
<?php if (!empty($result['result']['document_url'])): ?>
<a href="<?= srtH($result['result']['document_url']) ?>" target="_blank" rel="noopener noreferrer">Open document PDF</a>
<?php else: ?>
<pre><?= srtH(json_encode($result['result'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre>
<?php endif; ?>
</section>
<?php endif; ?>
<?php if (SfShiprocket::configured()): ?>
<section>
<h2>Account</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= srtH($_SESSION['sr_csrf']) ?>">
<label>Operation
<select name="action">
<option value="pickup_locations">List pickup locations</option>
<option value="wallet">Wallet balance</option>
<option value="orders">List remote orders</option>
</select></label>
<label>Order list page <input type="number" name="page" min="1" max="99" value="1"></label>
<button type="submit">Run account operation</button>
</form>
</section>
<section>
<h2>Order and documents</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= srtH($_SESSION['sr_csrf']) ?>">
<label>Local order
<select name="order_id" required>
<option value="">Select order</option>
<?php foreach ($rows as $row): ?>
<?php if ($row['remote_order_id']): ?>
<option value="<?= srtH($row['id']) ?>"><?= srtH($row['order_number']) ?></option>
<?php endif; endforeach; ?>
</select></label>
<label>Operation
<select name="action">
<option value="order">Get remote order</option>
<option value="shipment">Get shipment</option>
<option value="track_awb">Track by AWB</option>
<option value="track_shipment">Track by shipment ID</option>
<option value="label">Generate label</option>
<option value="invoice">Generate invoice</option>
<option value="manifest">Generate manifest</option>
<option value="print_manifest">Print existing manifest</option>
<option value="cancel">Cancel unassigned remote order</option>
</select></label>
<label><input type="checkbox" name="confirm_cancel" value="1"> I confirm cancellation if selected. Local stock and payments require separate review.</label>
<button type="submit">Run order operation</button>
</form>
</section>
<?php endif; ?>
</main></body></html>

<?php
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) session_start();
function paymentResponse($status, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function paymentInput($key) {
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) throw new InvalidArgumentException('Invalid input');
    return trim($value);
}
function paymentQuery($conn, $sql, $types, ...$args) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$args);
    $stmt->execute();
    return $stmt;
}
try {
    if (empty($_SESSION['login_id'])) paymentResponse('error', 'Login required', null, 401);
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $method === 'POST' ? paymentInput('paymentAction') : ($_GET['action'] ?? '');
    if ($method === 'GET') {
        if (!in_array($action, ['view','edit'], true)) paymentResponse('error','Invalid action',null,400);
        $id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) throw new InvalidArgumentException('Invalid ID');
        $row = paymentQuery($conn, 'SELECT * FROM payment_methods WHERE id=? AND deleted_at IS NULL', 'i', $id)->get_result()->fetch_assoc();
        if (!$row) paymentResponse('error','Payment method not found',null,404);
        paymentResponse('success','Payment method loaded',$row);
    }
    if ($method !== 'POST') paymentResponse('error','Method not allowed',null,405);
    if (empty($_SESSION['payment_csrf']) || !hash_equals($_SESSION['payment_csrf'], paymentInput('csrf_token'))) paymentResponse('error','Invalid CSRF token',null,403);
    if (!in_array($action,['create','update','delete'],true)) throw new InvalidArgumentException('Invalid action');
    $id = $action === 'create' ? 0 : filter_var(paymentInput('paymentId'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($action !== 'create' && !$id) throw new InvalidArgumentException('Invalid ID');
    if ($action === 'delete') {
        $stmt = paymentQuery($conn,'UPDATE payment_methods SET status=2, deleted_at=NOW() WHERE id=? AND deleted_at IS NULL','i',$id);
        if (!$stmt->affected_rows) paymentResponse('error','Payment method not found',null,404);
        paymentResponse('success','Payment method archived');
    }
    $name = paymentInput('paymentName');
    $code = paymentInput('paymentCode');
    $provider = paymentInput('paymentProvider');
    $mode = paymentInput('paymentMode');
    $min = paymentInput('paymentMin');
    $max = paymentInput('paymentMax');
    $sort = paymentInput('paymentSort');
    $desc = paymentInput('paymentDesc');
    $status = paymentInput('paymentStatus');
    if (mb_strlen($name)<3 || mb_strlen($name)>100 || !preg_match('/^[a-z0-9_]{3,50}$/D',$code)) throw new InvalidArgumentException('Invalid name or code');
    if (!in_array($provider,['razorpay','stripe','paypal','cod','bank_transfer'],true) || !in_array($mode,['test','live'],true) || !in_array($status,['1','2'],true)) throw new InvalidArgumentException('Invalid provider, mode or status');
    $money = '/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D';
    if (!preg_match($money,$min) || ($max!=='' && (!preg_match($money,$max) || (float)$max<(float)$min))) throw new InvalidArgumentException('Invalid amount range');
    if (!ctype_digit($sort) || (float)$sort>2147483647 || mb_strlen($desc)>500) throw new InvalidArgumentException('Invalid sort order or description');
    $max = $max === '' ? null : $max;
    if ($action === 'create') {
        paymentQuery($conn,'INSERT INTO payment_methods (name,code,provider,mode,min_amount,max_amount,sort_order,description,status) VALUES (?,?,?,?,?,?,?,?,?)','ssssssisi',$name,$code,$provider,$mode,$min,$max,$sort,$desc,$status);
    } else {
        $stmt = paymentQuery($conn,'UPDATE payment_methods SET name=?,code=?,provider=?,mode=?,min_amount=?,max_amount=?,sort_order=?,description=?,status=? WHERE id=? AND deleted_at IS NULL','ssssssisii',$name,$code,$provider,$mode,$min,$max,$sort,$desc,$status,$id);
        if (!$stmt->affected_rows && !paymentQuery($conn,'SELECT id FROM payment_methods WHERE id=? AND deleted_at IS NULL','i',$id)->get_result()->fetch_assoc()) paymentResponse('error','Payment method not found',null,404);
    }
    paymentResponse('success','Payment method saved');
} catch (InvalidArgumentException $e) {
    paymentResponse('error',$e->getMessage(),null,422);
} catch (Throwable $e) {
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) paymentResponse('error','Payment code already exists (including archived methods)',null,409);
    error_log($e->getMessage());
    paymentResponse('error','Unable to process request',null,500);
}

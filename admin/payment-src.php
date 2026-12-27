<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function paymentResponse($status, $message, $data = null, $code = 200)
{
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function paymentQuery($conn, $sql, $types = '', ...$params)
{
    $stmt = $conn->prepare($sql);
    try {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt->get_result();
    } finally {
        $stmt->close();
    }
}

function paymentId($value)
{
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
        || (float) $value > 4294967295) {
        throw new InvalidArgumentException('Invalid payment method ID');
    }
    return (string) $value;
}

function paymentInput($key)
{
    $value = $_POST['payment' . $key] ?? '';
    if (!is_string($value)) {
        throw new InvalidArgumentException('Invalid ' . $key);
    }
    return trim($value);
}

/** Return a fixed-precision decimal string, without float conversion. */
function paymentMoney($value, $label, $optional = false)
{
    if ($value === '' && $optional) {
        return null;
    }
    if (!preg_match('/^[0-9]{1,10}(\.[0-9]{1,2})?$/D', $value)) {
        throw new InvalidArgumentException($label . ' must be a valid amount with up to two decimal places');
    }
    $parts = explode('.', $value, 2);
    $whole = ltrim($parts[0], '0');
    return ($whole === '' ? '0' : $whole) . '.' . str_pad($parts[1] ?? '', 2, '0');
}

/** Compare decimal amounts exactly by comparing zero-padded digit strings. */
function paymentCompareMoney($left, $right)
{
    return strcmp(
        str_pad(str_replace('.', '', $left), 12, '0', STR_PAD_LEFT),
        str_pad(str_replace('.', '', $right), 12, '0', STR_PAD_LEFT)
    );
}

function paymentValues()
{
    $v = [];
    foreach (['Name','Code','Provider','Mode','Min','Max','Sort','Desc','Status'] as $field) {
        $v[$field] = paymentInput($field);
    }
    if (mb_strlen($v['Name']) < 3 || mb_strlen($v['Name']) > 100) {
        throw new InvalidArgumentException('Payment name must contain 3–100 characters');
    }
    if (!preg_match('/^[a-z0-9_]{3,50}$/D', $v['Code'])) {
        throw new InvalidArgumentException('Payment code must contain 3–50 lowercase letters, numbers or underscores');
    }
    if (!in_array($v['Provider'], ['cod','manual','razorpay','cashfree','payu','phonepe','stripe','paypal','other'], true)) {
        throw new InvalidArgumentException('Select a valid payment provider');
    }
    if (!in_array($v['Mode'], ['online','offline'], true)) {
        throw new InvalidArgumentException('Select a valid payment mode');
    }
    if ($v['Provider'] === 'cod' && $v['Mode'] !== 'offline') {
        throw new InvalidArgumentException('Cash on delivery must use offline mode');
    }
    if ($v['Provider'] === 'razorpay' && $v['Mode'] !== 'online') {
        throw new InvalidArgumentException('Razorpay must use online mode');
    }
    $v['Min'] = paymentMoney($v['Min'], 'Minimum amount');
    $v['Max'] = paymentMoney($v['Max'], 'Maximum amount', true);
    if (paymentCompareMoney($v['Min'], '1.00') < 0) {
        throw new InvalidArgumentException('Minimum amount must be at least ₹1.00');
    }
    if ($v['Max'] !== null && paymentCompareMoney($v['Max'], $v['Min']) < 0) {
        throw new InvalidArgumentException('Maximum amount must be greater than or equal to minimum amount');
    }
    if (!preg_match('/^[0-9]{1,10}$/D', $v['Sort']) || (float) $v['Sort'] > 2147483647) {
        throw new InvalidArgumentException('Display order must be between 0 and 2147483647');
    }
    if (mb_strlen($v['Desc']) > 500) {
        throw new InvalidArgumentException('Description must not exceed 500 characters');
    }
    if (!in_array($v['Status'], ['1','2'], true)) {
        throw new InvalidArgumentException('Select a valid payment status');
    }
    $v['Sort'] = (int) $v['Sort'];
    $v['Status'] = (int) $v['Status'];
    $v['Desc'] = $v['Desc'] === '' ? null : $v['Desc'];
    return $v;
}

$transaction = false;
try {
    if (empty($_SESSION['login_id'])) {
        paymentResponse('error', 'Login required', null, 401);
    }
    // If your application has role/permission checks, enforce payment-management permission here.
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $action = $_GET['action'] ?? '';
        if ($action === 'add') {
            paymentResponse('success', 'Payment form loaded', [
                'name'=>'', 'code'=>'', 'provider'=>'', 'mode'=>'',
                'min_amount'=>'1.00', 'max_amount'=>null, 'sort_order'=>0,
                'description'=>'', 'status'=>2
            ]);
        }
        if (!in_array($action, ['view','edit'], true)) {
            paymentResponse('error', 'Invalid action', null, 400);
        }
        $id = paymentId($_GET['id'] ?? '');
        $payment = paymentQuery($conn, 'SELECT * FROM payment_methods WHERE id = ?', 's', $id)->fetch_assoc();
        if (!$payment) {
            paymentResponse('error', 'Payment method not found', null, 404);
        }
        // Flat data object: JS reads response.data[fields[key]].
        paymentResponse('success', 'Payment method loaded', $payment);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        paymentResponse('error', 'Method not allowed', null, 405);
    }
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['payment_csrf'])
        || !hash_equals($_SESSION['payment_csrf'], $_POST['csrf_token'])) {
        paymentResponse('error', 'Invalid security token. Reload the page.', null, 403);
    }
    $action = $_POST['paymentAction'] ?? '';
    if (!in_array($action, ['create','update','delete'], true)) {
        throw new InvalidArgumentException('Invalid action');
    }
    $id = $action === 'create' ? '0' : paymentId($_POST['paymentId'] ?? '');
    $user = (string) $_SESSION['login_id'];
    if (!preg_match('/^[1-9][0-9]{0,19}$/D', $user)
        || (strlen($user) === 20 && strcmp($user, '18446744073709551615') > 0)) {
        paymentResponse('error', 'Invalid login session', null, 401);
    }
    $v = $action === 'delete' ? null : paymentValues();
    $conn->begin_transaction();
    $transaction = true;

    if ($action !== 'create') {
        $existing = paymentQuery($conn, 'SELECT id FROM payment_methods WHERE id = ? FOR UPDATE', 's', $id)->fetch_assoc();
        if (!$existing) {
            $conn->rollback();
            $transaction = false;
            paymentResponse('error', 'Payment method not found', null, 404);
        }
    }

    if ($action === 'delete') {
        paymentQuery($conn, 'DELETE FROM payment_methods WHERE id = ?', 's', $id);
    } else {
        if (paymentQuery($conn, 'SELECT id FROM payment_methods WHERE code = ? AND id <> ?', 'ss', $v['Code'], $id)->fetch_assoc()) {
            throw new DomainException('Payment method code already exists');
        }
        $args = [
            $v['Name'], $v['Code'], $v['Provider'], $v['Mode'],
            $v['Min'], $v['Max'], $v['Sort'], $v['Desc'], $v['Status']
        ];
        // Older installations include audit columns that newer schemas may omit.
        $columns = array_column($conn->query('SHOW COLUMNS FROM payment_methods')->fetch_all(MYSQLI_ASSOC), 'Field');
        $types = 'ssssssisi';
        if ($action === 'create') {
            $names = ['name','code','provider','mode','min_amount','max_amount','sort_order','description','status'];
            if (in_array('created_by', $columns, true)) {
                $names[] = 'created_by';
                $args[] = $user;
                $types .= 's';
            }
            $names[] = 'created_at';
            $values = implode(',', array_fill(0, count($args), '?')).',NOW()';
            paymentQuery($conn, 'INSERT INTO payment_methods ('.implode(',', $names).') VALUES ('.$values.')', $types, ...$args);
            $id = (string) $conn->insert_id;
        } else {
            $assignments = ['name=?','code=?','provider=?','mode=?','min_amount=?','max_amount=?',
                'sort_order=?','description=?','status=?'];
            if (in_array('updated_by', $columns, true)) {
                $assignments[] = 'updated_by=?';
                $args[] = $user;
                $types .= 's';
            }
            $assignments[] = 'updated_at=NOW()';
            $args[] = $id;
            $types .= 's';
            paymentQuery($conn, 'UPDATE payment_methods SET '.implode(',', $assignments).' WHERE id=?', $types, ...$args);
        }
    }
    $conn->commit();
    $transaction = false;
    paymentResponse('success', [
        'create'=>'Payment method created successfully',
        'update'=>'Payment method updated successfully',
        'delete'=>'Payment method deleted successfully'
    ][$action], ['id'=>$id], $action === 'create' ? 201 : 200);

} catch (Throwable $e) {
    if ($transaction) {
        try { $conn->rollback(); } catch (Throwable $rollbackError) { error_log($rollbackError->getMessage()); }
    }
    if ($e instanceof InvalidArgumentException) {
        paymentResponse('error', $e->getMessage(), null, 422);
    }
    if ($e instanceof DomainException || ($e instanceof mysqli_sql_exception && $e->getCode() === 1062)) {
        paymentResponse('error', 'Payment method code already exists', null, 409);
    }
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1451) {
        paymentResponse('error', 'Payment method has dependent records. Set it inactive instead.', null, 409);
    }
    error_log($e->getMessage());
    paymentResponse('error', 'Unable to complete payment method operation', null, 500);
}

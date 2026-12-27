<?php
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) session_start();

function attributeResponse($status, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['login_id'])) {
    attributeResponse('error', 'Login required', null, 401);
}
$method = $_SERVER['REQUEST_METHOD'];
$action = $method === 'POST' ? ($_POST['attributeAction'] ?? '') : ($_GET['action'] ?? '');
$id = $method === 'POST' ? ($_POST['attributeId'] ?? '') : ($_GET['id'] ?? '');
$validId = is_string($id) && preg_match('/^[1-9][0-9]{0,19}$/D', $id)
    && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
$transaction = false;

try {
    require_once __DIR__ . '/connection.php';
    // GET: Add, edit and view.
    if ($method === 'GET' && in_array($action, ['add', 'edit', 'view'], true)) {
        $attribute = null;
        if ($action !== 'add') {
            if (!$validId) attributeResponse('error', 'Invalid attribute ID', null, 400);
            $stmt = $conn->prepare('SELECT CAST(id AS CHAR) AS id, name, status FROM attributes WHERE id = ?');
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $attribute = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$attribute) attributeResponse('error', 'Attribute not found', null, 404);
        }
        attributeResponse('success', 'Attribute fetched successfully', ['attribute' => $attribute]);
    }

    // POST: Validate action, CSRF and ID.
    if ($method !== 'POST' || !in_array($action, ['create', 'update', 'delete'], true)) {
        attributeResponse('error', 'Invalid request', null, 405);
    }
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['attribute_csrf']) || !hash_equals($_SESSION['attribute_csrf'], $token)) {
        attributeResponse('error', 'Invalid security token', null, 403);
    }
    if ($action !== 'create' && !$validId) attributeResponse('error', 'Invalid attribute ID', null, 400);

    $conn->begin_transaction();
    $transaction = true;
    if ($action !== 'create') {
        $stmt = $conn->prepare('SELECT id FROM attributes WHERE id = ? FOR UPDATE');
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$exists) throw new DomainException('Attribute not found');
    }

    if ($action === 'delete') {
        // Protect dependent values from ON DELETE CASCADE.
        // Check whether the catalog has the attribute_values table.
        $table = $conn->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attribute_values'")->fetch_row();
        if ($table) {
            $stmt = $conn->prepare('SELECT id FROM attribute_values WHERE attribute_id = ? LIMIT 1 FOR UPDATE');
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $used = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($used) throw new DomainException('Attribute has assigned values. Remove those assignments first.');
        }
        $stmt = $conn->prepare('DELETE FROM attributes WHERE id = ?');
        $stmt->bind_param('s', $id);
    } else {
        $rawName = $_POST['attributeName'] ?? '';
        $status = $_POST['attributeStatus'] ?? '';
        $name = is_string($rawName) ? trim($rawName) : '';
        if ($name === '' || !preg_match('/^.{1,100}$/usD', $name)) {
            throw new DomainException('Attribute name is required and must not exceed 100 characters.');
        }
        if (!in_array($status, ['1', '2'], true)) throw new DomainException('Invalid attribute status');
        $status = (int)$status;
        if ($action === 'create') {
            $stmt = $conn->prepare('INSERT INTO attributes (name, status) VALUES (?, ?)');
            $stmt->bind_param('si', $name, $status);
        } else {
            $stmt = $conn->prepare('UPDATE attributes SET name = ?, status = ? WHERE id = ?');
            $stmt->bind_param('sis', $name, $status, $id);
        }
    }
    $stmt->execute();
    $stmt->close();
    $conn->commit();
    $transaction = false;
    attributeResponse('success', 'Attribute ' . ['create'=>'created', 'update'=>'updated', 'delete'=>'deleted'][$action] . ' successfully');
} catch (DomainException $e) {
    if ($transaction) $conn->rollback();
    attributeResponse('error', $e->getMessage(), null, 422);
} catch (Throwable $e) {
    if ($transaction) $conn->rollback();
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) {
        attributeResponse('error', 'Attribute name already exists', null, 409);
    }
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1451) {
        attributeResponse('error', 'Attribute is referenced by other records', null, 409);
    }
    error_log($e->getMessage());
    attributeResponse('error', 'Unable to process attribute request', null, 500);
}

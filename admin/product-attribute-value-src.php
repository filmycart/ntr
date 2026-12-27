<?php
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) session_start();

function attributeValueResponse($status, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function attributeValueQuery($conn, $sql, $types = '', ...$params) {
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}
function attributeValueId($value) {
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,19}$/D', $value) ||
        (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
        throw new InvalidArgumentException('Invalid ID');
    }
    return $value;
}
$transaction = false;
try {
    if (empty($_SESSION['login_id'])) attributeValueResponse('error', 'Login required', null, 401);
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $method === 'POST' ? ($_POST['attributeValueAction'] ?? '') : ($_GET['action'] ?? '');
    $attributeSql = 'SELECT CAST(id AS CHAR) AS id, name, status FROM attributes';
    if ($method === 'GET') {
        if ($action === 'add') {
            attributeValueResponse('success', 'Attributes loaded', [
                'attributes' => $conn->query($attributeSql . ' WHERE status=1 ORDER BY name')->fetch_all(MYSQLI_ASSOC)
            ]);
        }
        if (!in_array($action, ['view', 'edit'], true)) attributeValueResponse('error', 'Invalid action', null, 400);
        $id = attributeValueId($_GET['id'] ?? '');
        $attributeValue = attributeValueQuery($conn,
            'SELECT CAST(v.id AS CHAR) AS id, CAST(v.attribute_id AS CHAR) AS attribute_id, v.value, a.name AS attribute_name FROM attribute_values v JOIN attributes a ON a.id=v.attribute_id WHERE v.id=?', 's', $id)->fetch_assoc();
        if (!$attributeValue) attributeValueResponse('error', 'Attribute value not found', null, 404);
        $attributes = attributeValueQuery($conn, $attributeSql . ' WHERE status=1 OR id=? ORDER BY name', 's', $attributeValue['attribute_id'])->fetch_all(MYSQLI_ASSOC);
        attributeValueResponse('success', 'Attribute value loaded', compact('attributeValue', 'attributes'));
    }
    if ($method !== 'POST') attributeValueResponse('error', 'Method not allowed', null, 405);
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['attribute_value_csrf']) || !hash_equals($_SESSION['attribute_value_csrf'], $_POST['csrf_token'])) {
        attributeValueResponse('error', 'Invalid security token. Reload the page.', null, 403);
    }
    if (!in_array($action, ['create', 'update', 'delete'], true)) throw new InvalidArgumentException('Invalid action');
    $conn->begin_transaction();
    $transaction = true;
    $id = $action === 'create' ? '0' : attributeValueId($_POST['attributeValueId'] ?? '');
    $existing = $id === '0' ? null : attributeValueQuery($conn, 'SELECT CAST(attribute_id AS CHAR) AS attribute_id FROM attribute_values WHERE id=? FOR UPDATE', 's', $id)->fetch_assoc();
    if ($id !== '0' && !$existing) throw new InvalidArgumentException('Attribute value not found');
    if ($action === 'delete') {
        attributeValueQuery($conn, 'DELETE FROM attribute_values WHERE id=?', 's', $id);
    } else {
        $attributeId = attributeValueId($_POST['attributeValueAttributeId'] ?? '');
        $raw = $_POST['attributeValueName'] ?? '';
        if (!is_string($raw)) throw new InvalidArgumentException('Invalid attribute value');
        $value = trim($raw);
        if (!mb_check_encoding($value, 'UTF-8') || $value === '' || mb_strlen($value, 'UTF-8') > 150) throw new InvalidArgumentException('Attribute value must contain 1 to 150 characters');
        $attribute = attributeValueQuery($conn, 'SELECT status FROM attributes WHERE id=? FOR SHARE', 's', $attributeId)->fetch_assoc();
        if (!$attribute || ((int)$attribute['status'] !== 1 && $attributeId !== ($existing['attribute_id'] ?? null))) throw new InvalidArgumentException('Select a valid active attribute');
        // Keep existing variant combination keys consistent: do not reparent values.
        if ($existing && $attributeId !== $existing['attribute_id']) throw new InvalidArgumentException('The attribute of an existing value cannot be changed');
        if (attributeValueQuery($conn, 'SELECT id FROM attribute_values WHERE attribute_id=? AND value=? AND id<>?', 'sss', $attributeId, $value, $id)->fetch_assoc()) {
            throw new InvalidArgumentException('This value already exists for the selected attribute');
        }
        if ($action === 'create') {
            attributeValueQuery($conn, 'INSERT INTO attribute_values (attribute_id, value) VALUES (?, ?)', 'ss', $attributeId, $value);
            $id = (string)$conn->insert_id;
        } else {
            attributeValueQuery($conn, 'UPDATE attribute_values SET value=? WHERE id=?', 'ss', $value, $id);
        }
    }
    $conn->commit();
    $transaction = false;
    attributeValueResponse('success', ['create'=>'Attribute value created successfully', 'update'=>'Attribute value updated successfully', 'delete'=>'Attribute value deleted successfully'][$action], ['id'=>$id]);
} catch (Throwable $e) {
    if ($transaction) $conn->rollback();
    if ($e instanceof InvalidArgumentException) attributeValueResponse('error', $e->getMessage(), null, 422);
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) attributeValueResponse('error', 'This value already exists for the selected attribute', null, 409);
    if ($e instanceof mysqli_sql_exception && in_array($e->getCode(), [1451,1452], true)) attributeValueResponse('error', 'Operation blocked by related records', null, 409);
    error_log($e->getMessage());
    attributeValueResponse('error', 'Unable to complete attribute value operation', null, 500);
}

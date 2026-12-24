<?php
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) session_start();

function variantResponse($status, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function variantQuery($conn, $sql, $types = '', ...$params) {
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}
function variantId($value) {
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,19}$/D', $value) || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
        throw new InvalidArgumentException('Invalid ID');
    }
    return $value;
}
function variantInput($key) {
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) throw new InvalidArgumentException('Invalid input: '.$key);
    return trim($value);
}
function variantMoney($value) {
    return preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $value);
}
function variantCombination($value) {
    if (strlen($value) > 500 || !preg_match('/^[1-9][0-9]*:[1-9][0-9]*(?:\|[1-9][0-9]*:[1-9][0-9]*)*$/D', $value)) {
        throw new InvalidArgumentException('Use attribute:value pairs, e.g. 1:1|2:8');
    }
    $pairs = [];
    foreach (explode('|', $value) as $pair) {
        [$attribute, $id] = explode(':', $pair);
        variantId($attribute); variantId($id);
        if (isset($pairs[$attribute])) throw new InvalidArgumentException('Each attribute may appear only once');
        $pairs[$attribute] = $id;
    }
    uksort($pairs, static fn($a, $b) => strlen((string)$a) <=> strlen((string)$b) ?: strcmp((string)$a, (string)$b));
    $result = [];
    foreach ($pairs as $attribute => $id) $result[] = $attribute.':'.$id;
    return implode('|', $result);
}

$transaction = false;
try {
    if (empty($_SESSION['login_id'])) variantResponse('error', 'Login required', null, 401);
    require_once __DIR__.'/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $method === 'POST' ? ($_POST['variantAction'] ?? '') : ($_GET['action'] ?? '');
    $productSql = 'SELECT id,name,status FROM product';
    if ($method === 'GET') {
        if ($action === 'add') {
            variantResponse('success', 'Products loaded', ['products' => $conn->query($productSql.' WHERE status=1 ORDER BY name')->fetch_all(MYSQLI_ASSOC)]);
        }
        if (!in_array($action, ['view','edit'], true)) variantResponse('error', 'Invalid action', null, 400);
        $id = variantId($_GET['id'] ?? '');
        $variant = variantQuery($conn, 'SELECT v.*,p.name AS product_name FROM product_variants v JOIN product p ON p.id=v.product_id WHERE v.id=?', 's', $id)->fetch_assoc();
        if (!$variant) variantResponse('error', 'Variant not found', null, 404);
        $products = variantQuery($conn, $productSql.' WHERE status=1 OR id=? ORDER BY name', 's', (string)$variant['product_id'])->fetch_all(MYSQLI_ASSOC);
        variantResponse('success', 'Variant loaded', compact('variant','products'));
    }
    if ($method !== 'POST') variantResponse('error', 'Method not allowed', null, 405);
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['variant_csrf']) || !hash_equals($_SESSION['variant_csrf'], $_POST['csrf_token'])) variantResponse('error', 'Invalid security token. Reload the page.', null, 403);
    if (!in_array($action, ['create','update','delete'], true)) throw new InvalidArgumentException('Invalid action');
    $conn->begin_transaction();
    $transaction = true;
    $id = $action === 'create' ? '0' : variantId($_POST['variantId'] ?? '');
    $existing = $id === '0' ? null : variantQuery($conn, 'SELECT * FROM product_variants WHERE id=? FOR UPDATE', 's', $id)->fetch_assoc();
    if ($id !== '0' && !$existing) throw new InvalidArgumentException('Variant not found');
    if ($action === 'delete') {
        variantQuery($conn, 'DELETE FROM product_variants WHERE id=?', 's', $id);
    } else {
        $productId = variantId(variantInput('variantProductId'));
        $sku = variantInput('variantSku');
        $combination = variantCombination(variantInput('variantCombinationKey'));
        $price = variantInput('variantPrice');
        $sale = variantInput('variantSalePrice');
        $stock = variantInput('variantStock');
        $status = variantInput('variantStatus');
        if ($sku === '' || mb_strlen($sku) > 100) throw new InvalidArgumentException('SKU must contain 1–100 characters');
        if (!variantMoney($price)) throw new InvalidArgumentException('Invalid price (maximum 10 integer and 2 decimal digits)');
        if ($sale !== '' && (!variantMoney($sale) || (float)$sale > (float)$price)) throw new InvalidArgumentException('Sale price must be between zero and price');
        $sale = $sale === '' ? null : $sale;
        if (!preg_match('/^[0-9]{1,10}$/D', $stock) || (float)$stock > 4294967295) throw new InvalidArgumentException('Invalid stock');
        if (!in_array($status, ['1','2'], true)) throw new InvalidArgumentException('Invalid status');
        $product = variantQuery($conn, 'SELECT status FROM product WHERE id=? FOR SHARE', 's', $productId)->fetch_assoc();
        if (!$product || ((int)$product['status'] !== 1 && (string)($existing['product_id'] ?? '') !== $productId)) throw new InvalidArgumentException('Select a valid active product');
        if (variantQuery($conn, 'SELECT id FROM product_variants WHERE sku=? AND id<>?', 'ss', $sku, $id)->fetch_assoc()) throw new InvalidArgumentException('SKU already exists');
        if (variantQuery($conn, 'SELECT id FROM product_variants WHERE product_id=? AND combination_key=? AND id<>?', 'sss', $productId, $combination, $id)->fetch_assoc()) throw new InvalidArgumentException('Combination already exists for this product');
        $args = [$productId,$sku,$combination,$price,$sale,$stock,(int)$status];
        if ($action === 'create') {
            variantQuery($conn, 'INSERT INTO product_variants (product_id,sku,combination_key,price,sale_price,stock,status) VALUES (?,?,?,?,?,?,?)', 'ssssssi', ...$args);
            $id = (string)$conn->insert_id;
        } else {
            $args[] = $id;
            variantQuery($conn, 'UPDATE product_variants SET product_id=?,sku=?,combination_key=?,price=?,sale_price=?,stock=?,status=? WHERE id=?', 'ssssssis', ...$args);
        }
    }
    $conn->commit();
    $transaction = false;
    variantResponse('success', ['create'=>'Variant created successfully','update'=>'Variant updated successfully','delete'=>'Variant deleted successfully'][$action], ['id'=>$id]);
} catch (Throwable $e) {
    if ($transaction) $conn->rollback();
    if ($e instanceof InvalidArgumentException) variantResponse('error', $e->getMessage(), null, 422);
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) variantResponse('error', 'Duplicate SKU or product combination', null, 409);
    if ($e instanceof mysqli_sql_exception && in_array($e->getCode(), [1451,1452], true)) variantResponse('error', 'Operation conflicts with related records', null, 409);
    error_log($e->getMessage());
    variantResponse('error', 'Unable to complete variant operation', null, 500);
}

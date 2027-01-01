<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/admin-common/core.php';
require_once __DIR__ . '/../includes/slider-link.php';

function sliderResponse(string $status, string $message, $data = null, int $code = 200): never
{
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function sliderText(string $name, int $max): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > $max) {
        throw new InvalidArgumentException('Enter a valid slider title and description.');
    }
    return trim($value);
}

function sliderUpload(string $field, bool $required): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) throw new InvalidArgumentException('Please select an image.');
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Image upload failed.');
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $info = @getimagesize($file['tmp_name']);
    if (!isset($types[$extension]) || !$info || ($info['mime'] ?? '') !== $types[$extension]) {
        throw new InvalidArgumentException('Select a JPG, PNG or WEBP image.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/image/' . $name)) {
        throw new RuntimeException('Image could not be saved.');
    }
    return $name;
}

$newImage = null;
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $identity = amIdentity($conn);
    $action = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['sliderAction'] ?? '')
        : ($_GET['action'] ?? '');
    if (!is_string($action) || !in_array($action, ['create', 'update', 'edit', 'view', 'delete'], true)) {
        throw new InvalidArgumentException('Invalid request.');
    }
    $write = in_array($action, ['create', 'update'], true);
    if (($write && $_SERVER['REQUEST_METHOD'] !== 'POST') || (!$write && $_SERVER['REQUEST_METHOD'] !== 'GET')) {
        sliderResponse('error', 'Method not allowed.', null, 405);
    }
    // The module defines view and manage permissions.
    $permission = in_array($action, ['create', 'update', 'edit'], true) ? 'manage' : 'view';
    if (!amCan($identity, 'sliders', $permission)) {
        sliderResponse('error', 'Permission denied.', null, 403);
    }
    if ($write && (!is_string($_POST['csrf_token'] ?? null)
        || empty($_SESSION['ecommerce_admin_csrf'])
        || !hash_equals($_SESSION['ecommerce_admin_csrf'], $_POST['csrf_token']))) {
        sliderResponse('error', 'Invalid security token. Reload the page.', null, 403);
    }
    $id = $action === 'create' ? null : amId($_POST['sliderId'] ?? $_GET['id'] ?? '');
    $row = null;
    if ($id !== null) {
        $row = amOne($conn, 'SELECT s.id, s.title, s.`desc`, s.status, s.image, s.link_url, s.product_id, p.name AS product_name FROM slider s LEFT JOIN product p ON p.id = s.product_id WHERE s.id = ?', [$id]);
        if (!$row) sliderResponse('error', 'Slider not found.', null, 404);
    }
    if (!$write) sliderResponse('success', 'Slider fetched successfully.', $row);

    $prefix = $action === 'create' ? 'slider' : 'editSlider';
    $title = sliderText($prefix . 'Title', 100);
    $desc = sliderText($prefix . 'Desc', 500);
    $linkInput = $_POST[$prefix . 'Link'] ?? '';
    if (!is_string($linkInput)) throw new InvalidArgumentException('Invalid slider link.');
    $link = ntSliderLink($linkInput);
    $productInput = $_POST[$prefix . 'ProductId'] ?? '';
    if (!is_string($productInput)) throw new InvalidArgumentException('Select a valid product.');
    $productId = null;
    if ($productInput !== '') {
        $productId = amId($productInput);
        $product = amOne($conn, 'SELECT id FROM product WHERE id = ? AND status = 1', [$productId]);
        if (!$product) throw new InvalidArgumentException('Select an active product or clear the selection.');
    }
    $status = $_POST[$prefix . 'Status'] ?? '';
    if (!in_array($status, ['1', '2'], true)) throw new InvalidArgumentException('Select a valid status.');

    $newImage = sliderUpload($prefix . 'Image', $action === 'create');
    $image = $newImage ?? $row['image'];
    $userId = (int) $_SESSION['login_id'];
    if ($action === 'create') {
        $stmt = amQuery($conn,
            'INSERT INTO slider (title, `desc`, image, link_url, product_id, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$title, $desc, $image, $link, $productId, $status, $userId]);
        $savedId = $stmt->insert_id;
    } else {
        $stmt = amQuery($conn,
            'UPDATE slider SET title = ?, `desc` = ?, image = ?, link_url = ?, product_id = ?, status = ?, updated_by = ?, updated_at = NOW() WHERE id = ?',
            [$title, $desc, $image, $link, $productId, $status, $userId, $id]);
        $savedId = $id;
    }
    $stmt->close();
    $newImage = null;
    if ($action === 'update' && $image !== $row['image'] && !empty($row['image'])
        && basename($row['image']) === $row['image']) {
        $oldPath = __DIR__ . '/image/' . $row['image'];
        if (is_file($oldPath)) @unlink($oldPath);
    }
    sliderResponse('success', $action === 'create' ? 'Slider created successfully.' : 'Slider updated successfully.', ['id' => $savedId]);
} catch (InvalidArgumentException $e) {
    if ($newImage) @unlink(__DIR__ . '/image/' . $newImage);
    sliderResponse('error', $e->getMessage(), null, 400);
} catch (Throwable $e) {
    if ($newImage) @unlink(__DIR__ . '/image/' . $newImage);
    error_log('Slider error: ' . $e->getMessage());
    $code = in_array($e->getCode(), [401, 403], true) ? $e->getCode() : 500;
    sliderResponse('error', $code === 500 ? 'Unable to save or load slider. Check the database migration.' : $e->getMessage(), null, $code);
}

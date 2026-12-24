<?php

header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function brandResponse($status, $message, $data = null, $code = 200)
{
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function brandQuery($conn, $sql, $types = '', ...$params)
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

function brandId($value)
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,19}$/D', $value)
        || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
        throw new InvalidArgumentException('Invalid brand ID');
    }
    return $value;
}

function brandInput($key, $min, $max)
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        throw new InvalidArgumentException('Invalid ' . $key);
    }
    $value = trim($value);
    $length = mb_strlen($value, 'UTF-8');
    if ($length < $min || $length > $max) {
        throw new InvalidArgumentException(substr($key, 5) . " must contain $min–$max characters");
    }
    return $value;
}

function brandRemoveFile($file)
{
    if (!$file || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $file)) {
        return;
    }
    $path = __DIR__ . '/image/brands/' . $file;
    if (is_file($path) && !@unlink($path)) {
        error_log('Unable to remove brand logo: ' . $path);
    }
}

function brandUpload()
{
    $file = $_FILES['brandLogo'] ?? null;
    if ($file === null) {
        return null;
    }
    if (!is_array($file) || !isset($file['error']) || !is_int($file['error'])) {
        throw new InvalidArgumentException('Invalid logo upload');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !isset($file['tmp_name'], $file['size'])
        || !is_string($file['tmp_name']) || !is_int($file['size'])
        || $file['size'] < 1 || $file['size'] > 2097152
        || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Logo must upload successfully and be at most 2 MB');
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $image = @getimagesize($file['tmp_name']);
    if (!isset($allowed[$mime]) || !$image || ($image['mime'] ?? '') !== $mime) {
        throw new InvalidArgumentException('Only valid JPG, PNG and WEBP logos are allowed');
    }
    $dir = __DIR__ . '/image/brands/';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Logo directory unavailable');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        throw new RuntimeException('Logo upload failed');
    }
    return $name;
}

$transaction = false;
$newFile = $oldFile = null;

try {
    if (empty($_SESSION['login_id'])) {
        brandResponse('error', 'Login required', null, 401);
    }
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $action = $method === 'POST' ? ($_POST['brandAction'] ?? '') : ($_GET['action'] ?? '');

    // GET: add, view and edit.
    if ($method === 'GET') {
        if ($action === 'add') {
            brandResponse('success', 'Brand form loaded', ['brand' => null]);
        }
        if (!in_array($action, ['view', 'edit'], true)) {
            brandResponse('error', 'Invalid action', null, 400);
        }
        $id = brandId($_GET['id'] ?? '');
        $brand = brandQuery($conn, 'SELECT * FROM brands WHERE id = ?', 's', $id)->fetch_assoc();
        if (!$brand) {
            brandResponse('error', 'Brand not found', null, 404);
        }
        brandResponse('success', 'Brand loaded', compact('brand'));
    }

    // POST: create, update and delete.
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        brandResponse('error', 'Method not allowed', null, 405);
    }
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['brand_csrf'])
        || !hash_equals($_SESSION['brand_csrf'], $_POST['csrf_token'])) {
        brandResponse('error', 'Invalid security token. Reload the page.', null, 403);
    }
    if (!in_array($action, ['create', 'update', 'delete'], true)) {
        throw new InvalidArgumentException('Invalid action');
    }

    $id = $action === 'create' ? '0' : brandId($_POST['brandId'] ?? '');
    $conn->begin_transaction();
    $transaction = true;
    $existing = $action === 'create' ? null : brandQuery(
        $conn, 'SELECT * FROM brands WHERE id = ? FOR UPDATE', 's', $id
    )->fetch_assoc();

    if ($action !== 'create' && !$existing) {
        $conn->rollback();
        $transaction = false;
        brandResponse('error', 'Brand not found', null, 404);
    }

    if ($action === 'delete') {
        // A product.brand_id foreign key with RESTRICT prevents deleting assigned brands.
        brandQuery($conn, 'DELETE FROM brands WHERE id = ?', 's', $id);
        $oldFile = $existing['logo'];
    } else {
        $name = brandInput('brandName', 2, 100);
        $slug = brandInput('brandSlug', 2, 100);
        $desc = brandInput('brandDesc', 0, 500);
        $website = brandInput('brandWebsite', 0, 255);
        $sort = brandInput('brandSortOrder', 1, 10);
        $status = $_POST['brandStatus'] ?? '';
        $removeLogo = $_POST['brandRemoveLogo'] ?? '0';

        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new InvalidArgumentException('Use lowercase letters, numbers and hyphens in slug');
        }
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL)
            || !in_array(strtolower(parse_url($website, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))) {
            throw new InvalidArgumentException('Enter a valid HTTP or HTTPS website URL');
        }
        if (!preg_match('/^[0-9]+$/D', $sort) || (float) $sort > 4294967295) {
            throw new InvalidArgumentException('Sort order must be a whole number between 0 and 4294967295');
        }
        if (!in_array($status, ['1', '2'], true)) {
            throw new InvalidArgumentException('Invalid status');
        }
        if (!in_array($removeLogo, ['0', '1'], true)) {
            throw new InvalidArgumentException('Invalid logo removal value');
        }
        if (brandQuery($conn, 'SELECT id FROM brands WHERE name = ? AND id <> ?', 'ss', $name, $id)->fetch_assoc()) {
            throw new DomainException('Brand name already exists');
        }
        if (brandQuery($conn, 'SELECT id FROM brands WHERE slug = ? AND id <> ?', 'ss', $slug, $id)->fetch_assoc()) {
            throw new DomainException('Brand slug already exists');
        }

        $newFile = brandUpload();
        $logo = $existing['logo'] ?? null;
        // New upload takes precedence over removal.
        if ($newFile !== null || $removeLogo === '1') {
            $oldFile = $logo;
            $logo = $newFile;
        }
        $user = brandId((string) $_SESSION['login_id']);
        $args = [$name, $slug, $desc, $logo, $website, $sort, (int) $status, $user];

        if ($action === 'create') {
            brandQuery($conn, 'INSERT INTO brands
                (name, slug, description, logo, website, sort_order, status, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())', 'ssssssis', ...$args);
            $id = (string) $conn->insert_id;
        } else {
            $args[] = $id;
            brandQuery($conn, 'UPDATE brands SET name = ?, slug = ?, description = ?, logo = ?,
                website = ?, sort_order = ?, status = ?, updated_by = ?, updated_at = NOW()
                WHERE id = ?', 'ssssssiss', ...$args);
        }
    }

    $conn->commit();
    $transaction = false;
    brandRemoveFile($oldFile);
    brandResponse('success', [
        'create' => 'Brand created successfully',
        'update' => 'Brand updated successfully',
        'delete' => 'Brand deleted successfully'
    ][$action], ['id' => $id]);

} catch (Throwable $e) {
    if ($transaction) {
        try {
            $conn->rollback();
            brandRemoveFile($newFile);
        } catch (Throwable $rollbackError) {
            error_log('Brand rollback failed: ' . $rollbackError->getMessage());
        }
    }
    if ($e instanceof InvalidArgumentException) {
        brandResponse('error', $e->getMessage(), null, 422);
    }
    if ($e instanceof DomainException) {
        brandResponse('error', $e->getMessage(), null, 409);
    }
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) {
        brandResponse('error', 'Brand name or slug already exists', null, 409);
    }
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1451) {
        brandResponse('error', 'Brand is assigned to products or other records and cannot be deleted', null, 409);
    }
    error_log('Brand operation: ' . $e->getMessage());
    brandResponse('error', 'Unable to complete brand operation', null, 500);
}

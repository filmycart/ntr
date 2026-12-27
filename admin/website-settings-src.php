<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) session_start();
require_once('website-config.php');

function wcResponse(string $status, string $message, int $code = 200, array $data = []): void {
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Admin is located one level below the public website directory.
function wcBrandingPublicBase(string $key): string {
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $base = rtrim(dirname(dirname($script)), '/');

    if ($base !== '' && (!wcAssetUrl($base) || $base[0] !== '/')) {
        throw new RuntimeException(
            'Unable to determine public upload URL.'
        );
    }

    $folder = wcBrandingFolder($key);

    return $base . '/images/uploads/branding/' . $folder;
}

function wcBrandingFolder(string $key): string {
    return match ($key) {
        'logo_url'           => 'logo',
        'mobile_logo_url'    => 'mobile_logo',
        'favicon_url'        => 'favicon',
        'mobile_favicon_url' => 'mobile_favicon',
        default => throw new InvalidArgumentException(
            'Invalid branding field name.'
        ),
    };
}

// Check the ICO directory and ensure each image entry is within the file.
function wcValidIco(string $path, int $size): bool {
    $bytes = file_get_contents($path);
    if ($bytes === false || $size < 22 || substr($bytes, 0, 4) !== "\x00\x00\x01\x00") return false;
    $count = unpack('v', substr($bytes, 4, 2))[1];
    $end = 6 + 16 * $count;
    if ($count < 1 || $count > 64 || $end > $size) return false;
    for ($i = 0; $i < $count; $i++) {
        $entry = unpack('Vlength/Voffset', substr($bytes, 6 + 16 * $i + 8, 8));
        if ($entry['length'] < 8 || $entry['offset'] < $end || $entry['offset'] > $size || $entry['length'] > $size - $entry['offset']) return false;
        $head = substr($bytes, $entry['offset'], 8);
        if ($head !== "\x89PNG\r\n\x1a\n" && !in_array(unpack('V', substr($head, 0, 4))[1], [12, 40, 52, 56, 108, 124], true)) return false;
    }
    return true;
}

function wcUploadBranding(
    string $key,
    array $file,
    array &$createdFiles
): ?string {
    $field = wcSchema()['branding']['fields'][$key] ?? null;

    if ($field === null || $field[1] !== 'image_upload') {
        throw new InvalidArgumentException(
            'Invalid branding image field.'
        );
    }

    $isLogo = wcIsBrandingLogo($key);
    $label = $field[0];
    $error = $file['error'] ?? null;

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException(
            $label . ' upload failed. Check file size and PHP upload limits.'
        );
    }

    $tmp = $file['tmp_name'] ?? null;
    if (!is_string($tmp) || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException(
            'Invalid ' . $label . ' upload.'
        );
    }

    // File size validation
    $size = filesize($tmp);
    $max = $isLogo
        ? 2 * 1024 * 1024
        : 512 * 1024;

    if ($size === false || $size < 1 || $size > $max) {
        throw new InvalidArgumentException(
            $label . ' must be within ' .
            ($isLogo ? '2 MB.' : '512 KB.')
        );
    }

    // MIME type validation
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $types = $isLogo
        ? [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp'
        ]
        : [
            'image/png'                => 'png',
            'image/x-icon'             => 'ico',
            'image/vnd.microsoft.icon' => 'ico'
        ];

    $ext = $types[$mime] ?? null;

    $original = $file['name'] ?? '';

    $originalExt = is_string($original)
        ? strtolower(pathinfo($original, PATHINFO_EXTENSION))
        : '';

    if ($originalExt === 'jpeg') {
        $originalExt = 'jpg';
    }

    if ($ext === null || $originalExt !== $ext) {
        throw new InvalidArgumentException(
            'Unsupported or mismatched ' . $label . ' image type.'
        );
    }

    // Image validation
    if ($ext === 'ico') {
        if (!wcValidIco($tmp, $size)) {
            throw new InvalidArgumentException(
                'Invalid favicon ICO file.'
            );
        }
    } else {
        $info = @getimagesize($tmp);
        $maxDimension = $isLogo ? 4096 : 512;
        if (
            !$info ||
            ($info['mime'] ?? '') !== $mime ||
            $info[0] < 1 ||
            $info[1] < 1 ||
            $info[0] > $maxDimension ||
            $info[1] > $maxDimension
        ) {
            throw new InvalidArgumentException(
                $label . ' is invalid or exceeds ' .
                $maxDimension . ' × ' .
                $maxDimension . ' pixels.'
            );
        }
    }

    // Dynamic folder based on branding field name
    $folder = wcBrandingFolder($key);

    // Public upload URL
    $publicBase = wcBrandingPublicBase($key);

    // Physical upload directory
    $dir = dirname(__DIR__) .
        '/images/uploads/branding/' . $folder;

    // Automatically create the upload folder
    if (
        !is_dir($dir) &&
        !@mkdir($dir, 0755, true) &&
        !is_dir($dir)
    ) {
        throw new RuntimeException(
            'Cannot create ' . $folder . ' upload folder.'
        );
    }

    // Check directory permissions
    if (!is_writable($dir)) {
        throw new RuntimeException(
            $folder . ' upload folder is not writable.'
        );
    }

    // Generate unique image filename
    $name = $folder . '_' .
        bin2hex(random_bytes(16)) . '.' . $ext;

    $destination = $dir . '/' . $name;

    // Upload image
    if (!move_uploaded_file($tmp, $destination)) {
        throw new RuntimeException(
            'Unable to store ' . $label . ' image.'
        );
    }

    // Track uploaded files for transaction rollback
    $createdFiles[] = $destination;

    // Set file permissions
    if (!chmod($destination, 0644)) {
        throw new RuntimeException(
            'Unable to set branding image permissions.'
        );
    }

    // Return image URL for database storage
    return $publicBase . '/' . $name;
}

$transaction = false;
$createdFiles = [];
try {
    if (empty($_SESSION['login_id'])) wcResponse('error', 'Login required', 401);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST'); wcResponse('error', 'Method not allowed', 405);
    }
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        wcResponse('error', 'Empty request or upload exceeds PHP post_max_size.', 413);
    }
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || empty($_SESSION['website_settings_csrf']) || !hash_equals($_SESSION['website_settings_csrf'], $token)) {
        wcResponse('error', 'Invalid CSRF token. Reload the page.', 403);
    }
    require __DIR__.'/connection.php';
    $conn->set_charset('utf8mb4');
    require_once __DIR__.'/website-settings-auth.php';
    wcRequireAdmin($conn, 'manage');
    $schema = wcSchema();
    $group = $_POST['setting_group'] ?? null;
    if (!is_string($group) || !isset($schema[$group])) wcResponse('error', 'Invalid configuration group', 422);
    $fields = $schema[$group]['fields'];
    $textFields = array_filter($fields, static fn($field) => $field[1] !== 'image_upload');
    $uploadFields = array_diff_key($fields, $textFields);
    $input = $_POST['settings'] ?? null;
    if (!is_array($input) || array_diff_key($input, $textFields) || array_diff_key($textFields, $input) || array_diff_key($_FILES, $uploadFields)) {
        wcResponse('error', 'Unexpected or missing configuration fields', 422);
    }
    $values = [];
    $uploaded = [];
    foreach ($textFields as $key => $field) $values[$key] = wcValidate($key, $input[$key], $field);
    foreach ($uploadFields as $key => $field) {
        if (!isset($_FILES[$key])) continue;
        $path = wcUploadBranding($key, $_FILES[$key], $createdFiles);
        if ($path !== null) {
            $values[$key] = wcValidate($key, $path, $field);
            $uploaded[$key] = $values[$key];
        }
    }
    // Missing file inputs are deliberately not written: keep existing image paths.
    $conn->begin_transaction(); $transaction = true;
    $stmt = $conn->prepare('INSERT INTO website_settings (setting_group,setting_key,setting_value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=?');
    try {
        foreach ($values as $key => $value) {
            $stmt->bind_param('ssss', $group, $key, $value, $value);
            $stmt->execute();
        }
    } finally { $stmt->close(); }
    $conn->commit(); $transaction = false;
    $createdFiles = []; // The committed settings now reference these files.
    wcResponse('success', $schema[$group]['title'].' saved successfully.', 200, $uploaded);
} catch (Throwable $e) {
    if ($transaction) {
        try { $conn->rollback(); } catch (Throwable $rollbackError) { error_log($rollbackError->getMessage()); }
    }
    foreach ($createdFiles as $path) {
        if (is_file($path) && !@unlink($path)) error_log('Unable to remove failed branding upload: '.$path);
    }
    if ($e instanceof InvalidArgumentException) wcResponse('error', $e->getMessage(), 422);
    $code = (int)$e->getCode();
    if (in_array($code, [401, 403], true)) wcResponse('error', 'Access denied', $code);
    error_log('Website settings: '.$e->getMessage());
    wcResponse('error', 'Unable to save website settings.', 500);
}

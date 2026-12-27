<?php

header('Content-Type: application/json; charset=utf-8');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Return JSON response.
 */
function categoryResponse($status, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode(
        compact('status', 'message', 'data'),
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * Execute prepared SQL query.
 */
function categoryQuery($conn, $sql, $types = '', ...$params)
{
    $stmt = $conn->prepare($sql);

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    $result = $stmt->get_result();

    $stmt->close();

    return $result;
}

/**
 * Validate category or category ID.
 */
function categoryId($value)
{
    if (
        !is_scalar($value) ||
        !preg_match('/^[1-9][0-9]*$/D', (string) $value)
    ) {
        throw new InvalidArgumentException('Invalid ID');
    }

    return (string) $value;
}

/**
 * Get category images.
 */
function categoryImages($conn, $id)
{
    return categoryQuery(
        $conn,
        'SELECT
            id,
            image,
            is_primary
         FROM product_category_images
         WHERE category_id = ?
         ORDER BY is_primary DESC, id',
        's',
        $id
    )->fetch_all(MYSQLI_ASSOC);
}

/**
 * Remove category image files.
 */
function categoryRemoveFiles($files)
{
    foreach ($files as $file) {
        $path = __DIR__ . '/image/categories/' . basename($file);

        if (
            $file !== '' &&
            is_file($path) &&
            !@unlink($path)
        ) {
            error_log('Unable to remove category image: ' . $path);
        }
    }
}

/**
 * Validate uploaded category images.
 */
function categoryUploads()
{
    $files = $_FILES['categoryImages'] ?? null;

    if (!$files) {
        return [];
    }

    if (!is_array($files['error'])) {
        throw new InvalidArgumentException('Invalid upload');
    }

    $uploads = [];

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($files['error'] as $i => $error) {

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if (
            $error !== UPLOAD_ERR_OK ||
            $files['size'][$i] > 2097152
        ) {
            throw new InvalidArgumentException(
                'Each image must upload successfully and be at most 2 MB'
            );
        }

        $tmp = $files['tmp_name'][$i];
        $mime = $finfo->file($tmp);

        if (
            !isset($allowed[$mime]) ||
            !is_uploaded_file($tmp) ||
            !@getimagesize($tmp)
        ) {
            throw new InvalidArgumentException(
                'Only valid JPG, PNG and WEBP images are allowed'
            );
        }

        $uploads[] = [
            'tmp'  => $tmp,
            'name' => bin2hex(random_bytes(16)) . '.' . $allowed[$mime]
        ];
    }

    return $uploads;
}


$transaction = false;
$newFiles = $oldFiles = [];
try {
    if (empty($_SESSION['login_id'])) categoryResponse('error', 'Login required', null, 401);
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $method === 'POST' ? ($_POST['categoryAction'] ?? '') : ($_GET['action'] ?? '');
    if ($method === 'GET') {
        if (!in_array($action, ['add','edit','view','clone'], true)) throw new InvalidArgumentException('Invalid action');
        $category = null; $images = [];
        if ($action !== 'add') {
            $id = categoryId($_GET['id'] ?? '');
            $category = categoryQuery($conn, 'SELECT * FROM product_categories WHERE id = ?', 's', $id)->fetch_assoc();
            if (!$category) categoryResponse('error', 'Category not found', null, 404);
            $images = categoryImages($conn, $id);
            if ($action === 'clone') {
                $category['clone_name'] = mb_substr($category['name'], 0, 143) . ' (Copy)';
                for ($n = 1; ; $n++) {
                    $suffix = $n === 1 ? '-copy' : '-copy-' . $n;
                    $candidate = rtrim(substr($category['slug'], 0, 150 - strlen($suffix)), '-') . $suffix;
                    if (!categoryQuery($conn, 'SELECT id FROM product_categories WHERE slug=?', 's', $candidate)->fetch_assoc()) {
                        $category['clone_slug'] = $candidate;
                        break;
                    }
                }
            }
        }
        $parents = $conn->query('SELECT id, parent_id, name, status FROM product_categories ORDER BY name')->fetch_all(MYSQLI_ASSOC);
        categoryResponse('success', 'Category loaded', compact('category','images','parents'));
    }
    if ($method !== 'POST') categoryResponse('error', 'Method not allowed', null, 405);
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) throw new InvalidArgumentException('Request exceeds PHP upload limits');
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['category_csrf']) || !hash_equals($_SESSION['category_csrf'], $_POST['csrf_token'])) categoryResponse('error', 'Invalid security token', null, 403);
    if (!in_array($action, ['create','update','delete','clone'], true)) throw new InvalidArgumentException('Invalid action');
    $conn->begin_transaction(); $transaction = true;
    // Serialize category hierarchy changes to prevent concurrent cycles.
    $rows = $conn->query('SELECT id, parent_id FROM product_categories ORDER BY id FOR UPDATE')->fetch_all(MYSQLI_ASSOC);
    $tree = []; foreach ($rows as $row) $tree[(string)$row['id']] = $row['parent_id'];
    $id = $action === 'create' ? '0' : categoryId($_POST['categoryId'] ?? '');
    if ($id !== '0' && !array_key_exists($id, $tree)) throw new InvalidArgumentException('Category not found');
    $images = $id === '0' ? [] : categoryImages($conn, $id);
    $sourceId = $action === 'clone' ? $id : null;
    if ($action === 'delete') {
        // Products in the supplied module store category IDs as CSV.
        if (categoryQuery($conn, 'SELECT id FROM product WHERE FIND_IN_SET(?, category_id) LIMIT 1', 's', $id)->fetch_assoc()) throw new InvalidArgumentException('Category is assigned to products. Remove assignments first.');
        categoryQuery($conn, 'DELETE FROM product_categories WHERE id = ?', 's', $id);
        $oldFiles = array_column($images, 'image');
    } else {
        foreach (['Name','Slug'] as $field) {
            $raw = $_POST['category'.$field] ?? '';
            if (!is_string($raw) || mb_strlen(trim($raw)) < 3 || mb_strlen(trim($raw)) > 150) throw new InvalidArgumentException($field.' must contain 3–150 characters');
            $v[$field] = trim($raw);
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $v['Slug'])) throw new InvalidArgumentException('Invalid slug');
        $status = $_POST['categoryStatus'] ?? '';
        if (!in_array($status, ['1','2'], true)) throw new InvalidArgumentException('Invalid status');
        $parent = $_POST['categoryParentId'] ?? '';
        $parent = $parent === '' ? null : categoryId($parent);
        $seen = []; $cursor = $parent;
        while ($cursor !== null) {
            $cursor = (string)$cursor;
            if (($action !== 'clone' && $cursor === $id) || isset($seen[$cursor]) || !array_key_exists($cursor,$tree)) throw new InvalidArgumentException('Invalid or circular parent category');
            $seen[$cursor] = true; $cursor = $tree[$cursor];
        }
        $uploads = categoryUploads();
        $user = (int)$_SESSION['login_id'];
        if (in_array($action, ['create','clone'], true)) {
            categoryQuery($conn, 'INSERT INTO product_categories (parent_id,name,slug,status,created_by,created_at) VALUES (?,?,?,?,?,NOW())', 'sssii', $parent,$v['Name'],$v['Slug'],(int)$status,$user);
            $id = (string)$conn->insert_id;
        } else {
            categoryQuery($conn, 'UPDATE product_categories SET parent_id=?,name=?,slug=?,status=?,updated_by=?,updated_at=NOW(),created_at=created_at WHERE id=?', 'sssiis', $parent,$v['Name'],$v['Slug'],(int)$status,$user,$id);
        }
        $primary = $_POST['primaryImageId'] ?? '';

        /*
        | Upload new category images
        */

        if ($uploads) {

            $index = categoryId($primary);

            if ((int) $index > count($uploads)) {
                throw new InvalidArgumentException(
                    'Select a valid primary image'
                );
            }

            $dir = __DIR__ . '/image/categories/';

            /*
            | Create upload directory if not available
            */

            if (
                !is_dir($dir) &&
                !mkdir($dir, 0755, true)
            ) {
                throw new RuntimeException(
                    'Upload directory unavailable'
                );
            }

            /*
            | Delete existing category image records
            */

            categoryQuery(
                $conn,
                'DELETE FROM product_category_images
                 WHERE category_id = ?',
                's',
                $id
            );

            if ($action !== 'clone') $oldFiles = array_column($images, 'image');

            /*
            | Upload and insert new category images
            */

            foreach ($uploads as $i => $file) {

                if (
                    !move_uploaded_file(
                        $file['tmp'],
                        $dir . $file['name']
                    )
                ) {
                    throw new RuntimeException(
                        'Image upload failed'
                    );
                }

                $newFiles[] = $file['name'];

                categoryQuery(
                    $conn,
                    'INSERT INTO product_category_images (
                        category_id,
                        image,
                        is_primary
                    ) VALUES (?, ?, ?)',
                    'ssi',
                    $id,
                    $file['name'],
                    (int) ($i + 1 === (int) $index)
                );
            }

        } elseif ($action === 'clone') {
            // Copy physical files, not just database references.
            $dir = __DIR__ . '/image/categories/';
            if (!$images) {
                $legacy = categoryQuery($conn, 'SELECT image FROM product_categories WHERE id=?', 's', $sourceId)->fetch_assoc();
                if (!empty($legacy['image'])) $images = [['id'=>'0','image'=>$legacy['image'],'is_primary'=>1]];
            }
            if ($images) {
                if ($primary === '') $primary = (string)$images[0]['id'];
                if (!is_string($primary) || !in_array($primary, array_map('strval', array_column($images, 'id')), true)) {
                    throw new InvalidArgumentException('Invalid source primary image');
                }
                foreach ($images as $image) {
                    $filename = $image['image'];
                    if (basename($filename) !== $filename) throw new InvalidArgumentException('Invalid source image filename');
                    $src = $dir . $filename;
                    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['jpg','jpeg','png','webp'], true) || !is_file($src) || is_link($src) || !is_readable($src) || !@getimagesize($src)) {
                        throw new InvalidArgumentException('Source image unavailable or invalid: ' . $filename);
                    }
                    $newName = bin2hex(random_bytes(16)) . '.' . $ext;
                    $newFiles[] = $newName;
                    if (!@copy($src, $dir . $newName)) throw new RuntimeException('Unable to copy category image');
                    categoryQuery($conn, 'INSERT INTO product_category_images (category_id,image,is_primary) VALUES (?,?,?)', 'ssi', $id, $newName, (int)((string)$image['id'] === $primary));
                }
            }
        } elseif ($images) {

            /*
            | Update primary image without new uploads
            */

            $primary = categoryId($primary);

            if (
                !in_array(
                    $primary,
                    array_map(
                        'strval',
                        array_column($images, 'id')
                    ),
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid primary image'
                );
            }

            categoryQuery(
                $conn,
                'UPDATE product_category_images
                 SET is_primary = CASE
                    WHEN id = ? THEN 1
                    ELSE 0
                 END
                 WHERE category_id = ?',
                'ss',
                $primary,
                $id
            );


        }
        $primaryRow = categoryQuery($conn, 'SELECT image FROM product_category_images WHERE category_id=? AND is_primary=1 LIMIT 1', 's', $id)->fetch_assoc();
        if ($primaryRow) categoryQuery($conn, 'UPDATE product_categories SET image=?, created_at=created_at WHERE id=?', 'ss', $primaryRow['image'], $id);
    }

    /*
    |--------------------------------------------------------------------------
    | Commit Database Transaction
    |--------------------------------------------------------------------------
    */

    $conn->commit();

    $transaction = false;

    /*
    | Remove old image files after successful commit
    */

    categoryRemoveFiles($oldFiles);

    /*
    |--------------------------------------------------------------------------
    | Return Success Response
    |--------------------------------------------------------------------------
    */

    categoryResponse(
        'success',
        [
            'create' => 'Category created successfully',
            'update' => 'Category updated successfully',
            'delete' => 'Category deleted successfully',
            'clone' => 'Category cloned successfully'
        ][$action],
        [
            'id' => $id
        ]
    );

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | Rollback Transaction and Remove Newly Uploaded Files
    |--------------------------------------------------------------------------
    */

    if ($transaction) {
        $conn->rollback();

        categoryRemoveFiles($newFiles);
    }

    /*
    | Handle validation errors
    */

    if ($e instanceof InvalidArgumentException) {
        categoryResponse(
            'error',
            $e->getMessage(),
            null,
            422
        );
    }

    /*
    | Handle duplicate record errors
    */

    if (
        $e instanceof mysqli_sql_exception &&
        $e->getCode() === 1062
    ) {
        categoryResponse(
            'error',
            'Duplicate category slug or value',
            null,
            409
        );
    }

    /*
    | Handle foreign key constraint errors
    */

    if (
        $e instanceof mysqli_sql_exception &&
        $e->getCode() === 1451
    ) {
        categoryResponse(
            'error',
            'Category has dependent records and cannot be deleted',
            null,
            409
        );
    }

    /*
    | Log unexpected errors
    */

    error_log($e->getMessage());

    categoryResponse(
        'error',
        'Unable to complete category operation',
        null,
        500
    );
}

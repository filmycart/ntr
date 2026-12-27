<?php

header('Content-Type: application/json; charset=utf-8');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Return JSON response.
 */
function productResponse($status, $message, $data = null, $code = 200)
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
function productQuery($conn, $sql, $types = '', ...$params)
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
 * Validate product or category ID.
 */
function productId($value)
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
 * Get product images.
 */
function productImages($conn, $id)
{
    return productQuery(
        $conn,
        'SELECT
            id,
            image,
            is_primary
         FROM product_images
         WHERE product_id = ?
         ORDER BY is_primary DESC, id',
        's',
        $id
    )->fetch_all(MYSQLI_ASSOC);
}

/**
 * Remove product image files.
 */
function productRemoveFiles($files)
{
    foreach ($files as $file) {
        $path = __DIR__ . '/image/products/' . basename($file);

        if (
            $file !== '' &&
            is_file($path) &&
            !@unlink($path)
        ) {
            error_log('Unable to remove product image: ' . $path);
        }
    }
}

/**
 * Duplicate the product and its catalog children within the caller's transaction.
 * The clone starts inactive with zero inventory and owns its own image files.
 */
function productClone($conn, $source, $images, $user, &$newFiles)
{
    $sourceId = (string) $source['id'];
    $name = mb_substr($source['name'], 0, 93, 'UTF-8') . ' (Copy)';

    // Keep the slug within the existing 30-character validation limit.
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($source['slug'])), '-');
    $base = rtrim(substr($base ?: 'product', 0, 12), '-');
    do {
        $slug = $base . '-copy-' . bin2hex(random_bytes(6));
    } while (productQuery($conn, 'SELECT id FROM product WHERE slug = ?', 's', $slug)->fetch_assoc());

    $columns = 'category_id, brand_id, name, slug, type, description, material, weight, dimension, status, created_by, created_at';
    $values = '?, ?, ?, ?, ?, ?, ?, ?, ?, 2, ?, NOW()';
    $types = 'sssssssssi';
    $args = [
        $source['category_id'], $source['brand_id'], $name, $slug, $source['type'],
        $source['description'], $source['material'], $source['weight'],
        $source['dimension'], $user
    ];
    // Preserve the optional catalog title when the column exists.
    if (array_key_exists('one_line_title', $source)) {
        $columns .= ', one_line_title';
        $values .= ', ?';
        $types .= 's';
        $args[] = $source['one_line_title'];
    }
    productQuery($conn, "INSERT INTO product ($columns) VALUES ($values)", $types, ...$args);
    $cloneId = (string) $conn->insert_id;

    // Copy each physical image instead of sharing filenames with the original.
    $dir = __DIR__ . '/image/products/';
    foreach ($images as $index => $image) {
        $filename = (string) $image['image'];
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($filename === '' || basename($filename) !== $filename ||
            !in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ||
            !is_file($dir . $filename) || is_link($dir . $filename)) {
            throw new InvalidArgumentException('Cannot clone: a source product image is missing or invalid.');
        }
        $input = @fopen($dir . $filename, 'rb');
        if ($input === false) {
            throw new RuntimeException('Unable to read source product image');
        }
        $newName = bin2hex(random_bytes(16)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
        // Exclusive creation prevents overwriting an existing file.
        $output = @fopen($dir . $newName, 'xb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException('Unable to create cloned product image');
        }
        $newFiles[] = $newName;
        try {
            $stat = fstat($input);
            $bytes = stream_copy_to_stream($input, $output);
            if ($stat === false || $bytes === false || $bytes !== $stat['size'] || $bytes === 0 || !fflush($output)) {
                throw new RuntimeException('Unable to copy product image');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
        // productImages() orders the original primary image first.
        productQuery($conn,
            'INSERT INTO product_images (product_id, image, is_primary) VALUES (?, ?, ?)',
            'ssi', $cloneId, $newName, (int) ($index === 0));
    }

    // Clone all variants, retaining prices and combinations, not physical stock.
    $variants = productQuery($conn,
        'SELECT id, sku, combination_key, price, sale_price, status
         FROM product_variants WHERE product_id = ? ORDER BY id FOR SHARE',
        's', $sourceId)->fetch_all(MYSQLI_ASSOC);

    foreach ($variants as $variant) {
        do {
            $suffix = '-COPY-' . bin2hex(random_bytes(6));
            $sku = mb_substr($variant['sku'], 0, 100 - strlen($suffix), 'UTF-8') . $suffix;
        } while (productQuery($conn, 'SELECT id FROM product_variants WHERE sku = ?', 's', $sku)->fetch_assoc());

        productQuery($conn,
            'INSERT INTO product_variants
                (product_id, sku, combination_key, price, sale_price, stock, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, NOW(), NOW())',
            'sssssi', $cloneId, $sku, $variant['combination_key'],
            $variant['price'], $variant['sale_price'], (int) $variant['status']);
        $newVariantId = (string) $conn->insert_id;

        // Reuse the existing attribute definitions, but create new mapping rows.
        productQuery($conn,
            'INSERT INTO variant_attribute_values (variant_id, attribute_id, attribute_value_id)
             SELECT ?, attribute_id, attribute_value_id
             FROM variant_attribute_values WHERE variant_id = ?',
            'ss', $newVariantId, (string) $variant['id']);
    }

    return $cloneId;
}

/**
 * Validate uploaded product images.
 */
function productUploads()
{
    $files = $_FILES['productImages'] ?? null;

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

/*
|--------------------------------------------------------------------------
| Initialize Transaction Variables
|--------------------------------------------------------------------------
*/

$transaction = false;
$newFiles = $oldFiles = [];

try {

    /*
    |--------------------------------------------------------------------------
    | Authentication and Database Connection
    |--------------------------------------------------------------------------
    */

    if (empty($_SESSION['login_id'])) {
        productResponse(
            'error',
            'Login required',
            null,
            401
        );
    }

    require_once __DIR__ . '/connection.php';

    $conn->set_charset('utf8mb4');

    $method = $_SERVER['REQUEST_METHOD'];

    $action = $method === 'POST'
        ? ($_POST['productAction'] ?? '')
        : ($_GET['action'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | Category Base Query
    |--------------------------------------------------------------------------
    */

    $categorySql = '
        SELECT
            c.id,
            c.name,
            c.status,
            c.parent_id,
            p.name AS parent_name
        FROM product_categories c
        LEFT JOIN product_categories p
            ON p.id = c.parent_id
    ';

    /*
    |--------------------------------------------------------------------------
    | GET Request - Add, View and Edit Product
    |--------------------------------------------------------------------------
    */

    if ($method === 'GET') {

        /*
        | Load categories for add product
        */

        if ($action === 'add') {
            $categories = $conn->query(
                $categorySql . ' WHERE c.status = 1 ORDER BY c.name'
            )->fetch_all(MYSQLI_ASSOC);
            $brands = $conn->query(
                'SELECT CAST(id AS CHAR) AS id, name, status FROM brands
                 WHERE status = 1 ORDER BY sort_order, name, id'
            )->fetch_all(MYSQLI_ASSOC);
            productResponse('success', 'Categories and brands loaded', compact('categories', 'brands'));
        }

        /*
        | Validate GET action
        */

        if (!in_array($action, ['view', 'edit'], true)) {
            productResponse(
                'error',
                'Invalid action',
                null,
                400
            );
        }

        $id = productId($_GET['id'] ?? '');

        /*
        | Get product details
        */

        /*$product = productQuery(
            $conn,
            'SELECT
                p.*,
                (
                    SELECT GROUP_CONCAT(
                        c.name
                        ORDER BY c.id
                        SEPARATOR ", "
                    )
                    FROM product_categories c
                    WHERE FIND_IN_SET(c.id, p.category_id)
                ) AS category_names
             FROM product p
             WHERE p.id = ?',
            's',
            $id
        )->fetch_assoc();*/

        $product = productQuery(
                    $conn,
                    'SELECT
                        p.*,
                        b.name AS brand_name,
                        (
                            SELECT GROUP_CONCAT(
                                c.name
                                ORDER BY c.id
                                SEPARATOR ", "
                            )
                            FROM product_categories AS c
                            WHERE FIND_IN_SET(c.id, p.category_id)
                        ) AS category_names,

                        pv.variant_ids,
                        pv.sku,
                        pv.combination_key,
                        pv.price,
                        pv.sale_price,
                        pv.stock,
                        pv.variant_status,
                        pv.attribute_details

                    FROM product AS p
                    LEFT JOIN brands AS b ON b.id = p.brand_id

                    LEFT JOIN (
                        SELECT
                            v.product_id,

                            GROUP_CONCAT(
                                v.id ORDER BY v.id DESC
                            ) AS variant_ids,

                            GROUP_CONCAT(
                                v.sku ORDER BY v.id DESC
                            ) AS sku,

                            GROUP_CONCAT(
                                COALESCE(v.combination_key, "")
                                ORDER BY v.id DESC
                            ) AS combination_key,

                            GROUP_CONCAT(
                                v.price ORDER BY v.id DESC
                            ) AS price,

                            GROUP_CONCAT(
                                COALESCE(v.sale_price, "NULL")
                                ORDER BY v.id DESC
                            ) AS sale_price,

                            GROUP_CONCAT(
                                v.stock ORDER BY v.id DESC
                            ) AS stock,

                            GROUP_CONCAT(
                                v.status ORDER BY v.id DESC
                            ) AS variant_status,

                            GROUP_CONCAT(
                                COALESCE(va.attribute_details, "")
                                ORDER BY v.id DESC
                                SEPARATOR " | "
                            ) AS attribute_details

                        FROM product_variants AS v

                        LEFT JOIN (
                            SELECT
                                vav.variant_id,

                                GROUP_CONCAT(
                                    CONCAT(a.name, ": ", av.value)
                                    ORDER BY a.id
                                    SEPARATOR ", "
                                ) AS attribute_details

                            FROM variant_attribute_values AS vav

                            INNER JOIN attributes AS a
                                ON a.id = vav.attribute_id

                            INNER JOIN attribute_values AS av
                                ON av.id = vav.attribute_value_id
                                AND av.attribute_id = vav.attribute_id

                            GROUP BY vav.variant_id

                        ) AS va
                            ON va.variant_id = v.id

                        GROUP BY v.product_id

                    ) AS pv
                        ON pv.product_id = p.id

                    WHERE p.id = ?',

                    's',
                    $id

                )->fetch_assoc();

        if (!$product) {
            productResponse(
                'error',
                'Product not found',
                null,
                404
            );
        }

        /*
        | Get product categories
        */

        $categories = productQuery(
            $conn,
            $categorySql . '
                WHERE c.status = 1
                    OR FIND_IN_SET(c.id, ?)
                ORDER BY c.name',
            's',
            $product['category_id']
        )->fetch_all(MYSQLI_ASSOC);

        /*
        | Get product images
        */

        // Include the currently assigned brand even if it has become inactive.
        $brands = productQuery($conn,
            'SELECT CAST(id AS CHAR) AS id, name, status FROM brands
             WHERE status = 1 OR id = ? ORDER BY sort_order, name, id',
            's', $product['brand_id']
        )->fetch_all(MYSQLI_ASSOC);
        $product['brand_id'] = $product['brand_id'] === null ? null : (string) $product['brand_id'];
        $images = productImages($conn, $id);

        productResponse(
            'success',
            'Product loaded',
            compact('product', 'categories', 'brands', 'images')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate POST Request
    |--------------------------------------------------------------------------
    */

    if ($method !== 'POST') {
        productResponse(
            'error',
            'Method not allowed',
            null,
            405
        );
    }

    /*
    | Validate CSRF token
    */

    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        empty($_SESSION['product_csrf']) ||
        !hash_equals(
            $_SESSION['product_csrf'],
            $_POST['csrf_token']
        )
    ) {
        productResponse(
            'error',
            'Invalid security token. Reload the page.',
            null,
            403
        );
    }

    /*
    | Validate product action
    */

    if (!in_array($action, ['create', 'update', 'delete', 'clone'], true)) {
        throw new InvalidArgumentException('Invalid action');
    }

    /*
    |--------------------------------------------------------------------------
    | Begin Database Transaction
    |--------------------------------------------------------------------------
    */

    $conn->begin_transaction();

    $transaction = true;

    $id = $action === 'create'
        ? '0'
        : productId($_POST['productId'] ?? '');

    /*
    | Get existing product
    */

    $existing = $id === '0'
        ? null
        : productQuery(
            $conn,
            'SELECT *
             FROM product
             WHERE id = ?
             FOR UPDATE',
            's',
            $id
        )->fetch_assoc();

    if ($id !== '0' && !$existing) {
        throw new InvalidArgumentException('Product not found');
    }

    $images = $existing
        ? productImages($conn, $id)
        : [];

    /*
    |--------------------------------------------------------------------------
    | Delete Product
    |--------------------------------------------------------------------------
    */

    if ($action === 'clone') {

        $id = productClone($conn, $existing, $images, (int) $_SESSION['login_id'], $newFiles);

    } elseif ($action === 'delete') {

        // Delete product image records.
        productQuery(
            $conn,
            'DELETE FROM product_images
             WHERE product_id = ?',
            's',
            $id
        );

        // Delete product record.
        productQuery(
            $conn,
            'DELETE FROM product
             WHERE id = ?',
            's',
            $id
        );

        // Collect image filenames for removal after commit.
        $oldFiles = array_column($images, 'image');

    } else {

        /*
        |--------------------------------------------------------------------------
        | Create / Update Product - Field Validation
        |--------------------------------------------------------------------------
        */

        $fields = [
            'Name'      => [3, 100],
            'Slug'      => [3, 30],
            'Type'      => [3, 30],
            'Material'  => [3, 30],
            'Weight'    => [1, 5],
            'Dimension' => [2, 5],
            'Desc'      => [10, 5000]
        ];

        $v = [];

        foreach ($fields as $key => [$min, $max]) {

            $raw = $_POST['product' . $key] ?? '';

            if (!is_string($raw)) {
                throw new InvalidArgumentException(
                    'Invalid ' . $key
                );
            }

            $v[$key] = trim($raw);

            $len = mb_strlen($v[$key]);

            if ($len < $min || $len > $max) {
                throw new InvalidArgumentException(
                    $key . ' must contain ' .
                    $min . '–' . $max . ' characters'
                );
            }
        }

        /*
        | Validate product slug
        */

        if (
            !preg_match(
                '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                $v['Slug']
            )
        ) {
            throw new InvalidArgumentException('Invalid slug');
        }

        /*
        | Validate product weight
        */

        if (
            !is_numeric($v['Weight']) ||
            (float) $v['Weight'] <= 0
        ) {
            throw new InvalidArgumentException(
                'Weight must be positive'
            );
        }

        /*
        | Validate product status
        */

        $status = $_POST['productStatus'] ?? '';

        if (!in_array($status, ['1', '2'], true)) {
            throw new InvalidArgumentException('Invalid status');
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Product Categories
        |--------------------------------------------------------------------------
        */

        // Validate the brand on the server, inside the product transaction.
        $brandId = $_POST['productBrand'] ?? '';
        if (!is_string($brandId) || !preg_match('/^[1-9][0-9]{0,19}$/D', $brandId)
            || (strlen($brandId) === 20 && strcmp($brandId, '18446744073709551615') > 0)) {
            throw new InvalidArgumentException('Please select a valid brand');
        }
        $brand = productQuery($conn,
            'SELECT status FROM brands WHERE id = ? FOR SHARE', 's', $brandId
        )->fetch_assoc();
        if (!$brand || ((int) $brand['status'] !== 1
            && $brandId !== (string) ($existing['brand_id'] ?? ''))) {
            throw new InvalidArgumentException('Invalid or inactive brand');
        }

        $selected = $_POST['productCategory'] ?? [];

        if (!is_array($selected) || !$selected) {
            throw new InvalidArgumentException(
                'Select at least one category'
            );
        }

        $selected = array_unique(
            array_map('productId', $selected)
        );

        $previous = explode(
            ',',
            $existing['category_id'] ?? ''
        );

        foreach ($selected as $cat) {

            $row = productQuery(
                $conn,
                'SELECT status
                 FROM product_categories
                 WHERE id = ?
                 FOR SHARE',
                's',
                $cat
            )->fetch_assoc();

            if (
                !$row ||
                (
                    (int) $row['status'] !== 1 &&
                    !in_array($cat, $previous, true)
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid or inactive category'
                );
            }
        }

        $csv = implode(',', $selected);

        if (strlen($csv) > 100) {
            throw new InvalidArgumentException(
                'Too many selected categories'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Check Duplicate Product Slug
        |--------------------------------------------------------------------------
        */

        if (
            productQuery(
                $conn,
                'SELECT id
                 FROM product
                 WHERE slug = ?
                    AND id <> ?',
                'ss',
                $v['Slug'],
                $id
            )->fetch_assoc()
        ) {
            throw new InvalidArgumentException(
                'Product slug already exists'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Prepare Product Data
        |--------------------------------------------------------------------------
        */

        $uploads = productUploads();

        $user = (int) $_SESSION['login_id'];

        $args = [
            $csv,
            $brandId,
            $v['Name'],
            $v['Slug'],
            $v['Type'],
            $v['Desc'],
            $v['Material'],
            $v['Weight'],
            $v['Dimension'],
            (int) $status,
            $user
        ];

        /*
        |--------------------------------------------------------------------------
        | Create Product
        |--------------------------------------------------------------------------
        */

        if ($action === 'create') {

            productQuery(
                $conn,
                'INSERT INTO product (
                    category_id,
                    brand_id,
                    name,
                    slug,
                    type,
                    description,
                    material,
                    weight,
                    dimension,
                    status,
                    created_by,
                    created_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                )',
                'sssssssssii',
                ...$args
            );

            $id = (string) $conn->insert_id;

        } else {

            /*
            |--------------------------------------------------------------------------
            | Update Product
            |--------------------------------------------------------------------------
            */

            $args[] = $id;

            productQuery(
                $conn,
                'UPDATE product
                 SET
                    category_id = ?,
                    brand_id = ?,
                    name = ?,
                    slug = ?,
                    type = ?,
                    description = ?,
                    material = ?,
                    weight = ?,
                    dimension = ?,
                    status = ?,
                    updated_by = ?,
                    updated_at = NOW()
                 WHERE id = ?',
                'sssssssssiis',
                ...$args
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Product Image and Primary Image Management
        |--------------------------------------------------------------------------
        */

        $primary = $_POST['primaryImageId'] ?? '';

        /*
        | Upload new product images
        */

        if ($uploads) {

            $index = productId($primary);

            if ((int) $index > count($uploads)) {
                throw new InvalidArgumentException(
                    'Select a valid primary image'
                );
            }

            $dir = __DIR__ . '/image/products/';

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
            | Delete existing product image records
            */

            productQuery(
                $conn,
                'DELETE FROM product_images
                 WHERE product_id = ?',
                's',
                $id
            );

            $oldFiles = array_column($images, 'image');

            /*
            | Upload and insert new product images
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

                productQuery(
                    $conn,
                    'INSERT INTO product_images (
                        product_id,
                        image,
                        is_primary
                    ) VALUES (?, ?, ?)',
                    'ssi',
                    $id,
                    $file['name'],
                    (int) ($i + 1 === (int) $index)
                );
            }

        } elseif ($images) {

            /*
            | Update primary image without new uploads
            */

            $primary = productId($primary);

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

            productQuery(
                $conn,
                'UPDATE product_images
                 SET is_primary = CASE
                    WHEN id = ? THEN 1
                    ELSE 0
                 END
                 WHERE product_id = ?',
                'ss',
                $primary,
                $id
            );

        } elseif ($action === 'create') {

            throw new InvalidArgumentException(
                'Select at least one product image'
            );
        }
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

    productRemoveFiles($oldFiles);

    /*
    |--------------------------------------------------------------------------
    | Return Success Response
    |--------------------------------------------------------------------------
    */

    productResponse(
        'success',
        [
            'create' => 'Product created successfully',
            'update' => 'Product updated successfully',
            'delete' => 'Product deleted successfully',
            'clone'  => 'Product cloned successfully'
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

        productRemoveFiles($newFiles);
    }

    /*
    | Handle validation errors
    */

    if ($e instanceof InvalidArgumentException) {
        productResponse(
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
        productResponse(
            'error',
            'Duplicate product slug or value',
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
        productResponse(
            'error',
            'Product has dependent records and cannot be deleted',
            null,
            409
        );
    }

    /*
    | Log unexpected errors
    */

    error_log($e->getMessage());

    productResponse(
        'error',
        'Unable to complete product operation',
        null,
        500
    );
}

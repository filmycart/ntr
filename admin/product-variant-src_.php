<?php
header('Content-Type: application/json; charset=utf-8');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Return JSON response.
 */
function variantResponse($status, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode(
        compact('status', 'message', 'data'),
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * Validate user session.
 */
if (empty($_SESSION['login_id'])) {
    variantResponse('error', 'Login required', null, 401);
}

/**
 * Get and validate POST input.
 */
function variantInput($key)
{
    $value = $_POST[$key] ?? '';

    if (!is_string($value)) {
        throw new DomainException('Invalid input');
    }

    return trim($value);
}

/**
 * Validate monetary values.
 */
function variantMoney($value)
{
    return preg_match(
        '/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',
        $value
    );
}

$transaction = false;

try {
    require_once __DIR__ . '/connection.php';

    /*
    |--------------------------------------------------------------------------
    | Request Method and Action
    |--------------------------------------------------------------------------
    */

    $method = $_SERVER['REQUEST_METHOD'];

    $action = $method === 'POST'
        ? ($_POST['variantAction'] ?? '')
        : ($_GET['action'] ?? '');

    $id = filter_var(
        $method === 'POST'
            ? ($_POST['vId'] ?? '')
            : ($_GET['id'] ?? ''),
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | GET Request - Add, Edit and View
    |--------------------------------------------------------------------------
    */

    if (
        $method === 'GET' &&
        in_array($action, ['add', 'edit', 'view'], true)
    ) {
        // Fetch products
        $products = $conn->query(
            "SELECT
                id,
                name,
                status
            FROM product
            ORDER BY name"
        )->fetch_all(MYSQLI_ASSOC);

        $variant = null;

        // Fetch variant details for edit and view
        if ($action !== 'add') {
            if (!$id) {
                variantResponse(
                    'error',
                    'Invalid variant ID',
                    null,
                    400
                );
            }

            $stmt = $conn->prepare(
                "SELECT
                    v.*,
                    p.name AS product_name
                FROM product_variants AS v
                JOIN product AS p
                    ON p.id = v.product_id
                WHERE v.id = ?"
            );

            $stmt->bind_param('i', $id);
            $stmt->execute();

            $variant = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$variant) {
                variantResponse(
                    'error',
                    'Variant not found',
                    null,
                    404
                );
            }
        }

        variantResponse(
            'success',
            'Data fetched successfully',
            compact('variant', 'products')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate POST Request
    |--------------------------------------------------------------------------
    */

    if (
        $method !== 'POST' ||
        !in_array($action, ['create', 'update', 'delete'], true)
    ) {
        variantResponse(
            'error',
            'Invalid request',
            null,
            405
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CSRF Token Validation
    |--------------------------------------------------------------------------
    */

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        empty($_SESSION['variant_csrf']) ||
        !hash_equals($_SESSION['variant_csrf'], $token)
    ) {
        variantResponse(
            'error',
            'Invalid security token',
            null,
            403
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Variant ID
    |--------------------------------------------------------------------------
    */

    if ($action !== 'create' && !$id) {
        variantResponse(
            'error',
            'Invalid variant ID',
            null,
            400
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Begin Database Transaction
    |--------------------------------------------------------------------------
    */

    $conn->begin_transaction();

    $transaction = true;

    /*
    |--------------------------------------------------------------------------
    | Check Existing Variant
    |--------------------------------------------------------------------------
    */

    if ($action !== 'create') {
        $stmt = $conn->prepare(
            "SELECT id
            FROM product_variants
            WHERE id = ?
            FOR UPDATE"
        );

        $stmt->bind_param('i', $id);
        $stmt->execute();

        $exists = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$exists) {
            throw new DomainException('Variant not found');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Delete Product Variant
    |--------------------------------------------------------------------------
    */

    if ($action === 'delete') {
        $stmt = $conn->prepare(
            "DELETE FROM product_variants
            WHERE id = ?"
        );

        $stmt->bind_param('i', $id);
    } else {

        /*
        |--------------------------------------------------------------------------
        | Create / Update Product Variant - Input Data
        |--------------------------------------------------------------------------
        */

        $product = filter_var(
            variantInput('variantProduct'),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        $sku = variantInput('variantSku');
        $key = variantInput('variantCombination');
        $price = variantInput('variantPrice');
        $sale = variantInput('variantSalePrice');

        $stock = filter_var(
            variantInput('variantStock'),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                    'max_range' => 4294967295
                ]
            ]
        );

        $status = variantInput('variantStatus');

        /*
        |--------------------------------------------------------------------------
        | Validate Product, SKU and Combination Key
        |--------------------------------------------------------------------------
        */

        if (
            !$product ||
            $sku === '' ||
            mb_strlen($sku) > 100 ||
            $key === '' ||
            mb_strlen($key) > 500
        ) {
            throw new DomainException(
                'Enter a valid product, SKU and combination key'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Price and Sale Price
        |--------------------------------------------------------------------------
        */

        if (
            !variantMoney($price) ||
            (
                $sale !== '' &&
                (
                    !variantMoney($sale) ||
                    (float) $sale > (float) $price
                )
            )
        ) {
            throw new DomainException(
                'Enter valid prices; sale price cannot exceed price'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Stock and Status
        |--------------------------------------------------------------------------
        */

        if (
            $stock === false ||
            !in_array($status, ['1', '2'], true)
        ) {
            throw new DomainException('Invalid stock or status');
        }

        $sale = $sale === '' ? null : $sale;

        $status = (int) $status;

        /*
        |--------------------------------------------------------------------------
        | Check Product Exists
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare(
            "SELECT id
            FROM product
            WHERE id = ?
            FOR SHARE"
        );

        $stmt->bind_param('i', $product);
        $stmt->execute();

        $exists = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$exists) {
            throw new DomainException('Product not found');
        }

        /*
        |--------------------------------------------------------------------------
        | Create Product Variant
        |--------------------------------------------------------------------------
        */

        if ($action === 'create') {
            $stmt = $conn->prepare(
                "INSERT INTO product_variants (
                    product_id,
                    sku,
                    combination_key,
                    price,
                    sale_price,
                    stock,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                'issssii',
                $product,
                $sku,
                $key,
                $price,
                $sale,
                $stock,
                $status
            );
        } else {

            /*
            |--------------------------------------------------------------------------
            | Update Product Variant
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare(
                "UPDATE product_variants
                SET
                    product_id = ?,
                    sku = ?,
                    combination_key = ?,
                    price = ?,
                    sale_price = ?,
                    stock = ?,
                    status = ?
                WHERE id = ?"
            );

            $stmt->bind_param(
                'issssiii',
                $product,
                $sku,
                $key,
                $price,
                $sale,
                $stock,
                $status,
                $id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Execute Query and Commit Transaction
    |--------------------------------------------------------------------------
    */

    $stmt->execute();
    $stmt->close();

    $conn->commit();

    $transaction = false;

    /*
    |--------------------------------------------------------------------------
    | Success Response
    |--------------------------------------------------------------------------
    */

    variantResponse(
        'success',
        'Variant ' . [
            'create' => 'created',
            'update' => 'updated',
            'delete' => 'deleted'
        ][$action] . ' successfully'
    );

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | Rollback Database Transaction
    |--------------------------------------------------------------------------
    */

    if ($transaction) {
        $conn->rollback();
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Exception
    |--------------------------------------------------------------------------
    */

    if ($e instanceof DomainException) {
        variantResponse(
            'error',
            $e->getMessage(),
            null,
            422
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MySQL Exception Handling
    |--------------------------------------------------------------------------
    */

    if ($e instanceof mysqli_sql_exception) {

        // Duplicate SKU or combination key
        if ($e->getCode() === 1062) {
            variantResponse(
                'error',
                'SKU or product combination already exists',
                null,
                409
            );
        }

        // Foreign key constraint violation
        if (in_array($e->getCode(), [1451, 1452], true)) {
            variantResponse(
                'error',
                'Variant or product has conflicting related records',
                null,
                409
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Log Exception and Return Error Response
    |--------------------------------------------------------------------------
    */

    error_log($e->getMessage());

    variantResponse(
        'error',
        'Unable to process variant request',
        null,
        500
    );
}
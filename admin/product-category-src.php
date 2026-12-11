<?php
    header('Content-Type: application/json; charset=utf-8');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    
    require_once __DIR__ . '/connection.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    /**
     * Return JSON response.
     */
    function categoryResponse($status, $message, $data = null, $code = 200) {
        http_response_code($code);
        echo json_encode(
            compact('status', 'message', 'data'),
            JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate User Session
    |--------------------------------------------------------------------------
    */

    $user = (int) ($_SESSION['login_id'] ?? 0);
    if (!$user) {
        categoryResponse('error', 'Login required', null, 401);
    }

    /*
    |--------------------------------------------------------------------------
    | Request Method, Action and Category ID
    |--------------------------------------------------------------------------
    */

    $method = $_SERVER['REQUEST_METHOD'];

    $action = $method === 'POST'
        ? ($_POST['categoryAction'] ?? '')
        : ($_GET['action'] ?? '');

    $id = filter_var(
        $method === 'POST'
            ? ($_POST['categoryId'] ?? '')
            : ($_GET['id'] ?? ''),
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );

    $transaction = false;

    try {
        /*
        |--------------------------------------------------------------------------
        | GET: Add, Edit and View Category
        |--------------------------------------------------------------------------
        */
        if (
            $method === 'GET' &&
            in_array($action, ['add', 'edit', 'view'], true)
        ) {
            $rows = $conn->query(
                "SELECT
                    id,
                    parent_id,
                    name,
                    slug,
                    status
                 FROM product_categories
                 ORDER BY name"
            )->fetch_all(MYSQLI_ASSOC);

            $category = null;
            if ($action !== 'add') {
                if (!$id) {
                    categoryResponse(
                        'error',
                        'Invalid category ID',
                        null,
                        400
                    );
                }

                $stmt = $conn->prepare(
                    "SELECT
                        c.*,
                        p.name AS parent_name
                     FROM product_categories AS c
                     LEFT JOIN product_categories AS p
                        ON p.id = c.parent_id
                     WHERE c.id = ?"
                );

                $stmt->bind_param('i', $id);
                $stmt->execute();

                $category = $stmt->get_result()->fetch_assoc();

                $stmt->close();

                if (!$category) {
                    categoryResponse(
                        'error',
                        'Category not found',
                        null,
                        404
                    );
                }
            }

            categoryResponse(
                'success',
                'Categories fetched successfully',
                [
                    'category'   => $category,
                    'categories' => $rows
                ]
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
            categoryResponse(
                'error',
                'Invalid request',
                null,
                405
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validate CSRF Token
        |--------------------------------------------------------------------------
        */

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            empty($_SESSION['category_csrf']) ||
            !hash_equals($_SESSION['category_csrf'], $token)
        ) {
            categoryResponse(
                'error',
                'Invalid security token',
                null,
                403
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Category ID
        |--------------------------------------------------------------------------
        */

        if ($action !== 'create' && !$id) {
            categoryResponse(
                'error',
                'Invalid category ID',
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
         * Serialize category hierarchy changes and validate
         * against current rows.
         */

        $rows = $conn->query(
            "SELECT
                id,
                parent_id
             FROM product_categories
             ORDER BY id
             FOR UPDATE"
        )->fetch_all(MYSQLI_ASSOC);

        $parents = [];
        foreach ($rows as $row) {
            $parents[(int) $row['id']] = $row['parent_id'];
        }

        if (
            $action !== 'create' &&
            !array_key_exists($id, $parents)
        ) {
            throw new DomainException('Category not found');
        }

        /*
        |--------------------------------------------------------------------------
        | Delete Category
        |--------------------------------------------------------------------------
        */

        if ($action === 'delete') {
            /*
             * Check whether the category is assigned to products.
             * Existing product module stores comma-separated category IDs.
             */

            $stmt = $conn->prepare(
                "SELECT id
                 FROM product
                 WHERE FIND_IN_SET(?, category_id) > 0
                 LIMIT 1"
            );

            $stmt->bind_param('i', $id);
            $stmt->execute();

            $used = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($used) {
                throw new DomainException(
                    'Category is assigned to products. '
                    . 'Remove those assignments first.'
                );
            }

            /*
             * Check whether the category has child categories.
            */

            foreach ($parents as $parent) {
                if ($parent !== null && (int) $parent === $id) {
                    throw new DomainException(
                        'Move or delete child categories first.'
                    );
                }
            }

            $stmt = $conn->prepare(
                "DELETE FROM product_categories
                 WHERE id = ?"
            );

            $stmt->bind_param('i', $id);

        } else {
            /*
            |--------------------------------------------------------------------------
            | Create and Update Category
            |--------------------------------------------------------------------------
            */

            $name = trim((string) ($_POST['categoryName'] ?? ''));
            $slug = trim((string) ($_POST['categorySlug'] ?? ''));
            $status = (string) ($_POST['categoryStatus'] ?? '');

            $rawParent = $_POST['categoryParent'] ?? '';

            $parent = $rawParent === ''
                ? null
                : filter_var(
                    $rawParent,
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 1
                        ]
                    ]
                );

            /*
            |--------------------------------------------------------------------------
            | Validate Category Fields
            |--------------------------------------------------------------------------
            */
            if (
                mb_strlen($name) < 1 ||
                mb_strlen($name) > 150 ||
                strlen($slug) > 150 ||
                !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) ||
                !in_array($status, ['1', '2'], true)
            ) {
                throw new DomainException(
                    'Enter a valid name, slug and status.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Parent Category
            |--------------------------------------------------------------------------
            */

            if (
                $parent === false ||
                (
                    $parent !== null &&
                    !array_key_exists($parent, $parents)
                )
            ) {
                throw new DomainException('Invalid parent category');
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent Circular Category Hierarchy
            |--------------------------------------------------------------------------
            */

            $seen = [];
            $cursor = $parent;

            while ($cursor !== null) {

                $cursor = (int) $cursor;

                if (
                    ($action === 'update' && $cursor === $id) ||
                    isset($seen[$cursor])
                ) {
                    throw new DomainException(
                        'Circular parent category is not allowed'
                    );
                }

                $seen[$cursor] = true;

                $cursor = $parents[$cursor] ?? null;
            }

            $status = (int) $status;

            /*
            |--------------------------------------------------------------------------
            | Insert Category
            |--------------------------------------------------------------------------
            */
            if ($action === 'create') {
                $stmt = $conn->prepare(
                    "INSERT INTO product_categories (
                        parent_id,
                        name,
                        slug,
                        status,
                        created_by,
                        created_at
                     ) VALUES (?, ?, ?, ?, ?, NOW())"
                );

                $stmt->bind_param(
                    'issii',
                    $parent,
                    $name,
                    $slug,
                    $status,
                    $user
                );
            } else {
                /*
                |--------------------------------------------------------------------------
                | Update Category
                |--------------------------------------------------------------------------
                */
                $stmt = $conn->prepare(
                    "UPDATE product_categories
                     SET
                        parent_id = ?,
                        name = ?,
                        slug = ?,
                        status = ?,
                        updated_by = ?,
                        updated_at = NOW(),
                        created_at = created_at
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'issiii',
                    $parent,
                    $name,
                    $slug,
                    $status,
                    $user,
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
        $messages = [
            'create' => 'created',
            'update' => 'updated',
            'delete' => 'deleted'
        ];

        categoryResponse(
            'success',
            'Category ' . $messages[$action] . ' successfully'
        );

    } catch (DomainException $e) {
        /*
        |--------------------------------------------------------------------------
        | Handle Business Validation Errors
        |--------------------------------------------------------------------------
        */

        if ($transaction) {
            $conn->rollback();
        }

        categoryResponse(
            'error',
            $e->getMessage(),
            null,
            422
        );
    } catch (Throwable $e) {
        /*
        |--------------------------------------------------------------------------
        | Handle Database and Application Errors
        |--------------------------------------------------------------------------
        */

        if ($transaction) {
            $conn->rollback();
        }

        if (
            $e instanceof mysqli_sql_exception &&
            $e->getCode() === 1062
        ) {
            categoryResponse(
                'error',
                'Category slug already exists',
                null,
                409
            );
        }

        error_log($e->getMessage());
        categoryResponse(
            'error',
            'Unable to process category request',
            null,
            500
        );
    }

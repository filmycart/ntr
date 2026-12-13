<?php
    if (empty($_SESSION['login_id'])) {
        http_response_code(403);
        exit;
    }

    $_SESSION['commerce_csrf'] ??= bin2hex(random_bytes(32));

    function ce($v) {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    function commerceRows($conn, $sql) {
        return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    $error = '';

    try {

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            if (!hash_equals(
                $_SESSION['commerce_csrf'],
                (string) ($_POST['csrf'] ?? '')
            )) {
                throw new DomainException('Invalid CSRF token');
            }

            /*
            |--------------------------------------------------------------------------
            | Coupon Management
            |--------------------------------------------------------------------------
            */

            if ($pgUrl === 'coupons') {

                $id = filter_var(
                    $_POST['id'] ?? 0,
                    FILTER_VALIDATE_INT
                );

                $code   = strtoupper(trim($_POST['code'] ?? ''));
                $type   = $_POST['discount_type'] ?? '';
                $value  = $_POST['discount_value'] ?? '';
                $min    = $_POST['min_order'] ?? '';
                $expiry = $_POST['expires_on'] ?? '';
                $active = isset($_POST['active']) ? 1 : 0;

                // Validate coupon details
                if (
                    $id === false ||
                    $id < 0 ||
                    !preg_match('/^[A-Z0-9_-]{3,40}$/D', $code) ||
                    !in_array($type, ['fixed', 'percent'], true) ||
                    !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $value) ||
                    (float) $value <= 0 ||
                    ($type === 'percent' && (float) $value > 100) ||
                    !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $min)
                ) {
                    throw new DomainException('Invalid coupon details');
                }

                // Validate expiry date
                if ($expiry !== '') {

                    $dt = DateTime::createFromFormat(
                        '!Y-m-d',
                        $expiry
                    );

                    if (!$dt || $dt->format('Y-m-d') !== $expiry) {
                        throw new DomainException('Invalid expiry');
                    }
                }

                $expiry = $expiry ?: null;

                // Update existing coupon
                if ($id) {

                    $st = $conn->prepare(
                        'UPDATE commerce_coupons
                         SET
                             code = ?,
                             discount_type = ?,
                             discount_value = ?,
                             min_order = ?,
                             expires_on = ?,
                             active = ?
                         WHERE id = ?'
                    );

                    $st->bind_param(
                        'sssssii',
                        $code,
                        $type,
                        $value,
                        $min,
                        $expiry,
                        $active,
                        $id
                    );

                } else {

                    // Create new coupon
                    $st = $conn->prepare(
                        'INSERT INTO commerce_coupons (
                            code,
                            discount_type,
                            discount_value,
                            min_order,
                            expires_on,
                            active
                        ) VALUES (?, ?, ?, ?, ?, ?)'
                    );

                    $st->bind_param(
                        'sssssi',
                        $code,
                        $type,
                        $value,
                        $min,
                        $expiry,
                        $active
                    );
                }

                $st->execute();

            /*
            |--------------------------------------------------------------------------
            | Payment Gateway Settings
            |--------------------------------------------------------------------------
            */

                } elseif ($pgUrl === 'payment-settings') {

                    $provider = $_POST['provider'] ?? '';
                    $mode     = $_POST['mode'] ?? '';
                    $enabled  = isset($_POST['enabled']) ? 1 : 0;

                    // Validate payment gateway
                    if (
                        !in_array($provider, ['razorpay', 'cod'], true) ||
                        !in_array($mode, ['test', 'live'], true)
                    ) {
                        throw new DomainException('Invalid gateway');
                    }

                    $st = $conn->prepare(
                        'UPDATE commerce_gateways
                         SET
                             enabled = ?,
                             mode = ?
                         WHERE provider = ?'
                    );

                    $st->bind_param(
                        'iss',
                        $enabled,
                        $mode,
                        $provider
                    );

                    $st->execute();

                } else {

                    throw new DomainException('Unsupported action');
                }

                header('Location: admin.php?pg-url=' . $pgUrl);
                exit;
            }

            /*
            |--------------------------------------------------------------------------
            | Commerce Module Queries
            |--------------------------------------------------------------------------
            */

            $queries = [

                'coupons' => '
                    SELECT *
                    FROM commerce_coupons
                    ORDER BY id DESC
                ',

                'payment-settings' => '
                    SELECT *
                    FROM commerce_gateways
                ',

                'payment-transactions' => '
                    SELECT *
                    FROM commerce_payments
                    ORDER BY id DESC
                    LIMIT 500
                ',

                'low-stock' => '
                    SELECT
                        id,
                        name,
                        stock
                    FROM product
                    WHERE stock <= 10
                    ORDER BY stock ASC
                ',

                'sales-report' => '
                    SELECT
                        status,
                        COUNT(*) AS order_lines,
                        SUM(price * num_product) AS line_value
                    FROM `order`
                    GROUP BY status
                '
            ];

            $rows = commerceRows(
                $conn,
                $queries[$pgUrl]
            );

        } catch (Throwable $e) {

            $error = $e instanceof DomainException
                ? $e->getMessage()
                : 'Database operation failed. Check migration and server logs.';

            error_log($e->getMessage());

            $rows = [];
        }

        ?>

<!-- Main Content -->
<section class="content">

    <div class="container-fluid">

        <!-- Error Message -->
        <?php if ($error): ?>

            <div class="alert alert-danger">
                <?= ce($error) ?>
            </div>

        <?php endif; ?>


        <!-- Coupon Management -->
        <?php if ($pgUrl === 'coupons'): ?>

            <?php

            $edit = [
                'id'             => 0,
                'code'           => '',
                'discount_type'  => 'fixed',
                'discount_value' => '',
                'min_order'      => '0',
                'expires_on'     => '',
                'active'         => 1
            ];

            foreach ($rows as $r) {

                if ((string) $r['id'] === ($_GET['edit'] ?? '')) {
                    $edit = $r;
                }
            }

            ?>

            <div class="card">

                <div class="card-body">

                    <form method="post">

                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= ce($_SESSION['commerce_csrf']) ?>"
                        >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= ce($edit['id']) ?>"
                        >

                        <div class="form-row">

                            <?php

                            $fields = [
                                'code'           => 'Code',
                                'discount_value' => 'Discount value',
                                'min_order'      => 'Minimum order',
                                'expires_on'     => 'Expiry date'
                            ];

                            ?>

                            <?php foreach ($fields as $k => $label): ?>

                                <div class="form-group col-md-3">

                                    <label>
                                        <?= ce($label) ?>
                                    </label>

                                    <input
                                        class="form-control"
                                        name="<?= $k ?>"
                                        type="<?= $k === 'expires_on'
                                            ? 'date'
                                            : 'text' ?>"
                                        value="<?= ce($edit[$k]) ?>"
                                        <?= $k === 'expires_on'
                                            ? ''
                                            : 'required' ?>
                                    >

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <!-- Discount Type -->
                        <label>

                            Discount type

                            <select
                                name="discount_type"
                                class="form-control"
                            >

                                <?php foreach (['fixed', 'percent'] as $t): ?>

                                    <option
                                        <?= $edit['discount_type'] === $t
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= $t ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </label>

                        <!-- Coupon Status -->
                        <label class="ml-3">

                            <input
                                type="checkbox"
                                name="active"
                                <?= $edit['active'] ? 'checked' : '' ?>
                            >

                            Active

                        </label>

                        <!-- Form Actions -->
                        <button class="btn btn-primary ml-3">
                            Save coupon
                        </button>

                        <a href="admin.php?pg-url=coupons">
                            New coupon
                        </a>

                    </form>

                </div>

            </div>


        <!-- Payment Gateway Settings -->
        <?php elseif ($pgUrl === 'payment-settings'): ?>

            <div class="alert alert-info">

                Configuration only.
                Checkout is not connected to these settings.
                Keep gateway secrets in server environment variables.

            </div>

            <?php foreach ($rows as $r): ?>

                <div class="card">

                    <div class="card-body">

                        <form method="post">

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= ce($_SESSION['commerce_csrf']) ?>"
                            >

                            <input
                                type="hidden"
                                name="provider"
                                value="<?= ce($r['provider']) ?>"
                            >

                            <!-- Payment Provider -->
                            <strong>
                                <?= ce($r['provider']) ?>
                            </strong>

                            <!-- Gateway Mode -->
                            <select name="mode">

                                <?php foreach (['test', 'live'] as $m): ?>

                                    <option
                                        <?= $r['mode'] === $m
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= $m ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <!-- Gateway Status -->
                            <label>

                                <input
                                    type="checkbox"
                                    name="enabled"
                                    <?= $r['enabled'] ? 'checked' : '' ?>
                                >

                                Enabled

                            </label>

                            <button class="btn btn-primary">
                                Save
                            </button>

                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>


        <!-- Sales Report Information -->
        <?php if ($pgUrl === 'sales-report'): ?>

            <p>
                Order-line totals by status, not verified payment revenue.
            </p>

        <?php endif; ?>


        <!-- Payment Transaction Information -->
        <?php if ($pgUrl === 'payment-transactions'): ?>

            <p>
                Displays imported or verified transaction records.
                No automatic gateway synchronization is installed.
            </p>

        <?php endif; ?>


        <!-- Low Stock Information -->
        <?php if ($pgUrl === 'low-stock'): ?>

            <p>
                Products with 10 or fewer units.
            </p>

        <?php endif; ?>


        <!-- Commerce Data Table -->
        <div class="card">

            <div class="card-body table-responsive">

                <table class="table table-bordered table-striped">

                    <?php if ($rows): ?>

                        <!-- Table Header -->
                        <thead>

                            <tr>

                                <?php foreach (array_keys($rows[0]) as $k): ?>

                                    <th>
                                        <?= ce($k) ?>
                                    </th>

                                <?php endforeach; ?>

                                <?php if ($pgUrl === 'coupons'): ?>

                                    <th>Action</th>

                                <?php endif; ?>

                            </tr>

                        </thead>

                        <!-- Table Body -->
                        <tbody>

                            <?php foreach ($rows as $r): ?>

                                <tr>

                                    <?php foreach ($r as $v): ?>

                                        <td>
                                            <?= ce($v) ?>
                                        </td>

                                    <?php endforeach; ?>

                                    <?php if ($pgUrl === 'coupons'): ?>

                                        <td>

                                            <a
                                                class="btn btn-sm btn-info"
                                                href="admin.php?pg-url=coupons&amp;edit=<?= ce($r['id']) ?>"
                                            >
                                                Edit
                                            </a>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    <?php else: ?>

                        <tr>
                            <td>No records available.</td>
                        </tr>

                    <?php endif; ?>

                </table>

            </div>

        </div>

    </div>

</section>
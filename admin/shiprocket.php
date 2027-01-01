<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin-common/core.php';
require_once __DIR__ . '/../includes/commerce/shiprocket-fulfillment.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    require __DIR__ . '/connection.php';

    $conn->set_charset('utf8mb4');

    $identity = amIdentity($conn);

    // Chargeable operations require order management permission.
    if (!amCan($identity, 'orders', 'manage')) {
        throw new RuntimeException('Permission denied', 403);
    }

    $_SESSION['sr_csrf'] ??= bin2hex(random_bytes(32));

} catch (Throwable $e) {
    http_response_code(
        in_array($e->getCode(), [401, 403], true)
            ? $e->getCode()
            : 500
    );

    exit('Admin access or database unavailable.');
}

// Handle POST requests.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !is_string($_POST['csrf'] ?? null) ||
            !hash_equals($_SESSION['sr_csrf'], $_POST['csrf'])
        ) {
            throw new SfError('Session expired. Reload the page.');
        }

        $id = sfId($_POST['order_id'] ?? '');
        $action = (string) ($_POST['action'] ?? '');

        $message = sfSrAction($conn, $id, $action, $_POST);

        // Load available couriers.
        if ($action === 'couriers') {
            $row = sfShiprocketRow($conn, $id);

            $data = (new SfShiprocket())->get(
                '/courier/serviceability/',
                [
                    'order_id' => $row['remote_order_id'],
                ]
            );

            $list = $data['data']['available_courier_companies'] ?? [];

            $_SESSION['sr_couriers'] = [
                'order_id' => $id,
                'list'     => is_array($list) ? $list : [],
            ];

            $message = 'Courier options loaded.';
        }

        // Record the action in the audit log.
        try {
            amAudit($conn, $identity, 'shiprocket', $action, $id);
        } catch (Throwable $auditError) {
            error_log('Shiprocket audit failed.');
        }

        $_SESSION['sr_flash'] = [$message, false];

    } catch (Throwable $e) {
        $_SESSION['sr_flash'] = [
            $e instanceof SfError
                ? $e->getMessage()
                : 'Shipment action failed. Review the Shiprocket panel and server log.',
            true,
        ];

        if (!$e instanceof SfError) {
            error_log(
                'Shiprocket action failed: ' .
                get_class($e) . ' ' .
                $e->getCode()
            );
        }
    }

    header('Location: shiprocket.php', true, 303);
    exit;
}

// Flash messages and courier options.
$flash = $_SESSION['sr_flash'] ?? null;
unset($_SESSION['sr_flash']);

$choices = $_SESSION['sr_couriers'] ?? null;
unset($_SESSION['sr_couriers']);

$rows = [];
$error = '';

// Load eligible orders and existing shipments.
try {
    $rows = sfRows(
        $conn,
        "
        SELECT
            o.id,
            o.order_number,
            o.status,
            s.remote_order_id,
            s.remote_shipment_id,
            s.awb,
            s.courier,
            s.state,
            s.tracking_status,
            s.tracking_checked_at
        FROM orders o
        LEFT JOIN shiprocket_shipments s
            ON s.order_id = o.id
        WHERE
            o.status IN (
                'confirmed',
                'processing',
                'shipped',
                'delivered'
            )
            OR s.order_id IS NOT NULL
        ORDER BY o.id DESC
        LIMIT 200
        "
    );

} catch (Throwable $e) {
    $error = 'Import database/shiprocket.sql into the application database first.';
}

// Escape HTML output.
function srH($value): string
{
    return sfEscape($value);
}

// Render common form fields.
function srForm(string $id, string $action): void
{
    echo '<form method="post">';
    echo '<input type="hidden" name="csrf" value="' .
        srH($_SESSION['sr_csrf']) . '">';

    echo '<input type="hidden" name="order_id" value="' .
        srH($id) . '">';

    echo '<input type="hidden" name="action" value="' .
        srH($action) . '">';
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Shiprocket fulfilment</title>

    <style>
        body {
            font: 16px system-ui, sans-serif;
            background: #f5f7fa;
            color: #182230;
            margin: 0;
        }

        main {
            max-width: 1100px;
            margin: auto;
            padding: 24px;
        }

        article,
        .notice {
            background: white;
            border: 1px solid #d5dce5;
            border-radius: 10px;
            padding: 16px;
            margin: 14px 0;
        }

        form {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: end;
            margin: 12px 0;
        }

        label {
            display: grid;
            gap: 4px;
        }

        input,
        select,
        button {
            font: inherit;
            padding: 8px;
            border: 1px solid #a6b2c1;
            border-radius: 5px;
        }

        button {
            background: #175cd3;
            color: white;
            cursor: pointer;
        }

        small {
            color: #46566b;
        }

        .error {
            color: #a11919;
        }

        a {
            color: #175cd3;
        }
    </style>
</head>

<body>
    <main>
        <a href="admin.php?pg-url=shipments">
            Back to shipments
        </a>

        <h1>Shiprocket fulfilment</h1>
        <p><a href="shiprocket-tools.php">Account, documents and tracking tools</a></p>

        <p>
            Domestic orders · Courier assignment may charge your Shiprocket
            wallet. Verify packed dimensions and weight before creating an order.
        </p>

        <?php if (!SfShiprocket::configured()): ?>
            <p class="notice">
                Shiprocket is disabled or its API credentials and pickup
                details are incomplete.
            </p>
        <?php endif; ?>

        <?php if ($flash): ?>
            <p
                class="notice <?= $flash[1] ? 'error' : '' ?>"
                role="status"
            >
                <?= srH($flash[0]) ?>
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p class="notice error">
                <?= srH($error) ?>
            </p>
        <?php endif; ?>

        <?php if (!$rows && !$error): ?>
            <p>No eligible orders found.</p>
        <?php endif; ?>

        <?php foreach ($rows as $r): ?>
            <article>
                <h2><?= srH($r['order_number']) ?></h2>

                <p>
                    Order status: <?= srH($r['status']) ?>
                    · Shiprocket: <?= srH($r['state'] ?? 'Not created') ?>
                </p>

                <?php if ($r['remote_order_id']): ?>
                    <p>
                        Remote order: <?= srH($r['remote_order_id']) ?>
                        · AWB: <?= srH($r['awb'] ?: 'Unassigned') ?>
                        · <?= srH($r['courier'] ?? '') ?>
                    </p>
                <?php endif; ?>

                <?php if ($r['tracking_status']): ?>
                    <p>
                        Tracking: <?= srH($r['tracking_status']) ?>

                        <small>
                            Checked <?= srH($r['tracking_checked_at']) ?>
                        </small>
                    </p>
                <?php endif; ?>

                <?php if (SfShiprocket::configured()): ?>

                    <!-- Create Shiprocket order -->
                    <?php if (
                        !$r['remote_order_id'] &&
                        in_array(
                            $r['status'],
                            ['confirmed', 'processing'],
                            true
                        )
                    ): ?>

                        <?php srForm($r['id'], 'create'); ?>

                        <?php
                        $packageFields = [
                            'length'  => 'L (cm)',
                            'breadth' => 'W (cm)',
                            'height'  => 'H (cm)',
                            'weight'  => 'Weight (kg)',
                        ];
                        ?>

                        <?php foreach ($packageFields as $key => $label): ?>
                            <label>
                                <?= srH($label) ?>

                                <input
                                    type="number"
                                    name="<?= srH($key) ?>"
                                    value="<?= srH(
                                        sfConfig(
                                            'SHIPROCKET_' .
                                            strtoupper($key) .
                                            ($key === 'weight' ? '_KG' : '_CM')
                                        )
                                    ) ?>"
                                    min="<?= $key === 'weight' ? '0.001' : '0.5' ?>"
                                    step="any"
                                    required
                                >
                            </label>
                        <?php endforeach; ?>

                        <button type="submit">
                            Create Shiprocket order
                        </button>

                        </form>
                    <?php endif; ?>

                    <!-- Refresh shipment status -->
                    <?php if ($r['state']): ?>

                        <?php srForm($r['id'], 'refresh'); ?>

                        <button type="submit">
                            Refresh status
                        </button>

                        </form>
                    <?php endif; ?>

                    <!-- Load available couriers -->
                    <?php if (
                        $r['remote_shipment_id'] &&
                        !$r['awb'] &&
                        in_array(
                            $r['status'],
                            ['confirmed', 'processing'],
                            true
                        )
                    ): ?>

                        <?php srForm($r['id'], 'couriers'); ?>

                        <button type="submit">
                            Load available couriers
                        </button>

                        </form>

                        <!-- Assign courier and AWB -->
                        <?php if (
                            ($choices['order_id'] ?? '') === (string) $r['id']
                        ): ?>

                            <?php srForm($r['id'], 'assign'); ?>

                            <label>
                                Courier

                                <select name="courier_id" required>
                                    <option value="">
                                        Select courier
                                    </option>

                                    <?php foreach ($choices['list'] as $c): ?>
                                        <?php
                                        if (
                                            empty($c['courier_company_id']) ||
                                            !empty($c['blocked'])
                                        ) {
                                            continue;
                                        }
                                        ?>

                                        <option
                                            value="<?= srH($c['courier_company_id']) ?>"
                                        >
                                            <?= srH(
                                                ($c['courier_name'] ?? '') .
                                                ' · ₹' .
                                                ($c['rate'] ?? '')
                                            ) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <button type="submit">
                                Assign AWB (chargeable)
                            </button>

                            </form>
                        <?php endif; ?>
                    <?php endif; ?>

                    <!-- Request pickup -->
                    <?php if (
                        $r['awb'] &&
                        $r['state'] !== 'pickup_requested' &&
                        in_array(
                            $r['status'],
                            ['confirmed', 'processing'],
                            true
                        )
                    ): ?>

                        <?php srForm($r['id'], 'pickup'); ?>

                        <label>
                            E-way bill if required

                            <input
                                name="eway_bill_number"
                                inputmode="numeric"
                            >
                        </label>

                        <label>
                            <span>
                                <input
                                    type="checkbox"
                                    name="confirm_no_pickup"
                                    value="1"
                                    required
                                >

                                I checked that pickup is not already queued
                            </span>
                        </label>

                        <button type="submit">
                            Request pickup
                        </button>

                        </form>
                    <?php endif; ?>

                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </main>
</body>

</html>
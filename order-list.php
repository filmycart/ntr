<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
if (!sfUserId()) sfRedirect('login_home.php');
$sfOrders = [];
$sfLegacyOrders = false;
$sfError = null;
try {
    $sfCid = sfCustomer($conn);
    if ($sfCid) $sfOrders = sfRows($conn, 'SELECT * FROM orders WHERE customer_id=? ORDER BY id DESC', [$sfCid]);
    if (sfOne($conn, "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order' AND COLUMN_NAME='user_id'")) {
        $sfLegacyOrders = (bool)sfOne($conn, 'SELECT id FROM `order` WHERE user_id=? LIMIT 1', [sfUserId()]);
    }
} catch (Throwable $e) { $sfError = sfPublicError($e); }
$sfFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="container nt-commerce p-t-35 p-b-70">
    <nav class="bread-crumb p-b-25"><a href="index.php">Home</a> / My orders</nav>
    <h1 class="mtext-109">My orders</h1>
    <?php if ($sfFlash): ?><div class="alert <?= $sfFlash[1] ? 'alert-danger' : 'alert-success' ?>" role="status"><?= sfEscape($sfFlash[0]) ?></div><?php endif; ?>
    <?php if ($sfError): ?><div class="alert alert-warning"><?= sfEscape($sfError) ?></div><?php endif; ?>
    <?php if (!$sfOrders): ?><p>No new orders yet.</p><?php endif; ?>
    <?php foreach ($sfOrders as $sfO): ?>
        <article class="border rounded p-3 my-3">
            <h2 class="mtext-106"><a href="order.php?id=<?= sfEscape($sfO['id']) ?>"><?= sfEscape($sfO['order_number']) ?></a></h2>
            <p><?= sfEscape($sfO['created_at']) ?> · <?= sfEscape(ucfirst($sfO['status'])) ?> · <?= sfEscape(sfMoney(sfMinor($sfO['grand_total']))) ?></p>
        </article>
    <?php endforeach; ?>
    <?php if ($sfLegacyOrders): ?><a class="btn btn-outline-dark" href="legacy-order-list.php">View previous orders</a><?php endif; ?>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

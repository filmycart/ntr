<?php
// Legacy orders remain separate from the new orders table.
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
if (!sfUserId()) sfRedirect('login_home.php');
$sfError = null;
$sfLegacyOrder = null;
try {
    $sfLegacyId = sfId($_POST['order_id'] ?? $_GET['c_id'] ?? '');
    $sfLegacyOrder = sfOne($conn, 'SELECT * FROM `order` WHERE id=? AND user_id=?', [$sfLegacyId,sfUserId()]);
    if (!$sfLegacyOrder) throw new SfError('Order not found.');
    if (strtolower((string)$sfLegacyOrder['status']) !== 'pending' ||
        strtolower((string)$sfLegacyOrder['payment']) !== 'cash on delivery') {
        throw new SfError('Contact the store to cancel this order.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        sfCheckCsrf($_POST['csrf'] ?? null);
        if (isset($_POST['confirm'])) {
            sfTransaction($conn, function () use ($conn,$sfLegacyId) {
                $row = sfOne($conn, 'SELECT status,payment FROM `order` WHERE id=? AND user_id=? FOR UPDATE', [$sfLegacyId,sfUserId()]);
                if (!$row || strtolower($row['status']) !== 'pending' || strtolower($row['payment']) !== 'cash on delivery') {
                    throw new SfError('This order can no longer be cancelled here.');
                }
                sfWrite($conn, "UPDATE `order` SET status='Cancelled-By-Client' WHERE id=? AND user_id=?", [$sfLegacyId,sfUserId()]);
            });
            sfFlash('Previous order cancelled.');
        }
        sfRedirect('order-list.php');
    }
} catch (Throwable $e) { $sfError = sfPublicError($e); }
include_once __DIR__.'/header.php';
?>
<main class="container nt-commerce p-t-35 p-b-70">
    <h1 class="mtext-109">Cancel previous order</h1>
    <?php if ($sfError): ?><div class="alert alert-warning"><?= sfEscape($sfError) ?></div>
    <?php elseif ($sfLegacyOrder): ?>
        <p>Cancel <?= sfEscape($sfLegacyOrder['name']) ?>?</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
            <input type="hidden" name="order_id" value="<?= sfEscape($sfLegacyOrder['id']) ?>">
            <button class="btn btn-danger" name="confirm" value="1">Confirm cancellation</button>
        </form>
    <?php endif; ?>
    <a class="btn btn-link mt-3" href="order-list.php">Back to orders</a>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

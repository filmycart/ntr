<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/razorpay.php';
$sfError = null;
$sfCartData = null;
$sfCartLines = [];
$sfSubtotal = $sfDiscount = 0;
$sfCouponRow = null;
$sfLegacy = [];
try {
    if (sfUserId() && sfGuestKey()) sfAdoptGuest($conn);
    $sfCartData = sfCart($conn);
    if ($sfCartData) {
        $sfCartLines = sfLines($conn, (string)$sfCartData['id']);
        $sfSubtotal = sfSubtotal($sfCartLines);
        if ($sfCartData['coupon_id'] !== null) {
            try {
                $sfCouponRow = sfCoupon($conn, (string)$sfCartData['coupon_id'], $sfSubtotal);
                $sfDiscount = sfDiscountValue($sfCouponRow, $sfSubtotal);
            } catch (SfError $e) { $sfError = $e->getMessage().' Remove or replace the coupon.'; }
        } else $sfDiscount = sfAutoDiscount($conn, $sfSubtotal);
    }
    $sfLegacy = sfLegacyRows($conn);
} catch (Throwable $e) { $sfError = sfPublicError($e); }
$sfFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="container nt-commerce p-t-35 p-b-70">
    <nav class="bread-crumb p-b-25"><a href="index.php">Home</a> &nbsp; / &nbsp; Shopping cart</nav>
    <h1 class="mtext-109 cl2 p-b-20">Shopping cart</h1>
    <?php if ($sfFlash): ?><div class="alert <?= $sfFlash[1] ? 'alert-danger' : 'alert-success' ?>" role="status"><?= sfEscape($sfFlash[0]) ?></div><?php endif; ?>
    <?php if ($sfError): ?><div class="alert alert-warning" role="alert"><?= sfEscape($sfError) ?></div><?php endif; ?>
    <?php if ($sfLegacy): ?>
        <form action="cart-action.php" method="post" class="alert alert-info">
            <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
            <input type="hidden" name="action" value="import">
            Your previous cart has <?= count($sfLegacy) ?> item(s).
            <button class="btn btn-sm btn-outline-primary" type="submit">Import matching items</button>
        </form>
    <?php endif; ?>
    <?php if (!$sfCartLines): ?>
        <p>Your cart is empty.</p>
        <a class="btn btn-dark" href="product.php">Continue shopping</a>
    <?php else: ?>
    <div class="row">
        <section class="col-lg-8 p-b-25">
            <?php foreach ($sfCartLines as $sfL):
                $sfV = $sfL['variant'];
                $sfImg = sfImage($sfV['image'] ?? null);
            ?>
            <article class="border-bottom p-t-15 p-b-20">
                <div class="row">
                    <?php if ($sfImg): ?><div class="col-3"><img class="img-fluid" src="<?= sfEscape($sfImg) ?>" alt=""></div><?php endif; ?>
                    <div class="col">
                        <h2 class="mtext-106">
                            <?php if ($sfV): ?><a href="product-detail.php?id=<?= sfEscape($sfV['product_id']) ?>"><?= sfEscape($sfV['product_name']) ?></a>
                            <?php else: ?>Unavailable product<?php endif; ?>
                        </h2>
                        <?php if ($sfV): ?><p>SKU <?= sfEscape($sfV['sku']) ?></p><?php endif; ?>
                        <p><?= sfEscape(sfMoney($sfL['price'])) ?> each · <?= sfEscape(sfMoney($sfL['total'])) ?></p>
                        <?php if (!$sfL['available']): ?><p class="text-danger">Available stock has changed. Update or remove this item.</p><?php endif; ?>
                        <div class="d-flex flex-wrap align-items-center">
                            <form action="cart-action.php" method="post" class="d-flex align-items-center mr-2">
                                <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="item_id" value="<?= sfEscape($sfL['item']['id']) ?>">
                                <label class="sr-only" for="qty-<?= sfEscape($sfL['item']['id']) ?>">Quantity</label>
                                <input class="form-control mr-2" style="width:85px" id="qty-<?= sfEscape($sfL['item']['id']) ?>" type="number" min="1" max="9999" name="quantity" value="<?= $sfL['quantity'] ?>" required>
                                <button class="btn btn-outline-dark" type="submit">Update</button>
                            </form>
                            <form action="cart-action.php" method="post" class="mt-2 mt-sm-0">
                                <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="item_id" value="<?= sfEscape($sfL['item']['id']) ?>">
                                <button class="btn btn-link text-danger" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
            <div class="p-t-20">
                <form action="cart-action.php" method="post" class="form-inline">
                    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                    <input type="hidden" name="action" value="coupon">
                    <label for="coupon" class="mr-2">Coupon</label>
                    <input class="form-control mr-2" id="coupon" name="code" maxlength="50" required>
                    <button class="btn btn-outline-dark" type="submit">Apply</button>
                </form>
                <?php if ($sfCartData['coupon_id'] !== null): ?>
                <form action="cart-action.php" method="post" class="mt-2">
                    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                    <input type="hidden" name="action" value="remove_coupon">
                    <?= $sfCouponRow ? 'Applied '.sfEscape($sfCouponRow['code']) : 'Coupon selected' ?>
                    <button class="btn btn-link" type="submit">Remove coupon</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
        <aside class="col-lg-4">
            <div class="border rounded p-4">
                <h2 class="mtext-109">Cart totals</h2>
                <p class="mt-3">Subtotal <strong class="float-right"><?= sfEscape(sfMoney($sfSubtotal)) ?></strong></p>
                <p>Discount <strong class="float-right">−<?= sfEscape(sfMoney($sfDiscount)) ?></strong></p>
                <hr>
                <p>Estimated total <strong class="float-right"><?= sfEscape(sfMoney($sfSubtotal - $sfDiscount)) ?></strong></p>
                <p class="text-muted">Delivery and tax are calculated at checkout.</p>
                <?php if (!$sfError): ?>
                    <a class="btn btn-dark btn-block" href="<?= sfUserId() ? 'order-now.php' : 'login_cart.php' ?>">Proceed to checkout</a>
                <?php endif; ?>
            </div>
        </aside>
    </div>
    <?php endif; ?>
    <a class="btn btn-link mt-3" href="product.php">Continue shopping</a>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

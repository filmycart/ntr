<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
try {
    $ntId = sfId($_GET['id'] ?? $_GET['detail_id'] ?? '');
    $ntProduct = sfOne($conn,'SELECT * FROM product WHERE id=? AND status=1',[$ntId]);
    if (!$ntProduct) throw new SfError('Product not found.');
} catch (SfError $e) { http_response_code(404); exit('Product not found.'); }
$ntReviewError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        if (!sfUserId()) throw new SfError('Please log in to review a product.');
        $ntReviewer = sfOne($conn,'SELECT name,email FROM `user` WHERE id=?',[sfUserId()]);
        $ntRating = filter_var($_POST['rating'] ?? null,FILTER_VALIDATE_INT);
        $ntReview = trim(is_string($_POST['review'] ?? null) ? $_POST['review'] : '');
        if (!$ntReviewer || !$ntRating || $ntRating<1 || $ntRating>5 || !$ntReview || strlen($ntReview)>500)
            throw new SfError('Enter a rating from 1 to 5 and a review up to 500 characters.');
        sfWrite($conn,'INSERT INTO product_comment (userid,rating,review,name,email) VALUES (?,?,?,?,?)',
            [$ntId,$ntRating,$ntReview,$ntReviewer['name'],$ntReviewer['email']]);
        sfRedirect('product-detail.php?id='.$ntId.'#reviews');
    } catch (Throwable $e) { $ntReviewError = sfPublicError($e); }
}
$ntReviews = sfRows($conn,'SELECT title,rating,comment FROM product_comment WHERE customer_id=? ORDER BY id DESC LIMIT 50',[$ntId]);
$ntVariants = sfVariants($conn,$ntId);
$ntImages = sfRows($conn,'SELECT image FROM product_images WHERE product_id=? ORDER BY is_primary DESC,sort_order ASC,id ASC',[$ntId]);
$ntImages = array_values(array_unique(array_filter(array_map(fn($i) => sfImage($i['image'] ?? null),$ntImages))));
$ntRelated = [];
foreach (explode(',',(string)($ntProduct['category_id'] ?? '')) as $ntCategoryId) {
    if (!ctype_digit(trim($ntCategoryId))) continue;
    $ntCat = sfOne($conn,'SELECT slug FROM product_categories WHERE id=? AND status=1',[trim($ntCategoryId)]);
    if ($ntCat) {
        [$ntRelated] = ntCatalog($conn,['cat'=>$ntCat['slug']],8);
        $ntRelated = array_values(array_filter($ntRelated, fn($p) => (string)$p['id'] !== $ntId));
        break;
    }
}
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb"><a href="index.php">Home</a> / <a href="product.php">Catalogue</a> / Product</nav>
  <div class="nt-detail">
    <section class="nt-gallery" aria-label="Product images">
      <div class="nt-detail-image"><img id="nt-main-image" src="<?= sfEscape($ntImages[0] ?? 'images/nt-placeholder.svg') ?>" alt="<?= sfEscape($ntProduct['name']) ?>"></div>
      <?php if (count($ntImages)>1): ?><div class="nt-thumbnails">
        <?php foreach ($ntImages as $i=>$image): ?><button type="button" data-nt-image="<?= sfEscape($image) ?>" aria-label="View image <?= $i+1 ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"><img src="<?= sfEscape($image) ?>" alt=""></button><?php endforeach; ?>
      </div><?php endif; ?>
    </section>
    <section class="nt-detail-info">
      <span class="nt-kicker">PRODUCT DETAILS</span><h1><?= sfEscape($ntProduct['name']) ?></h1>
      <?php if (!empty($ntProduct['one_line_title'])): ?><p class="nt-muted"><?= sfEscape($ntProduct['one_line_title']) ?></p><?php endif; ?>
      <?php if ($ntVariants): ?>
      <form action="cart-action.php" method="post" class="nt-form" data-nt-variant-form>
        <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= sfEscape($ntId) ?>">
        <label>Choose a variant<select name="variant_id" required data-nt-variant>
          <option value="">Select an option</option>
          <?php foreach ($ntVariants as $v): ?>
          <option value="<?= sfEscape($v['id']) ?>" data-stock="<?= max(0,(int)$v['stock']) ?>" <?= (int)$v['stock'] < 1 ? 'disabled' : '' ?>>
            <?= sfEscape($v['label'].' · '.sfMoney(sfVariantPrice($v)).((int)$v['stock'] < 1 ? ' · Out of stock' : '')) ?>
          </option>
          <?php endforeach; ?>
        </select></label>
        <label>Quantity<input type="number" name="quantity" min="1" max="9999" value="1" required data-nt-quantity></label>
        <button class="nt-button" type="submit">Add to cart</button>
      </form>
      <?php else: ?><p class="nt-muted">This product is currently unavailable.</p><?php endif; ?>
      <a class="nt-back-link" href="product.php">← Continue browsing</a>
    </section>
  </div>
  <section class="nt-reading nt-detail-description">
    <h2>Description</h2><div><?= ntArticleText($ntProduct['description'] ?? '') ?></div>
    <dl class="nt-specs">
      <?php foreach (['material'=>'Material','weight'=>'Weight','dimension'=>'Dimensions','type'=>'Type'] as $key=>$label): ?>
        <?php if (!empty($ntProduct[$key])): ?><div><dt><?= sfEscape($label) ?></dt><dd><?= sfEscape($ntProduct[$key]) ?></dd></div><?php endif; ?>
      <?php endforeach; ?>
    </dl>
  </section>
  <section class="nt-reading nt-detail-description" id="reviews">
    <h2>Product reviews</h2>
    <?php foreach ($ntReviews as $review): ?><div class="nt-comment">
      <strong><?= sfEscape($review['name']) ?> · <?= (int)$review['rating'] ?>/5</strong>
      <p><?= sfEscape($review['review']) ?></p>
    </div><?php endforeach; ?>
    <?php if (!$ntReviews): ?><p>No reviews yet.</p><?php endif; ?>
    <?php if ($ntReviewError): ?><p class="alert alert-danger"><?= sfEscape($ntReviewError) ?></p><?php endif; ?>
    <?php if (sfUserId()): ?>
    <form method="post" class="nt-form">
      <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
      <label>Rating<select name="rating" required><?php for ($r=5;$r>=1;$r--): ?><option value="<?= $r ?>"><?= $r ?> / 5</option><?php endfor; ?></select></label>
      <label>Review<textarea name="review" maxlength="500" required></textarea></label>
      <button class="nt-button">Submit review</button>
    </form><?php else: ?><p><a href="login_home.php">Log in</a> to write a review.</p><?php endif; ?>
  </section>
  <?php if ($ntRelated): ?><section class="nt-section">
    <div class="nt-section-heading"><h2>Related products</h2></div>
    <div class="nt-product-grid"><?php foreach ($ntRelated as $p) ntProductCard($p); ?></div>
  </section><?php endif; ?>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

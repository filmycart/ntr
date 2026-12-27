<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
$ntCats = ntCategories($conn);
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb"><a href="index.php">Home</a> / Categories</nav>
  <div class="nt-catalog-heading"><h1>Shop by category</h1><p>Browse the complete category directory.</p></div>
  <div class="nt-category-grid">
  <?php foreach ($ntCats as $cat): ?>
    <a class="nt-category-card" href="product.php?cat=<?= rawurlencode($cat['slug']) ?>">
      <img src="<?= sfEscape(ntCategoryImage($cat['image'] ?? null)) ?>" alt="" loading="lazy">
      <span><?= sfEscape($cat['name']) ?></span>
    </a>
  <?php endforeach; ?>
  </div>
  <?php if (!$ntCats): ?><p>No categories are available yet.</p><?php endif; ?>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

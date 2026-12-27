<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
$ntInput = static fn($key) => is_string($_GET[$key] ?? null) ? trim(substr($_GET[$key], 0, 150)) : '';
$ntFilters = ['cat'=>$ntInput('cat'), 'q'=>$ntInput('search_product'), 'sort'=>$ntInput('sort')];
if (!in_array($ntFilters['sort'], ['', 'new', 'offers', 'low', 'high'], true)) $ntFilters['sort'] = '';
$ntPage = max(1, min(100000, (int)$ntInput('page')));
$ntLimit = 16;
$ntCats = ntCategories($conn);
[$ntProducts, $ntTotal] = ntCatalog($conn, $ntFilters, $ntLimit, ($ntPage-1)*$ntLimit);
$ntPages = max(1, (int)ceil($ntTotal/$ntLimit));
if ($ntPage > $ntPages) {
    $ntPage = $ntPages;
    [$ntProducts] = ntCatalog($conn, $ntFilters, $ntLimit, ($ntPage-1)*$ntLimit);
}
$ntPageLink = static function (int $page) use ($ntFilters): string {
    return 'product.php?'.http_build_query(['cat'=>$ntFilters['cat'],'search_product'=>$ntFilters['q'],'sort'=>$ntFilters['sort'],'page'=>$page]);
};
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb" aria-label="Breadcrumb"><a href="index.php">Home</a> / Catalogue</nav>
  <div class="nt-catalog-heading"><h1><?= $ntFilters['sort'] === 'offers' ? "Today's offers" : 'Product catalogue' ?></h1><p><?= $ntTotal ?> products</p></div>
  <form class="nt-filters" method="get" action="product.php">
    <div><label for="nt-cat">Category</label><select id="nt-cat" name="cat">
      <option value="">All categories</option>
      <?php foreach ($ntCats as $cat): ?><option value="<?= sfEscape($cat['slug']) ?>" <?= $ntFilters['cat'] === $cat['slug'] ? 'selected' : '' ?>><?= sfEscape($cat['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div><label for="nt-sort">Sort by</label><select id="nt-sort" name="sort">
      <?php foreach ([''=>'Recommended','new'=>'New arrivals','offers'=>'Offers','low'=>'Price: low to high','high'=>'Price: high to low'] as $value=>$label): ?>
      <option value="<?= sfEscape($value) ?>" <?= $ntFilters['sort'] === $value ? 'selected' : '' ?>><?= sfEscape($label) ?></option><?php endforeach; ?>
    </select></div>
    <div class="nt-filter-search"><label for="nt-query">Search</label><input id="nt-query" name="search_product" value="<?= sfEscape($ntFilters['q']) ?>" maxlength="150" placeholder="Product name"></div>
    <button class="nt-button" type="submit">Apply</button>
    <a href="product.php">Clear</a>
  </form>
  <?php if ($ntProducts): ?>
  <div class="nt-product-grid"><?php foreach ($ntProducts as $p) ntProductCard($p); ?></div>
  <?php else: ?><div class="nt-empty"><h2>No products found</h2><p>Try another search or category.</p><a class="nt-button" href="product.php">Browse all products</a></div><?php endif; ?>
  <?php if ($ntPages > 1): ?>
  <nav class="nt-pagination" aria-label="Catalogue pages">
    <?php if ($ntPage > 1): ?><a href="<?= sfEscape($ntPageLink($ntPage-1)) ?>">← Previous</a><?php endif; ?>
    <span>Page <?= $ntPage ?> of <?= $ntPages ?></span>
    <?php if ($ntPage < $ntPages): ?><a href="<?= sfEscape($ntPageLink($ntPage+1)) ?>">Next →</a><?php endif; ?>
  </nav>
  <?php endif; ?>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

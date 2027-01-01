<?php
// Shared storefront presentation and catalog queries.
function ntIcon(string $name): string {
    $icons = [
        'search'=>'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'cart'=>'<path d="M2 3h3l3 13h11l3-10H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'pin'=>'<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'home'=>'<path d="m2 11 10-9 10 9M5 10v11h14V10M9 21v-7h6v7"/>',
        'box'=>'<path d="m12 2 9 5v10l-9 5-9-5V7l9-5Zm-9 5 9 5 9-5M12 12v10M7 4.5l9 5"/>',
        'store'=>'<path d="M3 9 5 3h14l2 6M4 12v9h16v-9M9 21v-7h6v7M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>',
        'chevron'=>'<path d="m6 9 6 6 6-6"/>',
        'tag'=>'<path d="M3 3h9l9 9-9 9-9-9V3Z"/><circle cx="8" cy="8" r="1"/>'
    ];
    return '<svg class="nt-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($icons[$name] ?? '').'</svg>';
}
function ntCategoryImage(?string $image): string {
    return $image && basename($image) === $image && preg_match('/^[a-zA-Z0-9_. -]+\.(jpe?g|png|webp)$/iD', $image)
        ? 'admin/image/categories/'.rawurlencode($image) : 'images/nt-placeholder.svg';
}
function ntCategories(mysqli $db): array {
    return sfRows($db, 'SELECT c.id,c.name,c.slug,c.parent_id,
        (SELECT i.image FROM product_category_images i WHERE i.category_id=c.id
         ORDER BY i.is_primary DESC,i.id ASC LIMIT 1) AS image
        FROM product_categories c WHERE c.status=1 ORDER BY c.name');
}
function ntCatalog(mysqli $db, array $filters, int $limit = 12, int $offset = 0): array {
    $where = ['p.status=1'];
    $args = [];
    if (($filters['cat'] ?? '') !== '') {
        $where[] = "EXISTS (SELECT 1 FROM product_categories c WHERE c.status=1 AND c.slug=? AND FIND_IN_SET(c.id,REPLACE(p.category_id,' ','')))";
        $args[] = $filters['cat'];
    }
    if (($filters['q'] ?? '') !== '') {
        $where[] = "(p.name LIKE ? ESCAPE '!' OR p.type LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!'
            OR EXISTS (SELECT 1 FROM brands b WHERE b.id=p.brand_id AND b.name LIKE ? ESCAPE '!')
            OR EXISTS (SELECT 1 FROM product_categories c WHERE FIND_IN_SET(c.id,REPLACE(p.category_id,' ','')) AND c.name LIKE ? ESCAPE '!'))";
        $q = '%'.str_replace(['!','%','_'], ['!!','!%','!_'], $filters['q']).'%';
        array_push($args, $q, $q, $q, $q, $q);
    }
    $offers = ($filters['sort'] ?? '') === 'offers';
    $variantWhere = 'v.status=1 AND v.stock>0';
    if ($offers) $variantWhere .= ' AND o.id IS NOT NULL';
    $order = [
        'low'=>'vdata.min_price ASC,p.id DESC', 'high'=>'vdata.min_price DESC,p.id DESC',
        'new'=>'p.id DESC', 'offers'=>'p.id DESC'
    ][$filters['sort'] ?? ''] ?? 'p.id DESC';
    $from = " FROM product p JOIN (
        SELECT v.product_id, MIN(COALESCE(o.offer_price,v.sale_price,v.price)) AS min_price,
            COUNT(*) AS variant_count, MIN(v.id) AS variant_id, MAX(v.stock) AS max_stock, MAX(o.id IS NOT NULL) AS has_offer
        FROM product_variants v ".sfOfferJoin()." WHERE $variantWhere GROUP BY v.product_id
    ) vdata ON vdata.product_id=p.id WHERE ".implode(' AND ', $where);
    $count = sfOne($db, 'SELECT COUNT(*) AS total'.$from, $args);
    $limit = max(1, min(48, $limit));
    $offset = max(0, $offset);
    $rows = sfRows($db, "SELECT p.id,p.name,p.one_line_title,vdata.*,
        (SELECT i.image FROM product_images i WHERE i.product_id=p.id AND i.variant_id IS NULL
         ORDER BY i.is_primary DESC,i.sort_order ASC,i.id ASC LIMIT 1) AS image"
        .$from." ORDER BY $order LIMIT $limit OFFSET $offset", $args);
    return [$rows, (int)($count['total'] ?? 0)];
}
function ntProductCard(array $p): void {
    $url = 'product-detail.php?id='.rawurlencode((string)$p['id']);
    $image = sfImage($p['image'] ?? null) ?: 'images/nt-placeholder.svg';
    ?>
    <article class="nt-product-card">
      <a class="nt-product-image" href="<?= sfEscape($url) ?>"><img src="<?= sfEscape($image) ?>" alt="<?= sfEscape($p['name']) ?>" loading="lazy"></a>
      <div class="nt-product-body">
        <a class="nt-product-name" href="<?= sfEscape($url) ?>"><?= sfEscape($p['name']) ?></a>
        <?php if (!empty($p['has_offer'])): ?><span class="nt-kicker">Today's offer</span><?php endif; ?>
        <?php if (!empty($p['one_line_title'])): ?><p class="nt-product-note"><?= sfEscape($p['one_line_title']) ?></p><?php endif; ?>
        <p class="nt-price"><?= (int)$p['variant_count'] > 1 ? 'From ' : '' ?><?= sfEscape(sfMoney(sfMinor($p['min_price']))) ?></p>
        <?php if ((int)$p['variant_count'] === 1): ?>
        <form action="cart-action.php" method="post" class="nt-quick-add">
          <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= sfEscape($p['id']) ?>">
          <input type="hidden" name="variant_id" value="<?= sfEscape($p['variant_id']) ?>">
          <input aria-label="Quantity" name="quantity" type="number" min="1" max="<?= min(9999,(int)$p['max_stock']) ?>" value="1" required>
          <button type="submit" class="nt-button">Add</button>
        </form>
        <?php else: ?><a class="nt-button nt-button-outline" href="<?= sfEscape($url) ?>">Choose options</a><?php endif; ?>
      </div>
    </article>
    <?php
}
function ntArticleImage(?string $image): string {
    return $image && basename($image) === $image && preg_match('/^[a-zA-Z0-9_. -]+\.(jpe?g|png|webp)$/iD', $image)
        ? 'admin/image/'.rawurlencode($image) : 'images/nt-placeholder.svg';
}
function ntArticleText(?string $text): string {
    $text = preg_replace('/<\/(p|div|h[1-6]|li)>|<br\s*\/?>/i', "\n", $text ?? '');
    return nl2br(sfEscape(trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
}

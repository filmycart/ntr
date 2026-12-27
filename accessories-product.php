<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
$category = sfOne($conn,'SELECT slug FROM product_categories WHERE status=1 AND (slug=? OR name=?) LIMIT 1',['accessories','Accessories']);
sfRedirect($category ? 'product.php?cat='.rawurlencode($category['slug']) : 'product.php?search_product=Accessories');

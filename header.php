<?php
    include_once __DIR__.'/site_connection.php';
    require_once __DIR__.'/includes/commerce/commerce.php';
    require_once __DIR__.'/admin/common/common_functions.php';
    $row_login = [];
    $sfHeaderLines = [];
    $data_count = 0;
    $total_price = 0;
    if (!empty($_SESSION['login'])) {
        try {
            $row_login = sfOne($conn, 'SELECT id,name FROM `user` WHERE id=?', [sfUserId()]) ?? [];
            if (!$row_login) unset($_SESSION['login']);
        } catch (Throwable $e) {
            error_log('Storefront account header: '.get_class($e));
            unset($_SESSION['login']);
        }
    }
    if (sfUserId() || sfGuestKey()) {
        try {
            $sfHeaderCart = sfCart($conn);
            if ($sfHeaderCart) {
                $sfHeaderLines = sfLines($conn, (string)$sfHeaderCart['id']);
                $data_count = count($sfHeaderLines);
                $total_price = sfSubtotal($sfHeaderLines) / 100;
            }
        } catch (Throwable $e) {
            error_log('Storefront cart header: '.get_class($e).' '.$e->getCode());
        }
    }

	//Fetch all website settings
	$website_settings = getWebsiteSettings($conn);

	//General Settings
	$siteName  = ($website_settings['general']['site_name'] ?? '');
	$siteTitle = ($website_settings['general']['site_title'] ?? '');
	$siteUrl   = ($website_settings['general']['site_url'] ?? '');
	$tagline   = ($website_settings['general']['tagline'] ?? '');

	//SEO Settings
	$metaTitle    = ($website_settings['seo']['meta_title'] ?? '');
	$metaDesc     = ($website_settings['seo']['meta_description'] ?? '');
	$metaKeywords = ($website_settings['seo']['meta_keywords'] ?? '');
	$metaAuthor   = ($website_settings['seo']['meta_author'] ?? '');

	//Contact
	$contactEmail   = ($website_settings['contact']['contact_email'] ?? '');
	$contactPhone   = ($website_settings['contact']['contact_phone'] ?? '');
	$whatsappNumber = ($website_settings['contact']['whatsapp_number'] ?? '');
	$contactAddress = ($website_settings['contact']['contact_address'] ?? '');

	//Brand Settings
	$logoUrl    	  = ($website_settings['branding']['logo_url'] ?? '');
	$mobileLogoUrl 	  = ($website_settings['branding']['mobile_logo_url'] ?? '');
	$faviconUrl       = ($website_settings['branding']['favicon_url'] ?? '');
	$mobileFaviconUrl = ($website_settings['branding']['mobile_favicon_url'] ?? '');
	$footerCopyright  = ($website_settings['branding']['footer_copyright'] ?? '');

	//Social Settings
	$social = getWebsiteSettingMultiple($website_settings, 'social') ?? [];

    $sqlCatselect = "SELECT 
                        p.id AS parent_id,
                        p.name AS parent_name,
                        p.slug AS parent_slug,
                        c.id AS child_id,
                        c.name AS child_name,
                        c.slug AS child_slug
                    FROM product_categories AS p
                    LEFT JOIN product_categories AS c 
                        ON p.id = c.parent_id
                        AND c.status = 1
                    WHERE p.parent_id IS NULL
                        AND p.status = 1
                    ORDER BY p.name ASC, c.name ASC";

    $sqlCatData = mysqli_query($conn, $sqlCatselect);

    $categories = [];
    while ($categoriesRow = mysqli_fetch_assoc($sqlCatData)) {
        $parentId = $categoriesRow['parent_id'];
        if (!isset($categories[$parentId])) {
            $categories[$parentId] = [
                'id' => $categoriesRow['parent_id'],
                'name' => $categoriesRow['parent_name'],
                'slug' => $categoriesRow['parent_slug'],
                'children' => []
            ];
        }

        if (!empty($categoriesRow['child_id'])) {
            $categories[$parentId]['children'][] = [
                'id' => $categoriesRow['child_id'],
                'name' => $categoriesRow['child_name'],
                'slug' => $categoriesRow['child_slug']
            ];
        }
    }

    $categories = array_values($categories);

	require_once __DIR__ . '/includes/menu-functions.php';

	$menus = getMenus($conn);

	$headerMenu = getMenuByCode(
	    $menus,
	    'header'
	);
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<title><?= sfEscape($siteTitle) ?> | <?= sfEscape($tagline) ?></title>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

	<!-- SEO Meta Tags -->
    <meta name="title" content="<?= sfEscape($metaTitle) ?>">
    <meta name="description" content="<?= sfEscape($metaDesc) ?>">
    <meta name="keywords" content="<?= sfEscape($metaKeywords) ?>">
    <meta name="author" content="<?= sfEscape($metaAuthor) ?>">
    <meta name="robots" content="index, follow">

    <!-- Open Graph - Social Media SEO -->
    <meta property="og:title" content="<?= sfEscape($metaTitle) ?>">
    <meta property="og:description" content="<?= sfEscape($metaDesc) ?>">
    <meta property="og:image" content="https://example.com/logo.png">
    <meta property="og:url" content="<?= sfEscape($siteUrl) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= sfEscape($siteName) ?>">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?= sfEscape($siteUrl) ?>">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="<?= sfEscape($faviconUrl) ?>">
	<!-- Favicon -->
    <link rel="icon" href="<?= sfEscape($faviconUrl) ?>">
    <link rel="apple-touch-icon" href="<?= sfEscape($mobileFaviconUrl) ?>">
	<!--===============================================================================================-->	
	<link rel="icon" type="image/png" href="<?= sfEscape($mobileFaviconUrl) ?>"/>
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/bootstrap/css/bootstrap.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="fonts/font-awesome-4.7.0/css/font-awesome.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="fonts/iconic/css/material-design-iconic-font.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="fonts/linearicons-v1.0.0/icon-font.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/animate/animate.css">
	<!--===============================================================================================-->	
	<link rel="stylesheet" type="text/css" href="vendor/css-hamburgers/hamburgers.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/animsition/css/animsition.min.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/select2/select2.min.css">
	<!--===============================================================================================-->	
	<link rel="stylesheet" type="text/css" href="vendor/daterangepicker/daterangepicker.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/slick/slick.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/MagnificPopup/magnific-popup.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="vendor/perfect-scrollbar/perfect-scrollbar.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="css/util.css">
	<link rel="stylesheet" type="text/css" href="css/main_css.css">
	<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="css/custom.css">
	<link rel="stylesheet" type="text/css" href="css/storefront-responsive.css">
	<link rel="stylesheet" href="css/nt-storefront.css">
	<!--===============================================================================================-->
</head>
<body class="nt-storefront">
<?php require_once __DIR__.'/includes/storefront-ui.php'; ?>
<header class="nt-header">
  <div class="nt-header-main nt-shell">
    <a class="nt-brand" href="index.php" aria-label="<?= sfEscape($siteName ?: 'Nachiyaar Traders') ?> home">
      <?php if ($logoUrl): ?><img src="<?= sfEscape($logoUrl) ?>" alt="<?= sfEscape($siteName ?: 'Nachiyaar Traders') ?>">
      <?php else: ?><span class="nt-brand-mark">N</span><span>Nachiyaar <b>Traders</b></span><?php endif; ?>
    </a>
    <form class="nt-search" action="product.php" method="get" role="search">
      <label class="sr-only" for="nt-search">Search products</label>
      <?= ntIcon('search') ?>
      <input id="nt-search" name="search_product" type="search" maxlength="150" placeholder="Search products, brands or categories" value="<?= sfEscape(is_string($_GET['search_product'] ?? null) ? $_GET['search_product'] : '') ?>">
      <button type="submit">Search</button>
    </form>
    <div class="nt-header-actions">
      <a class="nt-header-action nt-sell" aria-label="Sell with us" href="contact.php?subject=seller"><?= ntIcon('store') ?><span>Sell with us</span></a>
      <a class="nt-header-action" aria-label="Account login or profile" href="<?= !empty($_SESSION['login']) ? 'my_profile.php' : 'login_home.php' ?>"><?= ntIcon('user') ?><span><?= !empty($_SESSION['login']) ? 'Account' : 'Login' ?></span></a>
      <a class="nt-header-action nt-cart-link" aria-label="Shopping cart, <?= (int)$data_count ?> items" href="shoping-cart.php"><?= ntIcon('cart') ?><span>Cart</span><b><?= (int)$data_count ?></b></a>
    </div>
  </div>
  <div class="nt-nav-bar">
    <nav class="nt-shell nt-nav" aria-label="Store navigation">
      <!-- <button type="button" class="nt-location" data-nt-location>
        <?=ntIcon('pin') ?>
        <span>
            <strong>Deliver to</strong>
            <small data-nt-pin-label>Select delivery PIN</small>
        </span>
        <?=ntIcon('chevron') ?>
      </button> -->
      <details class="nt-category-menu">
        <summary><?= ntIcon('grid') ?> All categories <?= ntIcon('chevron') ?></summary>
        <div class="nt-category-dropdown">
          <a href="product.php">All products</a>
          <a href="product-category.php">Browse category directory</a>
          <?php foreach ($categories as $parent): ?>
            <a href="product.php?cat=<?= rawurlencode($parent['slug']) ?>"><?= sfEscape($parent['name']) ?></a>
            <?php foreach ($parent['children'] as $child): ?>
              <a class="nt-subcategory" href="product.php?cat=<?= rawurlencode($child['slug']) ?>">↳ <?= sfEscape($child['name']) ?></a>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      </details>
      <a href="product.php?sort=offers" class="nt-offer-link"><?= ntIcon('tag') ?> Today's offers</a>
      <a href="product.php?sort=new">New arrivals</a>
      <a class="nt-mobile-sell" href="contact.php?subject=seller">Sell with us</a>
    </nav>
  </div>
</header>
<!-- <dialog class="nt-location-dialog" id="nt-location-dialog"
        aria-labelledby="nt-location-title">
    <form id="nt-location-form">
        <div class="nt-dialog-heading">
            <h2 id="nt-location-title">Delivery PIN</h2>
            <button type="button" data-nt-close aria-label="Close">×</button>
        </div>
        <p>Save PIN for your shopping preferences. Delivery options are confirmed at checkout.</p>

        <label for="nt-pin">Indian PIN code</label>
        <input id="nt-pin" name="pin"
               type="text"
               inputmode="numeric"
               autocomplete="postal-code"
               pattern="[1-9][0-9]{5}"
               maxlength="6"
               required
               placeholder="6-digit PIN">
        <button class="nt-button" type="submit">Submit</button>
    </form>
</dialog> -->
<nav class="nt-bottom-nav" aria-label="Mobile shopping navigation">
  <a href="index.php"><?= ntIcon('home') ?><span>Home</span></a>
  <a href="index.php#categories"><?= ntIcon('grid') ?><span>Categories</span></a>
  <a href="product.php?sort=offers"><?= ntIcon('tag') ?><span>Offers</span></a>
  <a href="shoping-cart.php"><?= ntIcon('cart') ?><span>Cart</span></a>
  <a href="<?= !empty($_SESSION['login']) ? 'my_profile.php' : 'login_home.php' ?>"><?= ntIcon('user') ?><span>Account</span></a>
</nav>
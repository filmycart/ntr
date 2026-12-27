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
	$siteName  = getWebsiteSetting($website_settings, 'general', 'site_name');
	$siteTitle = getWebsiteSetting($website_settings, 'general', 'site_title');
	$siteUrl   = getWebsiteSetting($website_settings, 'general', 'site_url');
	$tagline   = getWebsiteSetting($website_settings, 'general', 'tagline');

	//SEO Settings
	$metaTitle    = getWebsiteSetting($website_settings, 'seo', 'meta_title');
	$metaDesc     = getWebsiteSetting($website_settings, 'seo', 'meta_description');
	$metaKeywords = getWebsiteSetting($website_settings, 'seo', 'meta_keywords');
	$metaAuthor   = getWebsiteSetting($website_settings, 'seo', 'meta_author');

	//Contact
	$contactEmail   = getWebsiteSetting($website_settings, 'contact', 'contact_email');
	$contactPhone   = getWebsiteSetting($website_settings, 'contact', 'contact_phone');
	$whatsappNumber = getWebsiteSetting($website_settings, 'contact', 'whatsapp_number');
	$contactAddress = getWebsiteSetting($website_settings, 'contact', 'contact_address');

	//Brand Settings
	$logoUrl    	  = getWebsiteSetting($website_settings, 'branding', 'logo_url');
	$mobileLogoUrl 	  = getWebsiteSetting($website_settings, 'branding', 'mobile_logo_url');
	$faviconUrl       = getWebsiteSetting($website_settings, 'branding', 'favicon_url');
	$mobileFaviconUrl = getWebsiteSetting($website_settings, 'branding', 'mobile_favicon_url');
	$footerCopyright  = getWebsiteSetting($website_settings, 'branding', 'footer_copyright');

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
	<title><?=$siteTitle?> | <?=$tagline?></title>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<!-- SEO Meta Tags -->
    <meta name="title" content="<?=$metaTitle?>">
    <meta name="description" content="<?=$metaDesc?>">
    <meta name="keywords" content="<?=$metaKeywords?>">
    <meta name="author" content="<?=$metaAuthor?>">
    <meta name="robots" content="index, follow">

    <!-- Open Graph - Social Media SEO -->
    <meta property="og:title" content="<?=$metaTitle?>">
    <meta property="og:description" content="<?=$metaDesc?>">
    <meta property="og:image" content="https://example.com/logo.png">
    <meta property="og:url" content="<?=$siteUrl?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?=$siteName?>">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?=$siteUrl?>">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="<?=$faviconUrl?>">
	<!-- Favicon -->
    <link rel="icon" href="<?=$faviconUrl?>">
    <link rel="apple-touch-icon" href="<?=$mobileFaviconUrl?>">
	<!--===============================================================================================-->	
	<link rel="icon" type="image/png" href="<?=$mobileFaviconUrl?>"/>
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
	<!--===============================================================================================-->
</head>
<body class="animsition">
	<!-- Header -->
	<header class="header-v4">
		<!-- Header desktop -->
		<div class="container-menu-desktop">
			<!-- Topbar -->
			<div class="top-bar">
				<div class="content-topbar flex-sb-m h-full container">
					<div class="left-top-bar">
						&nbsp;
					</div>
					<div class="right-top-bar flex-w h-full">
						<?php 
							if (isset($_SESSION['login'])) {
						?>
								<div class="profile-main-menu">
								<a href="#" class="flex-c-m trans-04 p-lr-25" style="border-left: 0">My Account</a>
									<ul class="profile-sub-menu">
										<li><h5><?php echo sfEscape($row_login['name'] ?? ''); ?></h5></li>
										<li><a href="my_profile.php">My Profile</a></li>
										<li><a href="order-list.php">Order List</a></li>
										<li><a href="shoping-cart.php">My Cart</a></li>
										<li><a href="logouts.php">Logout</a></li>
									</ul>
								</div>
						<?php 
							} else { 
						?>
								<a href="login_home.php" class="flex-c-m trans-04 p-lr-25">
									Sign-in
								</a>
						<?php 
							}

							if (isset($_SESSION['login'])) { 
						?>
								<a style="color: #b2b2b2;" class="flex-c-m trans-04 p-lr-25">
									Hello...<?php echo sfEscape($row_login['name'] ?? ''); ?>!
								</a>
						<?php 
							} 
						?>
					</div>
				</div>
			</div>
			<div class="wrap-menu-desktop">
				<nav class="limiter-menu-desktop container">					
					<!-- Logo desktop -->		
					<a href="index.php" class="logo">
						<img src="<?=$logoUrl?>" alt="IMG-LOGO">
					</a>
					<!-- Menu desktop -->
					<div class="menu-desktop">
						<ul class="main-menu">
							<li class="active-menu">
								<a href="index.php">Home</a>
							</li>
							<?php 
								renderMenu($headerMenu);
							?>
					        <li>
							    <a href="product.php">Shop</a>
							    <ul class="sub-menu">
							        <?php 
							        	foreach ($categories as $parent) { 
							        ?>
							            <li class="parent-category">
							                <a href="product.php?cat=<?=urlencode($parent['slug'])?>">
							                    <?=htmlspecialchars($parent['name'])?>
							                    <?php 
							                    	if (!empty($parent['children'])) { 
							                    ?>
							                        <i class="fa fa-angle-right"></i>
							                    <?php 
							                		} 
							                	?>
							                </a>
							                <?php 
							                	if (!empty($parent['children'])) { 
							                ?>
							                    <ul class="sub-category-menu">
							                        <?php 
							                        	foreach ($parent['children'] as $child) {
							                        ?>
							                            <li class="child-category">
							                                <a href="product.php?cat=<?=urlencode($child['slug'])?>">
							                                    <?=htmlspecialchars($child['name'])?>
							                                    <?php 
							                                    	if (!empty($child['children'])) { 
							                                    ?>
							                                        <i class="fa fa-angle-right"></i>
							                                    <?php 
							                                		} 
							                                	?>
							                                </a>
							                                <?php 
							                                	if (!empty($child['children'])) {
							                                ?>
							                                    <ul class="sub-sub-category-menu">
							                                        <?php 
							                                        	foreach ($child['children'] as $subChild) { 
							                                        ?>
							                                            <li class="sub-child-category">
							                                                <a href="product.php?cat=<?=urlencode($subChild['slug'])?>">
							                                                    <?=htmlspecialchars($subChild['name'])?>
							                                                </a>
							                                            </li>
							                                        <?php 
							                                    		} 
							                                    	?>
							                                    </ul>
							                                <?php 
							                            		} 
							                            	?>
							                            </li>
							                        <?php 
							                    		} 
							                    	?>
							                    </ul>
							                <?php 
							            		} 
							                ?>
							            </li>
							        <?php 
							    		} 
							    	?>
							    </ul>
							</li>
							<li>
								<a href="contact.php">Contact</a>
							</li>
						</ul>
					</div>
					<!-- Icon header -->
					<div class="wrap-icon-header flex-w flex-r-m" id="cart_data_count">
						<button type="button" aria-label="Search" class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-modal-search">
							<i class="zmdi zmdi-search"></i>
						</button>
						<button type="button" aria-label="Open cart" class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" data-notify="
							<?= (int)$data_count ?>">
							<i class="zmdi zmdi-shopping-cart"></i>
						</button>
					</div>
				</nav>
			</div>	
		</div>
        <!-- Mobile header and navigation -->
        <div class="wrap-header-mobile">
            <a class="logo-mobile" href="index.php">
                <img src="<?= sfEscape($mobileLogoUrl ?: ($logoUrl ?: 'images/icons/logo-01.png')) ?>" alt="<?= sfEscape($siteName ?: 'Home') ?>">
            </a>
            <div class="mobile-header-actions">
                <button type="button" class="mobile-icon-button js-show-modal-search" aria-label="Search">
                    <i class="zmdi zmdi-search" aria-hidden="true"></i>
                </button>
                <button type="button" class="mobile-icon-button js-show-cart icon-header-noti" aria-label="Open cart"
                    data-notify="<?= (int)$data_count ?>">
                    <i class="zmdi zmdi-shopping-cart" aria-hidden="true"></i>
                </button>
                <button type="button" class="mobile-icon-button hamburger hamburger--squeeze btn-show-menu-mobile" aria-label="Open menu"
                    aria-controls="storefront-mobile-nav" aria-expanded="false">
                    <span class="hamburger-box"><span class="hamburger-inner"></span></span>
                </button>
            </div>
        </div>
        <nav class="menu-mobile" id="storefront-mobile-nav" aria-label="Mobile navigation" hidden>
            <ul class="mobile-nav-list">
                <li><a href="index.php">Home</a></li>
                <?php renderMobileMenu($headerMenu); ?>
                <li>
                    <details>
                        <summary>Shop</summary>
                        <ul>
                            <li><a href="product.php">All products</a></li>
                            <?php foreach ($categories as $parent): ?>
                            <li>
                                <?php if ($parent['children']): ?>
                                <details>
                                    <summary><?= menuEscape($parent['name']) ?></summary>
                                    <ul>
                                        <li><a href="product.php?cat=<?= rawurlencode($parent['slug']) ?>">View category</a></li>
                                        <?php foreach ($parent['children'] as $child): ?>
                                        <li><a href="product.php?cat=<?= rawurlencode($child['slug']) ?>"><?= menuEscape($child['name']) ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                                <?php else: ?>
                                <a href="product.php?cat=<?= rawurlencode($parent['slug']) ?>"><?= menuEscape($parent['name']) ?></a>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                </li>
                <li><a href="contact.php">Contact Us</a></li>
                <?php if (!empty($_SESSION['login'])): ?>
                <li>
                    <details>
                        <summary>My Account</summary>
                        <ul>
                            <li><a href="my_profile.php">My Profile</a></li>
                            <li><a href="order-list.php">Order List</a></li>
                            <li><a href="shoping-cart.php">My Cart</a></li>
                            <li><a href="logouts.php">Logout</a></li>
                        </ul>
                    </details>
                </li>
                <?php else: ?>
                <li><a href="login_home.php">Sign-in</a></li>
                <?php endif; ?>
            </ul>
        </nav>
		<!-- Modal Search -->
		<div class="modal-search-header flex-c-m trans-04 js-hide-modal-search">
			<div class="container-search-header">
				<button type="button" aria-label="Close search" class="flex-c-m btn-hide-modal-search trans-04 js-hide-modal-search">
					<img src="images/icons/icon-close2.png" alt="CLOSE">
				</button>
				<form action="product.php" method="get" class="wrap-search-header flex-w p-l-15" role="search">
					<button type="submit" aria-label="Submit search" class="flex-c-m trans-04">
						<i class="zmdi zmdi-search"></i>
					</button>
					<input class="plh3" type="text" name="search_product" placeholder="Search products..." aria-label="Search products">
				</form>
			</div>
		</div>
	</header>
	<!-- Cart -->
	<div class="wrap-header-cart js-panel-cart">
		<div class="s-full js-hide-cart"></div>
		<div class="header-cart flex-col-l p-l-65 p-r-25">
			<div class="header-cart-title flex-w flex-sb-m p-b-8">
				<span class="mtext-103 cl2">
					Your Cart
				</span>
				<div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-cart">
					<i class="zmdi zmdi-close"></i>
				</div>
			</div>			
			<div class="header-cart-content flex-w js-pscroll">
				<ul class="header-cart-wrapitem w-full">
                <?php 
                	foreach ($sfHeaderLines as $sfHeaderLine) {
	                    $sfV = $sfHeaderLine['variant'];
	                    if (!$sfV) continue;
	                    $sfImg = sfImage($sfV['image'] ?? null);
                ?>
	                    <li class="header-cart-item flex-w flex-t m-b-12">
	                        <?php if ($sfImg): ?><div class="header-cart-item-img"><img src="<?= sfEscape($sfImg) ?>" alt=""></div><?php endif; ?>
	                        <div class="header-cart-item-txt p-t-8">
	                            <a href="product-detail.php?id=<?= sfEscape($sfV['product_id']) ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04"><?= sfEscape($sfV['product_name']) ?></a>
	                            <span class="header-cart-item-info"><?= $sfHeaderLine['quantity'] ?> x <?= sfEscape(sfMoney($sfHeaderLine['price'])) ?></span>
	                        </div>
	                    </li>
                <?php 
            		}
            	?>
				</ul>				
				<div class="w-full">
					<div class="header-cart-buttons flex-w w-full">
						<a href="shoping-cart.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-r-8 m-b-10">
							Manage Cart
						</a>
						<a href="order-now.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-b-10">
							Buy Now
						</a>
					</div>
				</div>
			</div>
		</div>
	</div>



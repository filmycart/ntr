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
<style>
	.navbar-nav .nav-item,
		.dropdown-submenu {
		    position: relative;
		}

		.menu-toggle {
		    position: absolute;
		    right: 0;
		    top: 4px;
		}

		.dropdown > .nav-link,
		.dropdown > .dropdown-item {
		    padding-right: 35px;
		}

		.dropdown-menu {
		    min-width: 220px;
		    margin-top: 0;
		}

		.dropdown-menu.show {
		    display: block;
		}

		.dropdown-submenu > .dropdown-menu {
		    top: 0;
		    left: 100%;
		}

		@media (max-width: 991px) {
		    .dropdown-submenu > .dropdown-menu {
		        position: static;
		        padding-left: 15px;
		        border: 0;
		    }
		}
</style>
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
						<!-- <a href="#" class="flex-c-m trans-04 p-lr-25">
							Help & FAQs
						</a> -->
						<a href="#" class="flex-c-m trans-04 p-lr-25">
							EN
						</a>
						<a href="#" class="flex-c-m trans-04 p-lr-25">
							INR
						</a>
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
									Login / Sign-in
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
								<a href="contact.php">Contact Us</a>
							</li>
						</ul>
					</div>
					<!-- Icon header -->
					<div class="wrap-icon-header flex-w flex-r-m" id="cart_data_count">
						<div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-modal-search">
							<i class="zmdi zmdi-search"></i>
						</div>
						<div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" data-notify="
							<?php 
								if (isset($_SESSION['login'])) { 
									echo $data_count; 
								} else {
									echo "0";
								}
							?>">
							<i class="zmdi zmdi-shopping-cart"></i>
						</div>
						<!-- <a href="#" class="dis-block icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti" data-notify="0">
							<i class="zmdi zmdi-favorite-outline"></i>
						</a> -->
					</div>
				</nav>
			</div>	
		</div>
		<!-- Header Mobile -->
		<div class="wrap-header-mobile">
			<!-- Logo moblie -->		
			<div class="logo-mobile">
				<a href="index.php"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
			</div>
			<!-- Icon header -->
			<div class="wrap-icon-header flex-w flex-r-m m-r-15">
				<div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 js-show-modal-search">
					<i class="zmdi zmdi-search"></i>
				</div>
				<div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" data-notify="
				<?php if (isset($_SESSION['login']))
						{ echo $data_count; }
						else{
							echo "0";
						} ?>">
					<i class="zmdi zmdi-shopping-cart"></i>
				</div>
				<!-- <a href="#" class="dis-block icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti" data-notify="0">
					<i class="zmdi zmdi-favorite-outline"></i>
				</a> -->
			</div>
			<!-- Button show menu -->
			<div class="btn-show-menu-mobile hamburger hamburger--squeeze">
				<span class="hamburger-box">
					<span class="hamburger-inner"></span>
				</span>
			</div>
		</div>
		<!-- Menu Mobile -->
		<div class="menu-mobile">
			<ul class="topbar-mobile">
				<!-- <li>
					<div class="left-top-bar">
						Free shipping for standard order over $100
					</div>
				</li> -->
				<li>
					<div class="right-top-bar flex-w h-full">
						<?php if (isset($_SESSION['login']))
						{ ?>
							<div class="profile-main-menu-m">
							<a href="#" class="flex-c-m trans-04 p-lr-25" style="border-left: 0">My Account</a>
								<ul class="profile-sub-menu-m">
									<li><h5><?php echo sfEscape($row_login['name'] ?? ''); ?></h5></li>
									<li><a href="index.php" class="right-top-bar-2">My Profile</a></li>
									<li><a href="index.php">Order List</a></li>
									<li><a href="shoping-cart.php">My Cart</a></li>
									<li><a href="logout.php">Logout</a></li>
								</ul>
							</div>
						<?php }
						else{ ?>
							<a href="login_home.php" class="flex-c-m trans-04 p-lr-25">
								Login / Sign-in
							</a>
						<?php } ?>

						<?php if (isset($_SESSION['login']))
						{ ?>
							<a style="color: #b2b2b2;" class="flex-c-m trans-04 p-lr-15">
								Hello... <?php echo sfEscape($row_login['name'] ?? ''); ?>!
							</a>
						<?php } ?>
					</div>
				</li>
			</ul>
			<ul class="main-menu-m">
				<li>
					<a href="index.php">Home</a>
					<span class="arrow-main-menu-m">
						<i class="fa fa-angle-right" aria-hidden="true"></i>
					</span>
				</li>
				<li>
					<a href="product.php">Shop</a>
				</li>
				<!-- <li>
					<a href="shoping-cart.php" class="label1 rs1" data-label1="hot">Cart</a>
				</li> -->
				<li>
					<a href="about.php">About Us</a>
				</li>
				<?php 
					foreach ($menus as $menu){
				?>
				    <div class="menu-container mb-4">
				        <h4><?= menuEscape($menu['name']) ?></h4>
				        <ul class="nav flex-column">
				            <?php
					            renderMenu(
					                buildMenuTree($menu['items'])
					            );
				            ?>
				        </ul>
				    </div>
				<?php 
					}
				?>
				<li>
					<a href="contact.php">Contact Us</a>
				</li>
			</ul>
		</div>

		<!-- Modal Search -->
		<div class="modal-search-header flex-c-m trans-04 js-hide-modal-search">
			<div class="container-search-header">
				<button class="flex-c-m btn-hide-modal-search trans-04 js-hide-modal-search">
					<img src="images/icons/icon-close2.png" alt="CLOSE">
				</button>

				<form class="wrap-search-header flex-w p-l-15">
					<button class="flex-c-m trans-04">
						<i class="zmdi zmdi-search"></i>
					</button>
					<input class="plh3" type="text" name="search" placeholder="Search...">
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
                <?php foreach ($sfHeaderLines as $sfHeaderLine):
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
                <?php endforeach; ?>
				</ul>
				
				<div class="w-full">
					<!-- <div class="header-cart-total w-full p-tb-40">
						Total: Rs.<?php //$total_price; ?>
					</div> -->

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



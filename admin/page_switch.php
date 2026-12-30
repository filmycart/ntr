<?php
	$pgUrl = $_GET['pg-url'] ?? 'home';

	// Initialize all variables
	$dashTreeMenu = $dashboardActive = '';

	$slidersTreeMenu = $sliderParentActive = '';
	$addSliderActive = $slidersActive = '';

	$productsTreeMenu = $productsActive = '';
	$addProductActive = $viewProductActive = '';

	$categoryTreeMenu = $categoriesActive = '';
	$addCategoryActive = $viewCategoryActive = $viewProdVariantActive = $viewProdAttributeActive = $viewProdAttributeValuesActive = $viewBrandActive = $marketingActive = $viewPaymentMethodsActive = $viewCouponsActive = '';

	$adminUsersTreeMenu = $adminUsersParentActive = $adminUsersActive = '';

	$ordersTreeMenu = $ordersActive = '';
	$newOrdersActive = $allOrdersActive = '';

	$pageTreeMenu = $websiteSettingsTreeMenu = $pageActive = '';
	$aboutActive = $policyActive = '';

	$contactusTreeMenu = $marketingTreeMenu = '';
	$contactusActive = $websiteSettingsActive = '';

	$blogTreeMenu = $blogActive = '';
	$addBlogActive = $viewBlogActive = '';

	$pageName = $pgTitle = $pgSlAction = $pgPrAction = $pgMsg = '';

	$sid = $pid = $cid = $vid = '';
	// Switch Case
	switch ($pgUrl) {
		case 'catalog':
	        require_once __DIR__.'/catalog-config.php';
	        $catalogTable = $_GET['table'] ?? '';
	        if (isset(CATALOG_TABLES[$catalogTable])) {
	            $pageName = 'catalog-crud.php';
	            $pgTitle = CATALOG_TABLES[$catalogTable];
	        }
	        break;

	    // Dashboard
	    case 'home':
	        $pageName = 'dashboard.php';
	        $pgTitle = 'Dashboard';
	        $dashboardActive = 'active';
	        break;

	    // Products
	    case 'add-product':
	    	if ((isset($_GET['pid'])) && (!empty($_GET['pid']))) {
		      $pid = $_GET['pid'];
		    } elseif ((isset($_POST['pId'])) && (!empty($_POST['pId']))) {
		      $pid = $_POST['pId'];
		    }

		    if ((isset($_GET['prAction'])) && (!empty($_GET['prAction']))) {
		      $pgPrAction = $_GET['prAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'add-product.php';
	        $pgTitle = 'Add Product';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $addProductActive = 'active';
	        break;

	    case 'products':
	    	if ((isset($_GET['pid'])) && (!empty($_GET['pid']))) {
		      $pid = $_GET['pid'];
		    } elseif ((isset($_POST['pId'])) && (!empty($_POST['pId']))) {
		      $pid = $_POST['pId'];
		    }

		    if ((isset($_GET['prAction'])) && (!empty($_GET['prAction']))) {
		      $pgPrAction = $_GET['prAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'products.php';
	        $pgTitle = 'Products';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewProductActive = 'active';
	        break;

	    case 'categories':
	    	if ((isset($_GET['cid'])) && (!empty($_GET['cid']))) {
		      $cid = $_GET['cid'];
		    } elseif ((isset($_POST['cId'])) && (!empty($_POST['cId']))) {
		      $cid = $_POST['cId'];
		    }

		    if ((isset($_GET['catAction'])) && (!empty($_GET['catAction']))) {
		      $pgCatAction = $_GET['catAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'product-categories.php';
	        $pgTitle = 'Categories';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewCategoryActive = 'active';
	        break;

	    case 'variants':
	    	if ((isset($_GET['id'])) && (!empty($_GET['id']))) {
		      $vid = $_GET['id'];
		    } elseif ((isset($_POST['vId'])) && (!empty($_POST['vId']))) {
		      $vid = $_POST['vId'];
		    }

		    if ((isset($_GET['catAction'])) && (!empty($_GET['catAction']))) {
		      $pgCatAction = $_GET['catAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'product-variants.php';
	        $pgTitle = 'Variants';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewProdVariantActive = 'active';
	        break;

	    case 'attributes':
	    	if ((isset($_GET['cid'])) && (!empty($_GET['cid']))) {
		      $cid = $_GET['cid'];
		    } elseif ((isset($_POST['cId'])) && (!empty($_POST['cId']))) {
		      $cid = $_POST['cId'];
		    }

		    if ((isset($_GET['catAction'])) && (!empty($_GET['catAction']))) {
		      $pgCatAction = $_GET['catAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'product-attributes.php';
	        $pgTitle = 'Attributes';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewProdAttributeActive = 'active';
	        break;

	    case 'attribute-values':
	    	if ((isset($_GET['cid'])) && (!empty($_GET['cid']))) {
		      $cid = $_GET['cid'];
		    } elseif ((isset($_POST['cId'])) && (!empty($_POST['cId']))) {
		      $cid = $_POST['cId'];
		    }

		    if ((isset($_GET['catAction'])) && (!empty($_GET['catAction']))) {
		      $pgCatAction = $_GET['catAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'product-attribute-values.php';
	        $pgTitle = 'Attribute Values';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewProdAttributeValuesActive = 'active';
	        break;

	    case 'brands':
		    $pageName = 'brands.php';
	        $pgTitle = 'Brands';
	        $productsTreeMenu = 'menu-open';
	        $productsActive = 'active';
	        $viewBrandActive = 'active';
	        break;

		case 'admin-users':
			$pageName = 'admin-users.php';
			$pgTitle = 'Payment Methods';
			break;

		case 'roles':
			$pageName = 'roles.php';
			$pgTitle = 'Payment Methods';
			break;

		case 'permissions':
			$pageName = 'permissions.php';
			$pgTitle = 'Permissions';
			break;  

		case 'role-permissions':
			$pageName = 'role-permissions.php';
			$pgTitle = 'Role Permissions';
			break;

		case 'admin-user-roles':
			$pageName = 'admin-user-roles.php';
			$pgTitle = 'Admin User Roles';
			break;

		case 'inventory-transactions':
			$pageName = 'inventory-transactions.php';
			$pgTitle = 'Inventory Transactions';
			break;  

		case 'stock-adjustments':
			$pageName = 'stock-adjustments.php';
			$pgTitle = 'Stock Adjustments';
			break;   

		case 'customer-groups':
			$pageName = 'customer-groups.php';
			$pgTitle = 'Customer Groups';
			break;  

		case 'customers':
			$pageName = 'customers.php';
			$pgTitle = 'Customers';
			break;  

		case 'customer-addresses':
			$pageName = 'customer-addresses.php';
			$pgTitle = 'Customer Addresses';
			break;  

		case 'cart':
			$pageName = 'cart.php';
			$pgTitle = 'Cart';
			break;  

		case 'cart-items':
			$pageName = 'cart-items.php';
			$pgTitle = 'Cart Items';
			break;

		case 'wishlist':
			$pageName = 'wishlist.php';
			$pgTitle = 'Wishlist';
			break;  

		case 'orders':
			$pageName = 'orders.php';
			$pgTitle = 'Orders';
			break;

		case 'order-items':
			$pageName = 'order-items.php';
			$pgTitle = 'Order Items';
			break;  

		case 'order-status-history':
			$pageName = 'order-status-history.php';
			$pgTitle = 'Order Status History';
			break;

		case 'payment-methods':
			$pageName = 'payment-methods.php';
	        $pgTitle = 'Payment Methods';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewPaymentMethodsActive = 'active';
		    break;
			
		case 'payment-transactions':
			$pageName = 'payment-transactions.php';
			$pgTitle = 'Payment Transactions';
			break;  

		case 'payment-refunds':
			$pageName = 'payment-refunds.php';
			$pgTitle = 'Payment Refunds';
			break;

		case 'coupons':
			$pageName = 'coupons.php';
	        $pgTitle = 'Coupons';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewCouponsActive = 'active';
		    break;

		case 'coupon-usage':
			$pageName = 'coupon-usage.php';
	        $pgTitle = 'Coupon Usage';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewCouponsActive = 'active';
		    break;

		case 'today-offers':
			$pageName = 'today-offers.php';
			$pgTitle = "Today's Offers";
			break;

		case 'discount-rules':
			$pageName = 'discount-rules.php';
	        $pgTitle = 'Discount Rules';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewCouponsActive = 'active';
		    break;

		case 'shipping-methods':
			$pageName = 'shipping-methods.php';
			$pgTitle = 'Shipping Methods';
			break;

		case 'shipping-zones':
			$pageName = 'shipping-zones.php';
			$pgTitle = 'Shipping Zones';
			break;

		case 'shipping-rates':
			$pageName = 'shipping-rates.php';
			$pgTitle = 'Shipping Rates';
			break;

		case 'shipments':
			$pageName = 'shipments.php';
			$pgTitle = 'Shipments';
			break;	

		case 'tax-classes':
			$pageName = 'tax-classes.php';
			$pgTitle = 'Tax Classes';
			break;	

		case 'tax-rates':
			$pageName = 'tax-rates.php';
			$pgTitle = 'Tax Rates';
			break;	

		case 'hsn-codes':
			$pageName = 'hsn-codes.php';
			$pgTitle = 'Hsn Codes';
			break;		

		case 'order-returns':
			$pageName = 'order-returns.php';
			$pgTitle = 'Shipments';
			break;	

		case 'order-return-items':
			$pageName = 'order-return-items.php';
			$pgTitle = 'Order Return Items';
			break;

		case 'pages':
			$pageName = 'pages.php';
			$pgTitle = 'Pages';
			break;

		case 'page-sections':
			$pageName = 'page-sections.php';
			$pgTitle = 'Page Section';
			break;

		case 'menus':
			$pageName = 'menus.php';
			$pgTitle = 'Menus';
			break;

		case 'menu-items':
			$pageName = 'menu-items.php';
			$pgTitle = 'Menu Items';
			break;	

		case 'blog':
			$pageName = 'blog.php';
			$pgTitle = 'Blog';
			break;	

		case 'blog-comment':
			$pageName = 'blog-comment.php';
			$pgTitle = 'Blog Comment';
			break;

		case 'sliders':
	        $pageName = 'sliders.php';
	        $pgTitle = 'Sliders';
	        $slidersActive = 'active';
	        break;
				
		case 'banners':
			$pageName = 'banners.php';
			$pgTitle = 'Banners';
			break;	

		case 'seo-metadata':
			$pageName = 'seo-metadata.php';
			$pgTitle = 'Seo Metadata';
			break;	

		case 'url-redirects':
			$pageName = 'url-redirects.php';
			$pgTitle = 'Url Redirects';
			break;

		case 'product-reviews':
			$pageName = 'product-reviews.php';
			$pgTitle = 'Product Reviews';
			break;	

		case 'product-ratings':
			$pageName = 'product-ratings.php';
			$pgTitle = 'Product Ratings';
			break;		

		case 'store-settings':
			$pageName = 'store-settings.php';
			$pgTitle = 'Store Settings';
			break;	

		case 'email-templates':
			$pageName = 'email-templates.php';
			$pgTitle = 'E-Mail Templates';
			break;

		case 'notification-log':
			$pageName = 'notification-log.php';
			$pgTitle = 'Notification Log';
			break;	

		case 'activity-logs':
			$pageName = 'activity-logs.php';
			$pgTitle = 'Activity Logs';
			break;	

		case 'api-logs':
			$pageName = 'api-logs.php';
			$pgTitle = 'Api Logs';
			break;	

		case 'error-logs':
			$pageName = 'error-logs.php';
			$pgTitle = 'Error Logs';
			break;	

	    case 'about':
	        $pageName = 'about.php';
	        $pgTitle = 'About Us';
	        $pageTreeMenu = 'menu-open';
	        $pageActive = 'active';
	        $aboutActive = 'active';
	        break;

	    case 'policy':
	        $pageName = 'policy.php';
	        $pgTitle = 'Policy';
	        $pageTreeMenu = 'menu-open';
	        $pageActive = 'active';
	        $policyActive = 'active';
	        break;

	    case 'contact':
	        $pageName = 'contact.php';
	        $pgTitle = 'Contact';
	        $contactusActive = 'active';
	        break;

	    case 'website-settings':
	        $pageName = 'website-settings.php';
	        $pgTitle = 'Website Settings';
	        $websiteSettingsTreeMenu = 'menu-open';
	        $websiteSettingsActive = 'active';
	        break;

	    case 'logout':
	        $pageName = 'logout.php';
	        break;

	    // Default Dashboard
	    default:
	        $pgUrl = 'home';
	        $pageName = 'dashboard.php';
	        $pgTitle = 'Dashboard';
	        $dashboardActive = 'active';
	        break;
	}
?>
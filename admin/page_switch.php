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

	$pageTreeMenu = $pageActive = '';
	$aboutActive = $policyActive = '';

	$contactusTreeMenu = $marketingTreeMenu = '';
	$contactusActive = '';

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

	    // Sliders
	    case 'add-slider':
			if ((isset($_GET['sid'])) && (!empty($_GET['sid']))) {
		      $sid = $_GET['sid'];
		    } elseif ((isset($_POST['sId'])) && (!empty($_POST['sId']))) {
		      $sid = $_POST['sId'];
		    }

		    if ((isset($_GET['slAction'])) && (!empty($_GET['slAction']))) {
		      $pgSlAction = $_GET['slAction'];
		    } elseif ((isset($_POST['slAct'])) && (!empty($_POST['slAct']))) {
		      $pgSlAction = $_POST['slAct'];
		    }

	        $pageName = 'add-slider.php';
	        if (!empty($sid)) {
	        	$pgTitle = 'Edit Slider';
	        } else {
	        	$pgTitle = 'Add Slider';
	        }

	        $slidersTreeMenu = 'menu-open';
	        $sliderParentActive = 'active';
	        $addSliderActive = 'active';
	        break;

	    case 'sliders':
	    	if ((isset($_GET['sid'])) && (!empty($_GET['sid']))) {
		      $sid = $_GET['sid'];
		    } elseif ((isset($_POST['sId'])) && (!empty($_POST['sId']))) {
		      $sid = $_POST['sId'];
		    }

		    if ((isset($_GET['slAction'])) && (!empty($_GET['slAction']))) {
		      $pgSlAction = $_GET['slAction'];
		    }

		    if ((isset($_GET['msg'])) && (!empty($_GET['msg']))) {
		      $pgMsg = $_GET['msg'];
		    }

	        $pageName = 'sliders.php';
	        $pgTitle = 'Sliders';
	        $slidersTreeMenu = 'menu-open';
	        $sliderParentActive = 'active';
	        $slidersActive = 'active';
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

		case 'coupons':
			$pageName = 'coupons.php';
	        $pgTitle = 'Coupons';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewCouponsActive = 'active';
		    break;

		case 'payment-methods':
			$pageName = 'payment-methods.php';
	        $pgTitle = 'Payment Methods';
	        $marketingTreeMenu = 'menu-open';
	        $marketingActive = 'active';
       		$viewPaymentMethodsActive = 'active';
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

	    // Orders
	    case 'new-orders':
	        $pageName = 'view-received-order.php';
	        $pgTitle = 'New Orders';
	        $ordersTreeMenu = 'menu-open';
	        $ordersActive = 'active';
	        $newOrdersActive = 'active';
	        break;

	    case 'all-orders':
	        $pageName = 'view-all-orders.php';
	        $pgTitle = 'Past Orders';
	        $ordersTreeMenu = 'menu-open';
	        $ordersActive = 'active';
	        $allOrdersActive = 'active';
	        break;

	    // Pages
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

	    // Contact Us
	    case 'contactus':
	        $pageName = 'contactus.php';
	        $pgTitle = 'Contact Us';
	        $contactusActive = 'active';
	        break;

	    // Blogs
	    case 'add-blog':
	        $pageName = 'add-blog.php';
	        $pgTitle = 'Add Blog';
	        $blogTreeMenu = 'menu-open';
	        $blogActive = 'active';
	        $addBlogActive = 'active';
	        break;

	    case 'blogs':
	        $pageName = 'view-blog.php';
	        $pgTitle = 'Blogs';
	        $blogTreeMenu = 'menu-open';
	        $blogActive = 'active';
	        $viewBlogActive = 'active';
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
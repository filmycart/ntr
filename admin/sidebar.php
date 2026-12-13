<!-- Main Sidebar Container -->
  <aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="admin.php?pg-url=home" class="brand-link">
      <img src="dist/img/AdminLTELogo.png" alt="NachiyarTRADERS Logo" class="brand-image img-circle elevation-3" style="opacity: .8">
      <span class="brand-text font-weight-light">NachiyarTRADERS</span>
    </a>
    <!-- Sidebar -->
    <div class="sidebar">
      <!-- Sidebar user panel (optional) -->
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <img src="../images/01.jpg" class="img-circle elevation-2" alt="User Image">
        </div>
        <div class="info">
          <a href="#" class="d-block">NachiyarTRADERS</a>
        </div>
      </div>
      <!-- SidebarSearch Form -->
      <div class="form-inline">
        <div class="input-group" data-widget="sidebar-search">
          <input class="form-control form-control-sidebar" type="search" placeholder="Search" aria-label="Search">
          <div class="input-group-append">
            <button class="btn btn-sidebar">
              <i class="fas fa-search fa-fw"></i>
            </button>
          </div>
        </div>
      </div>
      <!-- Dashboard -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <!-- Add icons to the links using the .nav-icon class
               with font-awesome or any other icon font library -->
          <li class="nav-item <?=$dashTreeMenu?>">
            <a href="admin.php?pg-url=home" class="nav-link <?=$dashboardActive;?>">
              <i class="nav-icon fas fa-tachometer-alt"></i>
              <p>
                Dashboard
              </p>
            </a>
          </li>
        </ul>
        <!-- <ul class="nav nav-pills nav-sidebar flex-column"
             data-widget="treeview"
             role="menu"
             data-accordion="false">
            <?php
                //Include inside the existing AdminLTE <ul class="nav nav-sidebar">.
                require_once __DIR__.'/security-common.php';
                if (securityCan($conn,'security.manage')):
                $securityPage = $_GET['pg-url'] ?? '';
                $securityMenu = ['admin-users'=>['Users','users-cog'],'roles'=>['Roles','user-tag'],'permissions'=>['Permissions','key']];
                $securityOpen = is_string($securityPage) && isset($securityMenu[$securityPage]);
            ?>
                <li class="nav-item <?=$securityOpen?'menu-open':''?>">
                    <a href="#" class="nav-link <?=$securityOpen?'active':''?>">
                        <i class="nav-icon fas fa-user-shield"></i>
                        <p>Admin <i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                        <?php foreach ($securityMenu as $page => [$label,$icon]): ?>
                        <li class="nav-item">
                            <a href="admin.php?pg-url=<?=$page?>" class="nav-link <?=$securityPage===$page?'active':''?>">
                                <i class="nav-icon fas fa-<?=$icon?>"></i><p><?=$label?></p>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endif; ?>
        </ul> -->
        <ul class="nav nav-pills nav-sidebar flex-column"
             data-widget="treeview"
             role="menu"
             data-accordion="false">
            <?php
            require_once __DIR__ . '/admin-common/core.php';
            if (session_status() === PHP_SESSION_NONE) session_start();
            $activeRoute = is_string($_GET['pg-url'] ?? null) ? $_GET['pg-url'] : '';
            $nav = [];
            try {
                $identity = amIdentity($conn);
                foreach (amModules() as $key => $cfg) {
                    if (amCan($identity, $key, 'view')) $nav[$cfg['group']][$key] = $cfg;
                }
            } catch (Throwable $e) { error_log('Admin sidebar unavailable'); }
            foreach ($nav as $group => $entries):
                $open = in_array($activeRoute, array_map(fn($s)=>str_replace('_','-',$s),array_keys($entries)),true);
            ?>
            <li class="nav-item <?= $open ? 'menu-open' : '' ?>">
              <a href="#" class="nav-link <?= $open ? 'active' : '' ?>"><i class="nav-icon fas fa-folder"></i><p><?=amEscape($group)?><i class="right fas fa-angle-left"></i></p></a>
              <ul class="nav nav-treeview">
              <?php foreach ($entries as $key=>$cfg): $slug=str_replace('_','-',$key); ?>
                <li class="nav-item"><a href="admin.php?pg-url=<?=amEscape($slug)?>" class="nav-link <?= $activeRoute===$slug ? 'active' : '' ?>"><i class="nav-icon far fa-circle"></i><p><?=amEscape($cfg['title'])?></p></a></li>
              <?php endforeach; ?>
              </ul>
            </li>
            <?php endforeach; ?>
        </ul>
        <!-- Products -->        
        <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
          <li class="nav-item <?=$productsTreeMenu ?>">
              <a href="#" class="nav-link <?=$productsActive?>">
                  <i class="nav-icon fas fa-boxes"></i>
                  <p>Catalog
                      <i class="right fas fa-angle-left"></i>
                  </p>
              </a>
              <ul class="nav nav-treeview">
                  <li class="nav-item">
                      <a href="admin.php?pg-url=products"
                         class="nav-link <?=$viewProductActive?>">
                          <i class="nav-icon fas fa-box-open"></i>
                          <p>Products</p>
                      </a>
                  </li>
              </ul>
              <ul class="nav nav-treeview">
                  <li class="nav-item">
                      <a href="admin.php?pg-url=categories"
                         class="nav-link <?=$viewCategoryActive?>">
                          <i class="nav-icon fas fas fa-sitemap"></i>
                          <p>Categories</p>
                      </a>
                  </li>
              </ul>
              <ul class="nav nav-treeview">
                  <li class="nav-item">
                      <a href="admin.php?pg-url=variants"
                         class="nav-link <?=$viewProdVariantActive?>">
                          <i class="nav-icon fas fas fa-layer-group"></i>
                          <p>Variants</p>
                      </a>
                  </li>
              </ul>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                    <a href="admin.php?pg-url=attributes"
                       class="nav-link <?=$viewProdAttributeActive?>">
                        <i class="nav-icon fas fa-sliders-h"></i>
                        <p>Attributes</p>
                    </a>
                </li>
              </ul>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                    <a href="admin.php?pg-url=attribute-values"
                       class="nav-link <?=$viewProdAttributeValuesActive?>">
                        <i class="nav-icon fas fa-list-alt"></i>
                        <p>Attribute Values</p>
                    </a>
                </li>
              </ul>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                    <a href="admin.php?pg-url=brands"
                       class="nav-link <?=$viewBrandActive?>">
                        <i class="nav-icon fas fa-tags"></i>
                        <p>Brands</p>
                    </a>
                </li>
              </ul>            
          </li>          
        </ul>
        <!-- Marketing -->    
        <!-- <ul class="nav nav-pills nav-sidebar flex-column"
             data-widget="treeview"
             role="menu"
             data-accordion="false">
              <li class="nav-item <?=$marketingTreeMenu ?>">
                <a href="#" class="nav-link <?=$marketingActive ?>">
                    <i class="nav-icon fas fa-bullhorn"></i>
                    <p>
                        Marketing
                        <i class="right fas fa-angle-left"></i>
                    </p>
                </a>
                <ul class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="admin.php?pg-url=coupons"
                           class="nav-link <?=$viewCouponsActive?>">
                            <i class="nav-icon fas fa-ticket-alt"></i>
                            <p>Coupons</p>
                        </a>
                    </li>
                </ul>
                <ul class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="admin.php?pg-url=payment-methods"
                           class="nav-link <?=$viewPaymentMethodsActive?>">
                            <i class="nav-icon fas fa-credit-card"></i>
                            <p>Payment Methods</p>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>  -->  
        <!-- Orders -->
        <!-- <ul class="nav nav-pills nav-sidebar flex-column"
             data-widget="treeview"
             role="menu"
             data-accordion="false">
            <li class="nav-item <?= $ordersTreeMenu ?>">
                <a href="#" class="nav-link <?= $ordersActive ?>">
                    <i class="nav-icon fas fa-shopping-cart"></i>
                    <p>
                        Orders
                        <i class="right fas fa-angle-left"></i>
                    </p>
                </a>
                <ul class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="admin.php?pg-url=new-orders"
                           class="nav-link <?= $newOrdersActive ?>">
                            <i class="nav-icon fas fa-cart-plus"></i>
                            <p>New Orders</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="admin.php?pg-url=all-orders"
                           class="nav-link <?= $allOrdersActive ?>">
                            <i class="nav-icon fas fa-history"></i>
                            <p>Past Orders</p>
                        </a>
                    </li>
                </ul>
            </li>
        </ul> -->
        <!-- CMS -->        
        <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
            <li class="nav-item <?= $pageTreeMenu ?>">
                <!-- Pages Parent Menu -->
                <a href="#" class="nav-link <?= $pageActive ?>">
                    <i class="nav-icon fas fa-file-alt"></i>
                    <p>
                        Pages
                        <i class="right fas fa-angle-left"></i>
                    </p>
                </a>
                <!-- Pages Submenus -->
                <ul class="nav nav-treeview">
                    <!-- Manage About Us -->
                    <li class="nav-item">
                        <a href="admin.php?pg-url=about"
                           class="nav-link <?= $aboutActive ?>">
                            <i class="nav-icon fas fa-info-circle"></i>
                            <p>About Us</p>
                        </a>
                    </li>
                    <!-- Manage Policy -->
                    <li class="nav-item">
                        <a href="admin.php?pg-url=policy"
                           class="nav-link <?= $policyActive ?>">
                            <i class="nav-icon fas fa-shield-alt"></i>
                            <p>Policy</p>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
        <!-- Contact Us -->
        <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
            <li class="nav-item <?= $contactusTreeMenu ?>">
                <!-- Contact Us Parent Menu -->
                <a href="#" class="nav-link <?= $contactusActive ?>">
                    <i class="nav-icon fas fa-envelope"></i>
                    <p>
                        Contact Us
                        <i class="right fas fa-angle-left"></i>
                    </p>
                </a>
                <!-- Contact Us Submenu -->
                <ul class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="admin.php?pg-url=contactus"
                           class="nav-link <?= $contactusActive ?>">
                            <i class="far fa-circle nav-icon"></i>
                            <p>Contact Us</p>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
        <!-- Blog -->        
        <!-- <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
            <li class="nav-item <?= $blogTreeMenu ?>">
                <a href="#" class="nav-link <?= $blogActive ?>">
                    <i class="nav-icon fas fa-blog"></i>
                    <p>
                        Blog
                        <i class="right fas fa-angle-left"></i>
                    </p>
                </a>
                <ul class="nav nav-treeview">
                    <li class="nav-item">
                        <a href="admin.php?pg-url=add-blog"
                           class="nav-link <?=$addBlogActive ?>">
                            <i class="nav-icon fas fa-plus-circle"></i>
                            <p>Add Blog</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="admin.php?pg-url=blogs"
                           class="nav-link <?=$viewBlogActive ?>">
                            <i class="nav-icon fas fa-newspaper"></i>
                            <p>Blogs</p>
                        </a>
                    </li>
                </ul>
            </li>
        </ul> -->
        <!-- Log-out -->        
        <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
            <li class="nav-item">
                <a href="admin.php?pg-url=logout" class="nav-link">
                    <i class="nav-icon fas fa-sign-out-alt"></i>
                    <p>Logout</p>
                </a>
            </li>
        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>
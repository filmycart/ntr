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
        <?php
            require_once __DIR__ . '/admin-common/core.php';

            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }

            /* Active route */
            $activeRoute = is_string($_GET['pg-url'] ?? null)
                ? $_GET['pg-url']
                : 'home';

            /* Static menu configuration */
            $staticModules = [
                'products' => [
                    'group' => 'Catalog',
                    'title' => 'Products',
                    'icon'  => 'fas fa-box-open'
                ],
                'categories' => [
                    'group' => 'Catalog',
                    'title' => 'Categories',
                    'icon'  => 'fas fa-sitemap'
                ],
                'variants' => [
                    'group' => 'Catalog',
                    'title' => 'Variants',
                    'icon'  => 'fas fa-layer-group'
                ],
                'attributes' => [
                    'group' => 'Catalog',
                    'title' => 'Attributes',
                    'icon'  => 'fas fa-sliders-h'
                ],
                'attribute_values' => [
                    'group' => 'Catalog',
                    'title' => 'Attribute Values',
                    'icon'  => 'fas fa-list-alt'
                ],
                'brands' => [
                    'group' => 'Catalog',
                    'title' => 'Brands',
                    'icon'  => 'fas fa-tags'
                ],
                'contact' => [
                    'group' => 'Contact',
                    'title' => 'Contact',
                    'icon'  => 'far fa-envelope'
                ]
            ];

            /* Parent menu icons */
            $groupIcons = [
                'Catalog'    => 'fas fa-boxes',
                'Inventory'  => 'fas fa-warehouse',
                'Customers'  => 'fas fa-users',
                'Cart'       => 'fas fa-shopping-cart',
                'Orders'     => 'fas fa-shopping-bag',
                'Payments'   => 'fas fa-credit-card',
                'Marketing'  => 'fas fa-bullhorn',
                'Shipping'   => 'fas fa-truck',
                'Tax'        => 'fas fa-percent',
                'Returns'    => 'fas fa-undo-alt',
                'Suppliers'  => 'fas fa-industry',
                'CMS'        => 'fas fa-file-alt',
                'Reviews'    => 'fas fa-star',
                'SEO'        => 'fas fa-search',
                'Security'   => 'fas fa-user-shield',
                'Settings'   => 'fas fa-cogs',
                'Logs'       => 'fas fa-clipboard-list',
                'Contact' => 'fas fa-envelope'
            ];

            /* Menu display order */
            $groupOrder = array_keys($groupIcons);

            /* Dashboard active status */
            $dashboardActive = $activeRoute === 'home'
                ? 'active'
                : '';

            $nav = [];
            $modules = [];

            try {
                $identity = amIdentity($conn);

                /* Register static menu items */
                foreach ($staticModules as $key => $cfg) {
                    $slug = str_replace('_', '-', $key);
                    $modules[$slug] = array_merge($cfg, [
                        'key'       => $key,
                        'slug'      => $slug,
                        'is_static' => true
                    ]);
                }

                /* Merge dynamic menu items */
                foreach (amModules() as $key => $cfg) {
                    $slug = str_replace('_', '-', $key);
                    /* Avoid duplicate Dashboard and Logout menus */
                    if (in_array($slug, ['home', 'logout'], true)) {
                        continue;
                    }

                    if (isset($modules[$slug])) {
                        $modules[$slug]['key'] = $key;
                        $modules[$slug]['is_static'] = false;
                        continue;
                    }

                    $modules[$slug] = [
                        'key'       => $key,
                        'slug'      => $slug,
                        'group'     => $cfg['group'],
                        'title'     => $cfg['title'],
                        'icon'      => $cfg['icon'] ?? 'far fa-circle',
                        'is_static' => false
                    ];
                }

                /* Filter menus based on permissions */
                foreach ($modules as $cfg) {
                    $isStatic = $cfg['is_static'] ?? false;
                    if ($isStatic) {
                        if (empty($_SESSION['login_id'])) {
                            continue;
                        }
                    } elseif (!amCan($identity, $cfg['key'], 'view')) {
                        continue;
                    }

                    $nav[$cfg['group']][$cfg['slug']] = $cfg;
                }

                /* Sort parent menu groups */
                uksort($nav, function ($a, $b) use ($groupOrder) {
                    $aIndex = array_search($a, $groupOrder, true);
                    $bIndex = array_search($b, $groupOrder, true);
                    return ($aIndex === false ? PHP_INT_MAX : $aIndex) <=> ($bIndex === false ? PHP_INT_MAX : $bIndex);
                });
            } catch (Throwable $e) {
                $nav = [];
                error_log(
                    'Admin sidebar unavailable: ' . $e->getMessage()
                );
            }
        ?>
        <ul class="nav nav-pills nav-sidebar flex-column"
            data-widget="treeview"
            role="menu"
            data-accordion="false">
            <!-- Static Dashboard Menu -->
            <li class="nav-item">
                <a href="admin.php?pg-url=home"
                   class="nav-link <?=$dashboardActive?>">
                    <i class="nav-icon fas fa-tachometer-alt"></i>
                    <p>Dashboard</p>
                </a>
            </li>
            <!-- Dynamic Permission-Based Menus -->
            <?php
                foreach ($nav as $group => $entries):
                    $open = isset($entries[$activeRoute]);
                    $parentIcon = $groupIcons[$group] ?? 'fas fa-folder';
            ?>
                <li class="nav-item <?=$open ? 'menu-open' : ''?>">
                    <!-- Parent Menu -->
                    <a href="#" class="nav-link <?=$open ? 'active' : ''?>">
                        <i class="nav-icon <?=amEscape($parentIcon)?>"></i>
                        <p>
                            <?=amEscape($group)?>
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <!-- Submenu -->
                    <ul class="nav nav-treeview">
                        <?php
                            foreach ($entries as $slug => $cfg):
                                $active = $activeRoute === $slug
                                    ? 'active'
                                    : '';
                        ?>
                            <li class="nav-item">
                                <a href="admin.php?pg-url=<?=amEscape($slug)?>"
                                   class="nav-link <?=$active?>">
                                    <i class="nav-icon <?=amEscape($cfg['icon'])?>"></i>
                                    <p><?=amEscape($cfg['title'])?></p>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php 
                endforeach; 
            ?>
            <li class="nav-item <?=$websiteSettingsTreeMenu?>">
                <a href="admin.php?pg-url=website-settings"
                   class="nav-link <?=$websiteSettingsActive?>">
                    <i class="nav-icon fas fa-cog"></i>
                    <p>Website Settings</p>
                </a>
            </li>
            <!-- Static Logout Menu -->
            <li class="nav-item">
                <a href="admin.php?pg-url=logout"
                   class="nav-link">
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
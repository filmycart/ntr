<?php
// Include inside the existing AdminLTE <ul class="nav nav-sidebar">.
require_once __DIR__.'/security-common.php';
if (securityCan($conn,'security.manage')):
    $securityPage = $_GET['pg-url'] ?? '';
    $securityMenu = ['admin-users'=>['Admin Users','users-cog'],'roles'=>['User Roles','user-tag'],'permissions'=>['Permissions','key']];
    $securityOpen = is_string($securityPage) && isset($securityMenu[$securityPage]);
?>
<li class="nav-item <?=$securityOpen?'menu-open':''?>">
    <a href="#" class="nav-link <?=$securityOpen?'active':''?>">
        <i class="nav-icon fas fa-user-shield"></i>
        <p>Security <i class="right fas fa-angle-left"></i></p>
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

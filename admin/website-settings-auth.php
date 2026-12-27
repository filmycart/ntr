<?php
// Adapter for the existing Nachiyaar Traders admin-common/core.php RBAC.
// Register website_settings with view/manage permissions before enabling this module.
require_once __DIR__.'/admin-common/core.php';
function wcRequireAdmin(mysqli $conn,string $permission): void {
    if (empty($_SESSION['login_id'])) throw new RuntimeException('Login required',401);
    $user=amIdentity($conn);
    amRequire($user,'website_settings',$permission);
}

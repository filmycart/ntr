<?php
// Included by the module-specific AJAX endpoints only.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/security-common.php';
$transaction = false;
try {
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $cfg = securityConfig($securityModule);
    $prefix = $cfg['prefix'];
    $actor = securityActor($conn);
    if (!$actor) securityResponse('error','Login required or account inactive',null,401);
    if (!securityIsSuper($conn,$actor)) securityResponse('error','Super Admin access required',null,403);
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $method === 'POST' ? ($_POST[$prefix.'Action'] ?? '') : ($_GET['action'] ?? '');
    $table = ['admin-users'=>'admin_users','roles'=>'roles','permissions'=>'permissions'][$securityModule];
    if ($method === 'GET') {
        if (!in_array($action,['add','edit','view'],true)) securityResponse('error','Invalid action',null,400);
        $record = null; $selected = []; $options = [];
        if ($action !== 'add') {
            $id = securityId($_GET['id'] ?? '');
            $record = securityQuery($conn,"SELECT * FROM $table WHERE id=?",'s',$id)->fetch_assoc();
            if (!$record) securityResponse('error','Record not found',null,404);
            if ($securityModule === 'admin-users') $selected = array_column(securityRows($conn,'SELECT role_id FROM admin_user_roles WHERE admin_user_id=?','s',$id),'role_id');
            if ($securityModule === 'roles') $selected = array_column(securityRows($conn,'SELECT permission_id FROM role_permissions WHERE role_id=?','s',$id),'permission_id');
        }
        if ($securityModule === 'admin-users') $options = securityRows($conn,'SELECT id,name,code,status FROM roles ORDER BY name');
        if ($securityModule === 'roles') $options = securityRows($conn,'SELECT id,code AS name,description FROM permissions ORDER BY code');
        securityResponse('success','Record loaded',['record'=>$record,'options'=>$options,'selected'=>array_map('strval',$selected)]);
    }
    if ($method !== 'POST') securityResponse('error','Method not allowed',null,405);
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['security_csrf']) || !hash_equals($_SESSION['security_csrf'],$_POST['csrf_token'])) securityResponse('error','Invalid security token. Reload the page.',null,403);
    if (!in_array($action,['create','update','delete'],true)) throw new InvalidArgumentException('Invalid action');
    $conn->begin_transaction(); $transaction = true;
    // Serialize all security mutations, then recheck the actor to prevent concurrent revocation races.
    $lock = securityQuery($conn,"SELECT id FROM roles WHERE code='super_admin' AND status=1 FOR UPDATE")->fetch_assoc();
    $actor = securityActor($conn);
    if (!$lock || !$actor || !securityIsSuper($conn,$actor)) throw new RuntimeException('Access revoked',403);
    $id = $action === 'create' ? '0' : securityId($_POST[$prefix.'Id'] ?? '');
    $old = $id === '0' ? null : securityQuery($conn,"SELECT * FROM $table WHERE id=? FOR UPDATE",'s',$id)->fetch_assoc();
    if ($id !== '0' && !$old) throw new RuntimeException('Record not found',404);
    if ($securityModule === 'roles' && $old && $old['code'] === 'super_admin') throw new RuntimeException('The Super Admin role is protected',409);
    if ($securityModule === 'admin-users' && $id === (string)$actor['id']) throw new RuntimeException('You cannot modify or deactivate your own account here',409);

    $text = static function(string $key,int $min,int $max) use ($prefix): string {
        $raw = $_POST[$prefix.$key] ?? '';
        if (!is_string($raw)) throw new InvalidArgumentException('Invalid '.$key);
        $v = trim($raw); $len = mb_strlen($v);
        if ($len < $min || $len > $max) throw new InvalidArgumentException($key.' must contain '.$min.'–'.$max.' characters');
        return $v;
    };
    $status = static function() use ($prefix): int {
        $v = $_POST[$prefix.'Status'] ?? '';
        if (!in_array($v,['1','2'],true)) throw new InvalidArgumentException('Invalid status');
        return (int)$v;
    };
    $selection = static function() use ($prefix): array {
        $raw = $_POST[$prefix.'Selection'] ?? [];
        if (!is_array($raw) || count($raw)>1000) throw new InvalidArgumentException('Invalid selection');
        return array_values(array_unique(array_map('securityId',$raw)));
    };
    if ($action === 'delete') {
        if ($securityModule === 'admin-users') {
            // Soft delete keeps credentials and audit references; the route/login guard denies access.
            securityQuery($conn,'UPDATE admin_users SET status=2 WHERE id=?','s',$id);
        } elseif ($securityModule === 'roles') {
            if (securityQuery($conn,'SELECT id FROM admin_user_roles WHERE role_id=? LIMIT 1','s',$id)->fetch_assoc()) throw new RuntimeException('Remove all user assignments before deleting this role',409);
            securityQuery($conn,'DELETE FROM role_permissions WHERE role_id=?','s',$id);
            securityQuery($conn,'DELETE FROM roles WHERE id=?','s',$id);
        } else {
            if (securityQuery($conn,'SELECT id FROM role_permissions WHERE permission_id=? LIMIT 1','s',$id)->fetch_assoc()) throw new RuntimeException('Remove this permission from all roles first',409);
            securityQuery($conn,'DELETE FROM permissions WHERE id=?','s',$id);
        }
    } elseif ($securityModule === 'admin-users') {
        $name=$text('Name',3,100); $email=strtolower($text('Email',3,100)); $state=$status(); $roles=$selection();
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address');
        if (!$roles) throw new InvalidArgumentException('Select at least one role');
        $active=0;
        $previous=$old ? array_map('strval',array_column(securityRows($conn,'SELECT role_id FROM admin_user_roles WHERE admin_user_id=?','s',$id),'role_id')) : [];
        foreach ($roles as $role) {
            $r=securityQuery($conn,'SELECT status FROM roles WHERE id=? FOR SHARE','s',$role)->fetch_assoc();
            if (!$r || ((int)$r['status']!==1 && !in_array($role,$previous,true))) throw new InvalidArgumentException('Invalid or inactive role');
            if ((int)$r['status']===1) $active++;
        }
        if ($state===1 && !$active) throw new InvalidArgumentException('Active users require at least one active role');
        $password=$_POST[$prefix.'Password'] ?? '';
        if (!is_string($password) || (($action==='create' || $password!=='') && (strlen($password)<12 || strlen($password)>72 || str_contains($password,"\0")))) throw new InvalidArgumentException('Password must contain 12–72 bytes');
        $login=$old['login_id'] ?? '0';
        if (securityQuery($conn,'SELECT id FROM admin_user WHERE email=? AND id<>?','ss',$email,$login)->fetch_assoc()) throw new RuntimeException('Login email already exists',409);
        if ($action==='create') {
            $hash=password_hash($password,PASSWORD_DEFAULT);
            securityQuery($conn,'INSERT INTO admin_user(name,email,password,created_by,created_now) VALUES(?,?,?,?,NOW())','ssss',$name,$email,$hash,$actor['login_id']);
            $login=(string)$conn->insert_id;
            securityQuery($conn,'INSERT INTO admin_users(login_id,display_name,email,status) VALUES(?,?,?,?)','sssi',$login,$name,$email,$state);
            $id=(string)$conn->insert_id;
        } else {
            if (!securityQuery($conn,'SELECT id FROM admin_user WHERE id=? FOR UPDATE','s',$login)->fetch_assoc()) throw new RuntimeException('Linked login account not found',409);
            if ($password!=='') {
                $hash=password_hash($password,PASSWORD_DEFAULT);
                securityQuery($conn,'UPDATE admin_user SET name=?,email=?,password=?,updated_by=?,updated_now=NOW() WHERE id=?','sssss',$name,$email,$hash,$actor['login_id'],$login);
            } else securityQuery($conn,'UPDATE admin_user SET name=?,email=?,updated_by=?,updated_now=NOW() WHERE id=?','ssss',$name,$email,$actor['login_id'],$login);
            securityQuery($conn,'UPDATE admin_users SET display_name=?,email=?,status=? WHERE id=?','ssis',$name,$email,$state,$id);
        }
        securityQuery($conn,'DELETE FROM admin_user_roles WHERE admin_user_id=?','s',$id);
        foreach ($roles as $role) securityQuery($conn,'INSERT INTO admin_user_roles(admin_user_id,role_id) VALUES(?,?)','ss',$id,$role);
    } elseif ($securityModule === 'roles') {
        $name=$text('Name',3,100); $code=$text('Code',3,100); $desc=$text('Desc',0,500); $state=$status(); $perms=$selection();
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$code) || $code==='super_admin') throw new InvalidArgumentException('Use lowercase letters, numbers and underscores; super_admin is reserved');
        foreach ($perms as $p) if (!securityQuery($conn,'SELECT id FROM permissions WHERE id=? FOR SHARE','s',$p)->fetch_assoc()) throw new InvalidArgumentException('Invalid permission');
        if ($action==='create') {
            securityQuery($conn,'INSERT INTO roles(name,code,description,status) VALUES(?,?,?,?)','sssi',$name,$code,$desc,$state);
            $id=(string)$conn->insert_id;
        } else securityQuery($conn,'UPDATE roles SET name=?,code=?,description=?,status=? WHERE id=?','sssis',$name,$code,$desc,$state,$id);
        securityQuery($conn,'DELETE FROM role_permissions WHERE role_id=?','s',$id);
        foreach ($perms as $p) securityQuery($conn,'INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)','ss',$id,$p);
    } else {
        $code=$text('Code',3,150); $desc=$text('Desc',3,255);
        if (!preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D',$code) || str_starts_with($code,'security.')) throw new InvalidArgumentException('Use a permission code such as catalog.products.view; security.* is reserved');
        if ($old && $old['code']!==$code && securityQuery($conn,'SELECT id FROM role_permissions WHERE permission_id=? LIMIT 1','s',$id)->fetch_assoc()) throw new RuntimeException('Unassign this permission before changing its code',409);
        if ($action==='create') {
            securityQuery($conn,'INSERT INTO permissions(code,description) VALUES(?,?)','ss',$code,$desc);
            $id=(string)$conn->insert_id;
        } else securityQuery($conn,'UPDATE permissions SET code=?,description=? WHERE id=?','sss',$code,$desc,$id);
    }
    // Do not log credentials or password hashes.
    $auditAction=$securityModule==='admin-users' && $action==='delete' ? 'deactivate' : $action;
    securityQuery($conn,'INSERT INTO activity_logs(admin_id,module,action,record_id) VALUES(?,?,?,?)','ssss',$actor['id'],$securityModule,$auditAction,$id);
    $conn->commit(); $transaction=false;
    securityResponse('success',$cfg['singular'].' '.['create'=>'created','update'=>'updated','delete'=>$securityModule==='admin-users'?'deactivated':'deleted'][$action].' successfully',['id'=>$id]);
} catch (Throwable $e) {
    if ($transaction) $conn->rollback();
    if ($e instanceof InvalidArgumentException) securityResponse('error',$e->getMessage(),null,422);
    if ($e instanceof mysqli_sql_exception && (int)$e->getCode()===1062) securityResponse('error','Duplicate email or code',null,409);
    if ($e instanceof mysqli_sql_exception && (int)$e->getCode()===1451) securityResponse('error','Record has dependent entries',null,409);
    if ($e instanceof RuntimeException && in_array($e->getCode(),[403,404,409],true)) securityResponse('error',$e->getMessage(),null,$e->getCode());
    error_log('Security module error: '.$e->getCode().' '.get_class($e));
    securityResponse('error','Unable to complete operation',null,500);
}

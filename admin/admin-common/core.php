<?php
// Shared core; module identifiers and columns are exclusively from local configuration.
function amModules(): array {
    static $modules;
    return $modules ??= json_decode(file_get_contents(__DIR__.'/modules.json'), true, 512, JSON_THROW_ON_ERROR);
}
function amEscape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
// Storefront carts have separate tables so legacy cart rows remain intact.
function amTable(string $module): string {
    return amIdent(['cart'=>'storefront_carts', 'cart_items'=>'storefront_cart_items'][$module] ?? $module);
}
function amIdent(string $name): string {
    if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $name)) throw new LogicException('Invalid configured identifier');
    return '`'.$name.'`';
}
function amQuery(mysqli $conn, string $sql, array $args = []): mysqli_stmt {
    $stmt = $conn->prepare($sql);
    if ($args) $stmt->bind_param(str_repeat('s', count($args)), ...$args);
    $stmt->execute();
    return $stmt;
}
function amRows(mysqli $conn, string $sql, array $args = []): array {
    $stmt = amQuery($conn,$sql,$args);
    try { return $stmt->get_result()->fetch_all(MYSQLI_ASSOC); } finally { $stmt->close(); }
}
function amOne(mysqli $conn, string $sql, array $args = []): ?array { return amRows($conn,$sql,$args)[0] ?? null; }
function amWrite(mysqli $conn, string $sql, array $args = []): string {
    $stmt = amQuery($conn,$sql,$args);
    try { return (string)$stmt->insert_id; } finally { $stmt->close(); }
}
function amId($v): string {
    if (!is_string($v) && !is_int($v)) throw new InvalidArgumentException('Invalid ID');
    $v=(string)$v;
    if (!preg_match('/^[1-9][0-9]{0,18}$/D',$v) || (strlen($v)===19 && strcmp($v,'9223372036854775807')>0)) throw new InvalidArgumentException('Invalid ID');
    return $v;
}

/*function amIdentity(mysqli $conn): array {
    if (empty($_SESSION['login_id'])) throw new RuntimeException('Login required',401);
    $user=amOne($conn,'SELECT id FROM admin_users WHERE login_id=? AND status=1',[amId($_SESSION['login_id'])]);
    //if (!$user) throw new RuntimeException('Admin account not authorized',403);
    $roles=amRows($conn,'SELECT r.code FROM roles r JOIN admin_user_roles ur ON ur.role_id=r.id WHERE ur.admin_user_id=? AND r.status=1',[$user['id']]);
    $permissions=amRows($conn,'SELECT DISTINCT p.code FROM permissions p JOIN role_permissions rp ON rp.permission_id=p.id JOIN roles r ON r.id=rp.role_id JOIN admin_user_roles ur ON ur.role_id=r.id WHERE ur.admin_user_id=? AND r.status=1',[$user['id']]);
    return ['id'=>$user['id'],'super'=>in_array('super_admin',array_column($roles,'code'),true),'permissions'=>array_column($permissions,'code')];
}*/

function amIdentity(mysqli $conn): array
{
    if (empty($_SESSION['login_id'])) {
        throw new RuntimeException('Login required', 401);
    }

    $user = amOne(
        $conn,
        'SELECT id 
         FROM admin_users 
         WHERE login_id = ? AND status = 1',
        [amId($_SESSION['login_id'])]
    );

    if (!$user) {
        throw new RuntimeException(
            'Admin account not authorized',
            403
        );
    }

    $roles = amRows(
        $conn,
        'SELECT r.code
         FROM roles r
         INNER JOIN admin_user_roles ur
             ON ur.role_id = r.id
         WHERE ur.admin_user_id = ?
         AND r.status = 1',
        [$user['id']]
    );

    $permissions = amRows(
        $conn,
        'SELECT DISTINCT p.code
         FROM permissions p
         INNER JOIN role_permissions rp
             ON rp.permission_id = p.id
         INNER JOIN roles r
             ON r.id = rp.role_id
         INNER JOIN admin_user_roles ur
             ON ur.role_id = r.id
         WHERE ur.admin_user_id = ?
         AND r.status = 1',
        [$user['id']]
    );

    return [
        'id' => $user['id'],
        'super' => in_array(
            'super_admin',
            array_column($roles, 'code'),
            true
        ),
        'permissions' => array_column($permissions, 'code')
    ];
}

function amCan(array $user,string $module,string $action): bool {
    $cfg=amModules()[$module] ?? null;
    if (!$cfg || ($action==='manage' && $cfg['mode']==='read')) return false;
    // Role and identity changes, and sensitive store settings, are restricted to super admins.
    if ($cfg['group']==='Security' || $module==='store_settings') return $user['super'];
    return $user['super'] || in_array($module.'.'.$action,$user['permissions'],true);
}
function amRequire(array $user,string $module,string $action): void {
    if ($module==='today_offers' && !amCan($user,$module,$action)) throw new RuntimeException('Permission denied',403);
    //if (!amCan($user,$module,$action)) throw new RuntimeException('Permission denied',403);
}
function amActions(array $cfg): array {
    return match($cfg['mode']) {
        'crud'=>['create','update','delete'], 'stock'=>['create'], 'order','moderate'=>['update'], default=>[]
    };
}
function amFields(string $module): array {
    $cfg=amModules()[$module]; $fields=$cfg['fields'];
    if ($cfg['mode']==='stock') return array_intersect_key($fields,array_flip(['variant_id','adjustment_type','quantity','reason']));
    if ($cfg['mode']==='moderate') return ['status'=>$fields['status']];
    if ($cfg['mode']==='order') return ['status'=>['type'=>'enum','label'=>'Order Status','required'=>true,'options'=>['confirmed','processing','shipped','delivered','cancelled']], 'comment'=>['type'=>'string','label'=>'Status Comment','required'=>false,'max'=>255]];
    return $cfg['mode']==='crud' ? $fields : [];
}
function amVisible(string $module): array {
    $cols=array_keys(amModules()[$module]['fields']);
    // Session identifiers must not be exposed through administration.
    if ($module==='cart') $cols=array_values(array_diff($cols,['session_key']));
    return array_merge(['id'],$cols,['created_at','updated_at']);
}
function amNormalize(array $f,$raw) {
    if (!is_string($raw)) throw new InvalidArgumentException('Invalid '.$f['label']);
    $v=trim($raw); $label=$f['label'];
    if ($v==='') {
        if ($f['required']) throw new InvalidArgumentException($label.' is required');
        return null;
    }
    $bad=fn()=>new InvalidArgumentException('Invalid '.$label);
    switch ($f['type']) {
        case 'i': return amId($v);
        case 'q': if (!preg_match('/^\d{1,10}$/D',$v) || (float)$v>4294967295) throw $bad(); break;
        case 'm': case 'p': if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$v) || ($f['type']==='p' && (float)$v>100)) throw $bad(); break;
        case 'r': if (!in_array($v,['1','2','3','4','5'],true)) throw $bad(); break;
        case 'b': if (!in_array($v,['1','2'],true)) throw $bad(); break;
        case 'enum': if (!in_array($v,$f['options'],true)) throw $bad(); break;
        case 'email': if (strlen($v)>254 || !filter_var($v,FILTER_VALIDATE_EMAIL)) throw $bad(); break;
        case 'date': case 'dt':
            $format=$f['type']==='date'?'Y-m-d':'Y-m-d H:i:s';
            if ($f['type']==='dt') { $v=str_replace('T',' ',$v); if(strlen($v)===16) $v.=':00'; }
            $date=DateTimeImmutable::createFromFormat('!'.$format,$v);
            if (!$date || $date->format($format)!==$v || (int)substr($v,0,4)<1000) throw $bad(); break;
        case 'j': try { json_decode($v,true,512,JSON_THROW_ON_ERROR); } catch(JsonException $e) { throw $bad(); } if(strlen($v)>65535) throw $bad(); break;
        case 'string': if(mb_strlen($v)>$f['max']) throw $bad(); break;
        case 't': if(strlen($v)>65535) throw $bad(); break;
        default: throw new LogicException('Unknown field type');
    }
    return $v;
}
function amValues(mysqli $conn,string $module,array $input): array {
    $values=[];
    foreach(amFields($module) as $col=>$f) {
        $value=amNormalize($f,$input[$col]??'');
        if($value!==null && isset($f['ref']) && !amOne($conn,'SELECT id FROM '.amTable($f['ref']).' WHERE id=? FOR SHARE',[$value])) throw new InvalidArgumentException($f['label'].' does not exist');
        $values[$col]=$value;
    }
    return $values;
}
function amInsert(mysqli $conn,string $table,array $values): string {
    return amWrite($conn,'INSERT INTO '.amIdent($table).' ('.implode(',',array_map('amIdent',array_keys($values))).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',array_values($values));
}
function amUpdate(mysqli $conn,string $table,string $id,array $values): void {
    amWrite($conn,'UPDATE '.amIdent($table).' SET '.implode(',',array_map(fn($c)=>amIdent($c).'=?',array_keys($values))).' WHERE id=?',[...array_values($values),$id]);
}
function amAudit(mysqli $conn,array $user,string $module,string $action,string $id,array $details=[]): void {
    amInsert($conn,'activity_logs',['admin_id'=>$user['id'],'module'=>$module,'action'=>$action,'record_id'=>$id,'details'=>json_encode($details,JSON_THROW_ON_ERROR)]);
}
function amProtectSecurity(mysqli $conn,string $module,?array $old,array $values): void {
    if ($module==='roles' && (($old['code']??null)==='super_admin' || strtolower($values['code']??'')==='super_admin')) throw new InvalidArgumentException('Super admin role is managed by the database administrator');
    if ($module==='admin_users' && $old && amOne($conn,"SELECT ur.id FROM admin_user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.admin_user_id=? AND r.code='super_admin'",[$old['id']])) throw new InvalidArgumentException('Super admin account is managed by the database administrator');
    if (in_array($module,['role_permissions','admin_user_roles'],true)) {
        foreach(array_unique(array_filter([$old['role_id']??null,$values['role_id']??null])) as $role) {
            if(amOne($conn,"SELECT id FROM roles WHERE id=? AND code='super_admin'",[$role])) throw new InvalidArgumentException('Super admin assignments are managed by the database administrator');
        }
    }
}
function amSafeUrl(string $v): bool {
    if(preg_match('/[\x00-\x20\x7f\\\\]/',$v)) return false;
    if(str_starts_with($v,'/') && !str_starts_with($v,'//')) return true;
    return filter_var($v,FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($v,PHP_URL_SCHEME)??''),['http','https'],true);
}
function amBusiness(mysqli $conn,string $module,array $v,?array $old): void {
    foreach(['country_code','currency'] as $key) if(isset($v[$key]) && !preg_match($key==='currency'?'/^[A-Z]{3}$/D':'/^[A-Z]{2}$/D',$v[$key])) throw new InvalidArgumentException('Use uppercase ISO '.$key);
    if(isset($v['slug']) && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$v['slug'])) throw new InvalidArgumentException('Invalid slug');
    if(isset($v['code']) && !preg_match('/^[a-zA-Z0-9_-]+$/D',$v['code'])) throw new InvalidArgumentException('Invalid code');
    if($module==='hsn_codes' && !preg_match('/^(?:[0-9]{4}|[0-9]{6}|[0-9]{8})$/D',$v['code'])) throw new InvalidArgumentException('HSN must have 4, 6 or 8 digits');
    foreach(['link_url','url','canonical_url','target_url'] as $key) if(isset($v[$key]) && !amSafeUrl($v[$key])) throw new InvalidArgumentException('Invalid URL: '.$key);
    if(isset($v['image']) && !amSafeUrl($v['image']) && !preg_match('#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/?[a-zA-Z0-9_-]*\.(?:jpg|jpeg|png|webp|gif)$#iD',$v['image'])) throw new InvalidArgumentException('Use a valid image URL or relative image path');
    if($module==='url_redirects' && (!str_starts_with($v['source_path'],'/') || !amSafeUrl($v['source_path']) || $v['source_path']===$v['target_url'])) throw new InvalidArgumentException('Invalid or self-referencing redirect');
    if($module==='today_offers') {
        if ((float)$v['offer_price']<=0 || $v['end_date']<$v['start_date'])
            throw new InvalidArgumentException('Enter a positive price and a valid date range');
        $variant=amOne($conn,'SELECT price,sale_price FROM product_variants WHERE id=? FOR UPDATE',[$v['variant_id']]);
        if (!$variant || (float)$v['offer_price'] >= (float)($variant['sale_price'] ?? $variant['price']))
            throw new InvalidArgumentException('Offer price must be below the current variant price');
    }
    if($module==='payment_methods' && isset($v['max_amount']) && (float)$v['max_amount']<(float)$v['min_amount']) throw new InvalidArgumentException('Maximum amount must be at least minimum amount');
    if(in_array($module,['coupons','discount_rules'],true) && ((float)$v['discount_value']<=0 || ($v['discount_type']==='percentage' && (float)$v['discount_value']>100) || $v['end_date']<$v['start_date'])) throw new InvalidArgumentException('Check discount value and date range');
    if($module==='shipping_rates' && isset($v['max_weight']) && (float)$v['max_weight']<(float)$v['min_weight']) throw new InvalidArgumentException('Invalid weight range');
    if($module==='seo_metadata') {
        $target=['product'=>'product','category'=>'product_categories','page'=>'pages','blog'=>'blog'][$v['entity_type']];
        if(!amOne($conn,'SELECT id FROM '.amIdent($target).' WHERE id=? FOR SHARE',[$v['entity_id']])) throw new InvalidArgumentException('SEO target not found');
    }
    if($module==='menu_items') {
        // Single-level nesting keeps parent validation and cycle prevention simple.
        if(!isset($v['url']) && !isset($v['page_id'])) throw new InvalidArgumentException('Provide a URL or page');
        if(isset($v['parent_id'])) {
            $parent=amOne($conn,'SELECT * FROM menu_items WHERE id=? FOR UPDATE',[$v['parent_id']]);
            if(!$parent || (string)$parent['menu_id']!==$v['menu_id'] || $parent['parent_id']!==null || ($old && (string)$old['id']===$v['parent_id'])) throw new InvalidArgumentException('Choose a root item in the same menu');
        }
        if($old && (isset($v['parent_id']) || (string)$old['menu_id']!==$v['menu_id']) && amOne($conn,'SELECT id FROM menu_items WHERE parent_id=? LIMIT 1',[$old['id']])) throw new InvalidArgumentException('Move child menu items first');
    }
    if($module==='store_settings' && isset($v['setting_value'])) {
        $value=$v['setting_value'];
        if($v['value_type']==='boolean' && !in_array($value,['true','false','1','0'],true)) throw new InvalidArgumentException('Invalid boolean');
        if($v['value_type']==='number' && !is_numeric($value)) throw new InvalidArgumentException('Invalid number');
        if($v['value_type']==='json') { try { json_decode($value,true,512,JSON_THROW_ON_ERROR); } catch(JsonException $e) { throw new InvalidArgumentException('Invalid JSON'); } }
    }
}

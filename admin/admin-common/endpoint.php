<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if(session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/core.php';
function amResponse(string $status,string $message,$data=null,int $code=200): void {
    http_response_code($code); echo json_encode(compact('status','message','data'),JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
$transaction=false;
try {
    if(empty($_SESSION['login_id'])) amResponse('error','Login required',null,401);
    require __DIR__.'/../connection.php';
    $conn->set_charset('utf8mb4');
    $module=$adminModule; $cfg=amModules()[$module]; $table=amTable($module);
    $user=amIdentity($conn); amRequire($user,$module,'view');
    $method=$_SERVER['REQUEST_METHOD'];
    if($method==='GET') {
        $action=$_GET['action']??'';
        if($action==='add') { amRequire($user,$module,'manage'); if(!in_array('create',amActions($cfg),true)) throw new RuntimeException('Action disabled',403); amResponse('success','Ready',[]); }
        if(!in_array($action,['view','edit'],true)) throw new InvalidArgumentException('Invalid action');
        if($action==='edit') { amRequire($user,$module,'manage'); if(!in_array('update',amActions($cfg),true)) throw new RuntimeException('Action disabled',403); }
        $id=amId($_GET['id']??'');
        $row=amOne($conn,'SELECT '.implode(',',array_map('amIdent',amVisible($module))).' FROM '.$table.' WHERE id=?',[$id]);
        if(!$row) amResponse('error','Record not found',null,404);
        amResponse('success','Record loaded',$row);
    }
    if($method!=='POST') amResponse('error','Method not allowed',null,405);
    amRequire($user,$module,'manage');
    if(!is_string($_POST['csrf_token']??null) || empty($_SESSION['ecommerce_admin_csrf']) || !hash_equals($_SESSION['ecommerce_admin_csrf'],$_POST['csrf_token'])) amResponse('error','Invalid security token. Reload the page.',null,403);
    $action=$_POST['recordAction']??'';
    if(!in_array($action,amActions($cfg),true)) throw new RuntimeException('Action disabled',403);
    $conn->begin_transaction(); $transaction=true;
    $id=$action==='create'?'0':amId($_POST['recordId']??'');
    $old=$id==='0'?null:amOne($conn,'SELECT * FROM '.$table.' WHERE id=? FOR UPDATE',[$id]);
    if($id!=='0' && !$old) throw new RuntimeException('Record not found',404);
    $values=$action==='delete'?[]:amValues($conn,$module,$_POST);
    if($cfg['group']==='Security') amProtectSecurity($conn,$module,$old,$values);
    if($cfg['mode']==='stock') {
        $variant=amOne($conn,'SELECT id,stock FROM product_variants WHERE id=? FOR UPDATE',[$values['variant_id']]);
        if(!$variant) throw new InvalidArgumentException('Variant not found');
        $quantity=(int)$values['quantity'];
        if($quantity>4294967295) throw new InvalidArgumentException('Quantity too large');
        $before=(int)$variant['stock']; $delta=$values['adjustment_type']==='increase'?$quantity:-$quantity; $after=$before+$delta;
        if($before<0 || $after<0 || $after>4294967295) throw new InvalidArgumentException('Stock would be outside the permitted range');
        $id=amInsert($conn,$module,$values+['stock_before'=>$before,'stock_after'=>$after,'admin_id'=>$user['id']]);
        amUpdate($conn,'product_variants',(string)$variant['id'],['stock'=>$after]);
        amInsert($conn,'inventory_transactions',['variant_id'=>$variant['id'],'movement'=>'adjustment','delta'=>$delta,'stock_before'=>$before,'stock_after'=>$after,'reference_type'=>'stock_adjustments','reference_id'=>$id,'reason'=>$values['reason'],'admin_id'=>$user['id']]);
    } elseif($cfg['mode']==='order') {
        if ($values['status']==='cancelled') {
            require_once __DIR__.'/../../includes/commerce/order-actions.php';
            try { sfCancelOrderLocked($conn,$old,(string)$user['id']); }
            catch (SfError $e) { throw new InvalidArgumentException($e->getMessage()); }
        } else {
            $snapshot=json_decode((string)($old['shipping_snapshot'] ?? ''),true);
            if ($old['status']==='pending' && ($snapshot['mode'] ?? '')==='online' &&
                !amOne($conn, "SELECT id FROM payment_transactions WHERE order_id=? AND status='captured' LIMIT 1", [$id])) {
                throw new InvalidArgumentException('Online payment must be captured before confirming this order');
            }
            $next=['pending'=>'confirmed','confirmed'=>'processing','processing'=>'shipped','shipped'=>'delivered'];
            if(($next[$old['status']]??null)!==$values['status']) throw new InvalidArgumentException('Only the next forward order status is permitted');
            amUpdate($conn,$module,$id,['status'=>$values['status']]);
            amInsert($conn,'order_status_history',['order_id'=>$id,'old_status'=>$old['status'],'new_status'=>$values['status'],'comment'=>$values['comment'],'admin_id'=>$user['id']]);
        }
    } elseif($action==='delete') {
        amWrite($conn,'DELETE FROM '.$table.' WHERE id=?',[$id]);
    } else {
        amBusiness($conn,$module,$values,$old);
        if($action==='create') $id=amInsert($conn,$module,$values); else amUpdate($conn,$module,$id,$values);
    }
    amAudit($conn,$user,$module,$action,$id,['fields'=>array_keys($values)]);
    $conn->commit(); $transaction=false;
    amResponse('success','Record '.['create'=>'created','update'=>'updated','delete'=>'deleted'][$action].' successfully',['id'=>$id]);
} catch(Throwable $e) {
    if($transaction) { try {$conn->rollback();} catch(Throwable $ignored) {} }
    if($e instanceof InvalidArgumentException) amResponse('error',$e->getMessage(),null,422);
    if($e instanceof RuntimeException && in_array($e->getCode(),[401,403,404],true)) amResponse('error',$e->getMessage(),null,$e->getCode());
    if($e instanceof mysqli_sql_exception) {
        if($e->getCode()===1062) amResponse('error','Duplicate record',null,409);
        if(in_array($e->getCode(),[1451,1452],true)) amResponse('error','Related records prevent this operation',null,409);
        if(in_array($e->getCode(),[3819,1264,1406],true)) amResponse('error','Value violates a database constraint',null,422);
        if(in_array($e->getCode(),[1205,1213],true)) amResponse('error','Concurrent update. Please retry after checking current data.',null,409);
    }
    error_log('Ecommerce admin operation failed: '.get_class($e).' '.$e->getCode());
    amResponse('error','Unable to complete operation',null,500);
}

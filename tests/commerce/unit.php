<?php
require_once __DIR__.'/../../includes/commerce/razorpay.php';
$tests = 0;
function check($actual, $expected, string $label): void {
    global $tests;
    $tests++;
    if ($actual !== $expected) throw new RuntimeException("$label failed");
}
function rejects(callable $f, string $label): void {
    try { $f(); } catch (SfError $e) { check(true, true, $label); return; }
    throw new RuntimeException("$label did not reject");
}
check(sfMinor('123.45'), 12345, 'paise');
check(sfMinor('0.5'), 50, 'decimal padding');
check(sfDecimal(12345), '123.45', 'decimal formatting');
rejects(fn()=>sfMinor('-1'), 'negative money');
rejects(fn()=>sfDecimal(1000000000000), 'overflow');
check(sfQuantity('9999'), 9999, 'quantity');
rejects(fn()=>sfQuantity('0'), 'zero quantity');
rejects(fn()=>sfQuantity('1 OR 1=1'), 'unsafe quantity');
check(sfId('18446744073709551615'), '18446744073709551615', 'unsigned id');
rejects(fn()=>sfId('18446744073709551616'), 'id overflow');
check(sfDiscountValue(['discount_type'=>'percentage','discount_value'=>'12.50','max_discount'=>'50.00'], 100000), 5000, 'discount cap');
check(sfDiscountValue(['discount_type'=>'fixed','discount_value'=>'200.00'], 1000), 1000, 'discount capped at subtotal');
check(sfPostalMatches('56*', '560001'), true, 'postal prefix');
check(sfPostalMatches('56*', '600001'), false, 'postal mismatch');
check(sfPostalMatches('5*0', '560'), false, 'unsupported wildcard');
$a = ['name'=>'Test','email'=>'test@example.com','phone'=>'9876543210','address1'=>'Street',
    'address2'=>'','city'=>'Bengaluru','state'=>'Karnataka','postal_code'=>'560001','country_code'=>'in'];
check(sfAddress($a)['country_code'], 'IN', 'country normalization');
rejects(fn()=>sfAddress(array_merge($a,['postal_code'=>'123'])), 'invalid Indian PIN');
rejects(fn()=>sfAddress(array_merge($a,['email'=>'bad'])), 'invalid email');
$rate = ['zone_country_code'=>'IN','state'=>null,'postal_pattern'=>null,'min_weight'=>'0.00','max_weight'=>null];
check(sfShippingMatchReason($rate,$a,2.5), null, 'nationwide open range');
check(sfShippingMatchReason(array_merge($rate,['state'=>' Karnataka ']),$a,2.5), null, 'state trim');
check(sfShippingMatchReason(array_merge($rate,['state'=>'Tamil Nadu']),$a,2.5), 'state', 'state mismatch');
check(sfShippingMatchReason(array_merge($rate,['postal_pattern'=>'56*']),$a,2.5), null, 'zone prefix');
check(sfShippingMatchReason(array_merge($rate,['postal_pattern'=>'60*']),$a,2.5), 'postal', 'zone postal mismatch');
check(sfShippingMatchReason(array_merge($rate,['min_weight'=>'0.30','max_weight'=>'0.30']),$a,0.1*3), null, 'weight boundary');
check(sfShippingMatchReason(array_merge($rate,['max_weight'=>'2.00']),$a,2.5), 'weight', 'weight limit');
check(sfShippingMatchReason(array_merge($rate,['zone_country_code'=>'US']),$a,2.5), 'country', 'country mismatch');
check(sfShippingMatchReason($rate,$a,0), 'invalid_weight', 'invalid weight');
$cart=['id'=>'1','coupon_id'=>null];
$q=['lines'=>[['item'=>['variant_id'=>'3'],'quantity'=>1,'price'=>100,'discount'=>0,'tax'=>0]],
    'shipping'=>[['id'=>'2','method_id'=>'4','name'=>'Standard','amount'=>100]],'methods'=>['2'=>[]]];
$hash=sfQuoteHash($cart,$a,$q);
$q['lines'][0]['price']=200;
check($hash === sfQuoteHash($cart,$a,$q), false, 'price change invalidates quote');
$cod = ['status'=>1,'provider'=>'cod','mode'=>'offline','min_amount'=>'1.00','max_amount'=>null];
$razor = array_merge($cod,['provider'=>'razorpay','mode'=>'online','max_amount'=>'100000.00']);
check(sfPaymentUnavailableReason($cod,100,false), null, 'COD without gateway');
check(sfPaymentUnavailableReason($cod,99,false), 'below_minimum', 'payment minimum');
check(sfPaymentUnavailableReason($razor,10000,false), 'razorpay_unconfigured', 'missing keys or curl');
check(sfPaymentUnavailableReason($razor,10000,true), null, 'configured Razorpay');
check(sfPaymentUnavailableReason($razor,10000001,true), 'above_maximum', 'payment maximum');
check(sfPaymentUnavailableReason(array_merge($cod,['status'=>2]),100,false), 'inactive', 'inactive method');
check(sfPaymentUnavailableReason(array_merge($cod,['mode'=>'online']),100,true), 'unsupported_provider_or_mode', 'mode mismatch');
check(sfPaymentUnavailableReason(array_merge($cod,['provider'=>'cash_on_delivery']),100,false), null, 'COD alias');
check(sfPaymentUnavailableReason(array_merge($razor,['min_amount'=>'0.00']),0,true), 'zero_online_total', 'zero online order');
echo "$tests checks passed.\n";

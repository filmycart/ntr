<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/commerce/shiprocket-fulfillment.php';
function srAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$d = sfSrDimensions(['length'=>'20','breadth'=>'10.5','height'=>'5','weight'=>'0.75']);
srAssert($d['breadth'] === 10.5 && $d['weight'] === 0.75, 'Valid parcel dimensions');
foreach ([['length'=>'0','breadth'=>'1','height'=>'1','weight'=>'1'],
          ['length'=>'1','breadth'=>'1','height'=>'1','weight'=>'-1'],
          ['length'=>'1','breadth'=>'1','height'=>'1','weight'=>'abc']] as $bad) {
    try { sfSrDimensions($bad); throw new RuntimeException('Invalid dimensions accepted'); }
    catch (SfError $expected) {}
}
srAssert(sfMinor('12.34') === 1234, 'Money conversion');
srAssert(sfDecimal(1234) === '12.34', 'Money formatting');
$GLOBALS['env']['SHIPROCKET_ENABLED'] = '0';
putenv('SHIPROCKET_ENABLED=0');
srAssert(!SfShiprocket::enabled(), 'Integration disabled by default');
srAssert(sfShiprocketEligible(['country_code'=>'IN','postal_code'=>'560001'], 0.5, false, 100), 'Disabled integration leaves local checkout unchanged');
putenv('SHIPROCKET_ENABLED=1');
putenv('SHIPROCKET_LIVE_CHECKOUT=1');
putenv('SHIPROCKET_EMAIL=');
putenv('SHIPROCKET_PASSWORD=');
srAssert(!SfShiprocket::configured(), 'Incomplete credentials rejected');
srAssert(!sfShiprocketEligible(['country_code'=>'IN','postal_code'=>'560001'], 0.5, false, 100), 'Live checks fail closed when unconfigured');
putenv('SHIPROCKET_ENABLED');
putenv('SHIPROCKET_LIVE_CHECKOUT');
putenv('SHIPROCKET_EMAIL');
putenv('SHIPROCKET_PASSWORD');
echo "Shiprocket unit checks passed.\n";

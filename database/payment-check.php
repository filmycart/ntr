<?php
// Read-only CLI diagnostic. Never prints payment credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!extension_loaded('mysqli')) { fwrite(STDERR, "The mysqli extension is required.\n"); exit(1); }
$amount = $argv[1] ?? '1.00';
try {
    require_once __DIR__.'/../includes/commerce/razorpay.php';
    $total = sfMinor($amount);
    require __DIR__.'/../site_connection.php';
    $methods = sfRows($conn, 'SELECT id,name,provider,mode,min_amount,max_amount,status FROM payment_methods ORDER BY sort_order,id');
    $configured = sfRazorConfigured();
    $reasons = [
        'inactive'=>'inactive',
        'below_minimum'=>'order is below the minimum amount',
        'above_maximum'=>'order is above the maximum amount',
        'zero_online_total'=>'online payment requires a positive amount',
        'razorpay_unconfigured'=>'PHP curl or Razorpay key ID/secret is missing',
        'unsupported_provider_or_mode'=>'provider/mode is not supported by storefront'
    ];
    $available = 0;
    echo 'Checking order total '.sfDecimal($total)." INR\n";
    foreach ($methods as $method) {
        $reason = sfPaymentUnavailableReason($method, $total, $configured);
        if ($reason === null) $available++;
        echo $method['name'].' ('.$method['provider'].' / '.$method['mode'].'): '
            .($reason === null ? 'available' : ($reasons[$reason] ?? $reason))."\n";
    }
    if (!$methods) echo "No payment methods found.\n";
    echo "Available methods: $available\n";
    exit($available > 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "Could not check payment configuration. Check database connectivity, PHP extensions and the amount format.\n");
    exit(1);
}

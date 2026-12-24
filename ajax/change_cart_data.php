<?php
// Legacy cart mutation endpoints are disabled. Use cart-action.php with CSRF protection.
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['status'=>'error','message'=>'This cart endpoint has been retired. Reload your cart.']);

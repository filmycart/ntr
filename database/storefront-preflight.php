<?php
// Read-only schema inspection. Run from CLI before and after the SQL migration.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!extension_loaded('mysqli')) { fwrite(STDERR, "The mysqli extension is required.\n"); exit(1); }
$after = in_array('--after', $argv, true);
try {
    require __DIR__.'/../site_connection.php';
    require_once __DIR__.'/../includes/commerce/commerce.php';
    $required = [
        'user'=>'id name email password',
        'product'=>'id name status weight',
        'product_variants'=>'id product_id sku price sale_price stock status',
        'product_images'=>'id product_id image is_primary',
        'variant_attribute_values'=>'variant_id attribute_id attribute_value_id',
        'attributes'=>'id name', 'attribute_values'=>'id attribute_id value',
        'customers'=>'id group_id first_name last_name email phone status created_at updated_at',
        'customer_addresses'=>'id customer_id address_type first_name last_name phone address_line1 address_line2 city state postal_code country_code created_at updated_at',
        'storefront_customer_links'=>'user_id customer_id',
        'storefront_carts'=>'id customer_id session_key status currency coupon_id active_customer_id created_at updated_at',
        'storefront_cart_items'=>'id cart_id variant_id quantity unit_price created_at updated_at',
        'storefront_legacy_imports'=>'user_id legacy_cart_id imported_at',
        'storefront_product_tax_classes'=>'product_id tax_class_id',
        'coupons'=>'id code discount_type discount_value min_order_amount max_discount start_date end_date usage_limit status description created_at updated_at',
        'discount_rules'=>'id name discount_type discount_value min_order_amount start_date end_date priority status conditions created_at updated_at',
        'shipping_methods'=>'id name code description status created_at updated_at',
        'shipments'=>'id order_id shipping_method_id carrier tracking_number status shipped_at delivered_at created_at updated_at',
        'shipping_zones'=>'id name country_code state postal_pattern status created_at updated_at',
        'shipping_rates'=>'id shipping_method_id shipping_zone_id min_weight max_weight rate free_shipping_threshold status created_at updated_at',
        'tax_classes'=>'id name description status created_at updated_at',
        'tax_rates'=>'id tax_class_id country_code state tax_name rate status created_at updated_at',
        'payment_methods'=>'id name code provider mode min_amount max_amount sort_order description status created_at updated_at',
        'orders'=>'id order_number customer_id status subtotal discount_amount tax_amount shipping_amount grand_total currency billing_snapshot shipping_snapshot created_at updated_at',
        'order_items'=>'id order_id product_id variant_id sku product_name quantity unit_price discount_amount tax_amount line_total created_at updated_at',
        'order_status_history'=>'id order_id old_status new_status comment admin_id created_at updated_at',
        'coupon_usage'=>'id coupon_id customer_id order_id discount_amount created_at updated_at',
        'payment_transactions'=>'id order_id payment_method_id provider transaction_reference amount currency status processed_at created_at updated_at',
        'inventory_transactions'=>'id variant_id movement delta stock_before stock_after reference_type reference_id reason admin_id created_at updated_at',
        'storefront_gateway_orders'=>'order_id gateway_order_id payment_id created_at'
    ];
    $sql = file_get_contents(__DIR__.'/storefront-commerce.sql');
    preg_match_all('/CREATE TABLE IF NOT EXISTS ([a-z_]+)/i', $sql, $created);
    $optionalBefore = array_flip($created[1]);
    $errors = [];
    foreach ($required as $table => $list) {
        $meta = sfOne($conn, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        if (!$meta) {
            if ($after || !isset($optionalBefore[$table])) $errors[] = "$table is missing";
            continue;
        }
        if (strtoupper((string)$meta['ENGINE']) !== 'INNODB') $errors[] = "$table must use InnoDB";
        $columns = sfRows($conn, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        $found = array_column($columns, null, 'COLUMN_NAME');
        $missing = array_diff(explode(' ', $list), array_keys($found));
        if ($missing) $errors[] = "$table missing columns: ".implode(', ', $missing);
    }
    $unique = [
        'customers'=>[['email']], 'storefront_customer_links'=>[['user_id'],['customer_id']],
        'storefront_carts'=>[['active_customer_id'],['session_key']],
        'storefront_cart_items'=>[['cart_id','variant_id']],
        'storefront_legacy_imports'=>[['user_id','legacy_cart_id']],
        'orders'=>[['order_number']], 'coupon_usage'=>[['coupon_id','order_id']],
        'payment_transactions'=>[['provider','transaction_reference']],
        'storefront_gateway_orders'=>[['order_id'],['gateway_order_id'],['payment_id']]
    ];
    foreach ($unique as $table=>$keys) {
        $indexes = sfRows($conn, 'SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX', [$table]);
        if (!$indexes && !$after && isset($optionalBefore[$table])) continue;
        $actual = [];
        foreach ($indexes as $idx) $actual[$idx['INDEX_NAME']][] = $idx['COLUMN_NAME'];
        foreach ($keys as $key) if (!in_array($key, $actual, true)) $errors[] = "$table needs a unique index on (".implode(',', $key).")";
    }
    if ($errors) {
        foreach ($errors as $error) fwrite(STDERR, "ERROR: $error\n");
        exit(1);
    }
    echo $after ? "Required tables, columns and checked indexes are present.\n" : "Preflight passed. Review existing schema and backup before applying SQL.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Preflight could not complete. Check database configuration and permissions.\n");
    exit(1);
}

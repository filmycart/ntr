<?php
// Uses temporary tables in a disposable MySQL database. Never run against production.
if (PHP_SAPI !== 'cli' || getenv('SF_TEST_ALLOW_CREATE') !== '1' ||
    !preg_match('/^sf_test_[a-zA-Z0-9_]+$/D', getenv('SF_TEST_DB') ?: '')) {
    exit("Use SF_TEST_ALLOW_CREATE=1 and a disposable SF_TEST_DB named sf_test_* .\n");
}
require_once __DIR__.'/../../includes/commerce/commerce.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(getenv('SF_TEST_HOST') ?: '127.0.0.1', getenv('SF_TEST_USER') ?: '',
    getenv('SF_TEST_PASSWORD') ?: '', getenv('SF_TEST_DB'), (int)(getenv('SF_TEST_PORT') ?: 3306));
$db->query('CREATE TEMPORARY TABLE product_variants (
    id BIGINT PRIMARY KEY, price DECIMAL(12,2), sale_price DECIMAL(12,2))');
$db->query('CREATE TEMPORARY TABLE today_offers (
    id BIGINT PRIMARY KEY, variant_id BIGINT UNIQUE, offer_price DECIMAL(12,2),
    status TINYINT, start_date DATE, end_date DATE)');
$db->query("INSERT INTO product_variants VALUES (1,100,90),(2,100,NULL),(3,100,90),(4,100,90),(5,100,90),(6,100,90)");
$db->query("INSERT INTO today_offers VALUES
    (1,1,80,1,DATE(UTC_TIMESTAMP()+INTERVAL 330 MINUTE),DATE(UTC_TIMESTAMP()+INTERVAL 330 MINUTE)),
    (2,2,85,1,'2000-01-01','2099-12-31'),
    (3,3,80,2,'2000-01-01','2099-12-31'),
    (4,4,80,1,'2000-01-01','2000-01-02'),
    (5,5,95,1,'2000-01-01','2099-12-31')");
$rows = sfRows($db, 'SELECT v.*,o.offer_price FROM product_variants v'.sfOfferJoin().' ORDER BY v.id');
$expected = [8000,8500,9000,9000,9000,9000];
foreach ($rows as $i => $row) {
    if (sfVariantPrice($row) !== $expected[$i]) throw new RuntimeException('Unexpected price for variant '.$row['id']);
}
echo "Offer pricing checks passed.\n";

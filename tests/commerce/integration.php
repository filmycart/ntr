<?php
// Creates tables in a new disposable database. Never point this at production.
if (PHP_SAPI !== 'cli' || getenv('SF_TEST_ALLOW_CREATE') !== '1') exit("Explicit test opt-in required.\n");
$name = getenv('SF_TEST_DB') ?: '';
if (!preg_match('/^sf_test_[a-zA-Z0-9_]+$/D', $name)) exit("Use an empty database named sf_test_*.\n");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(getenv('SF_TEST_HOST') ?: '127.0.0.1', getenv('SF_TEST_USER') ?: '',
    getenv('SF_TEST_PASSWORD') ?: '', $name, (int)(getenv('SF_TEST_PORT') ?: 3306));
$db->set_charset('utf8mb4');
if ((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetch_row()[0] !== 0) {
    throw new RuntimeException('Test database must be empty.');
}
foreach ([__DIR__.'/../../database/storefront-commerce.sql', __DIR__.'/fixtures.sql'] as $file) {
    $db->multi_query(file_get_contents($file));
    do {
        if ($result = $db->store_result()) $result->free();
    } while ($db->more_results() && $db->next_result());
}
require __DIR__.'/flow.php';

<?php
declare(strict_types=1);

// Storefront commerce uses the existing user login and the admin's catalog.

final class SfError extends RuntimeException
{
}

function sfQuery(mysqli $db, string $sql, array $args = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare database statement.');
    }
    if ($args && !$stmt->bind_param(str_repeat('s', count($args)), ...$args)) {
        throw new RuntimeException('Unable to bind database statement.');
    }
    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to execute database statement.');
    }
    return $stmt;
}

function sfRows(mysqli $db, string $sql, array $args = []): array
{
    $stmt = sfQuery($db, $sql, $args);
    try {
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } finally {
        $stmt->close();
    }
}

function sfOne(mysqli $db, string $sql, array $args = []): ?array
{
    return sfRows($db, $sql, $args)[0] ?? null;
}

function sfWrite(mysqli $db, string $sql, array $args = []): string
{
    $stmt = sfQuery($db, $sql, $args);
    try {
        return (string) $stmt->insert_id;
    } finally {
        $stmt->close();
    }
}

function sfTransaction(mysqli $db, callable $work)
{
    if (!$db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') || !$db->begin_transaction()) {
        throw new RuntimeException('Unable to start a database transaction.');
    }
    try {
        $result = $work();
        if (!$db->commit()) {
            throw new RuntimeException('Unable to commit the database transaction.');
        }
        return $result;
    } catch (Throwable $e) {
        try {
            $db->rollback();
        } catch (Throwable $rollbackError) {
            error_log('Storefront rollback failed.');
        }
        throw $e;
    }
}

function sfEscape($v): string
{
    return htmlspecialchars(is_scalar($v) ? (string) $v : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sfConfig(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value !== false ? $value : (string) ($GLOBALS['env'][$key] ?? $default);
}

function sfId($v): string
{
    if ((!is_string($v) && !is_int($v)) || (!preg_match('/^[1-9][0-9]{0,19}$/D', (string) $v) || (strlen((string) $v) === 20 && strcmp((string) $v, '18446744073709551615') > 0))) {
        throw new SfError('Invalid record ID.');
    }
    return (string) $v;
}

function sfQuantity($v): int
{
    if ((!is_string($v) && !is_int($v)) || !preg_match('/^[1-9][0-9]{0,3}$/D', (string) $v)) {
        throw new SfError('Enter a quantity between 1 and 9999.');
    }
    return (int) $v;
}
// All amounts are integer paise. The database columns use DECIMAL(12,2).
function sfMinor($v): int
{
    if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string) $v, $m)) {
        throw new SfError('Invalid monetary value in store configuration.');
    }
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}

function sfDecimal(int $v): string
{
    if ($v < 0 || $v > 999999999999) {
        throw new SfError('Order amount exceeds the supported limit.');
    }
    return intdiv($v, 100).'.'.str_pad((string) ($v % 100), 2, '0', STR_PAD_LEFT);
}

function sfMoney(int $v): string
{
    return '₹'.number_format($v / 100, 2, '.', ',');
}

function sfCsrf(): string
{
    return $_SESSION['sf_csrf'] ??= bin2hex(random_bytes(32));
}

function sfCheckCsrf($token): void
{
    if (!is_string($token) || !hash_equals(sfCsrf(), $token)) {
        throw new SfError('Your session expired. Reload the page and try again.');
    }
}

function sfFlash(string $message, bool $error = false): void
{
    $_SESSION['sf_flash'] = [$message, $error];
}

function sfTakeFlash(): ?array
{
    $flash = $_SESSION['sf_flash'] ?? null;
    unset($_SESSION['sf_flash']);
    return $flash;
}

function sfPublicError(Throwable $e): string
{
    if ($e instanceof SfError) {
        return $e->getMessage();
    }
    error_log('Storefront commerce: '.get_class($e).' '.$e->getCode().' '.$e->getMessage());
    return 'We could not complete the request. Please try again or contact the store.';
}

function sfRedirect(string $path): void
{
    header('Location: '.$path, true, 303);
    exit;
}

function sfUserId(): ?string
{
    return empty($_SESSION['login']) ? null : sfId($_SESSION['login']);
}
// Called inside a transaction when $create is true. Locking the user serializes
// customer creation, active-cart creation and guest-cart adoption.
function sfCustomer(mysqli $db, bool $create = false): ?string
{
    $uid = sfUserId();
    if (!$uid) {
        return null;
    }
    if ($create) {
        $user = sfOne($db, 'SELECT * FROM `user` WHERE id=? FOR UPDATE', [$uid]);
        if (!$user) {
            throw new SfError('Please sign in again.');
        }
    }
    $link = sfOne($db, 'SELECT customer_id FROM storefront_customer_links WHERE user_id=?', [$uid]);
    if ($link) {
        $customer = sfOne($db, 'SELECT id,status FROM customers WHERE id=?', [$link['customer_id']]);
        if (!$customer || (int) $customer['status'] !== 1) {
            throw new SfError('Your customer account is unavailable. Contact the store.');
        }
        return (string) $customer['id'];
    }
    if (!$create) {
        return null;
    }
    $email = trim((string) ($user['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new SfError('A valid account email is required.');
    }
    if (sfOne($db, 'SELECT id FROM customers WHERE email=?', [$email])) {
        throw new SfError('Your customer profile needs to be linked by the store before checkout.');
    }
    $name = trim((string) ($user['name'] ?? ''));
    $parts = preg_split('/\s+/', $name, 2) ?: [];
    $first = mb_substr($parts[0] ?? 'Customer', 0, 100, 'UTF-8');
    $last = isset($parts[1]) ? mb_substr($parts[1], 0, 100, 'UTF-8') : null;
    $phone = mb_substr((string) ($user['mobile_number'] ?? ''), 0, 30, 'UTF-8') ?: null;
    $cid = sfWrite($db, 'INSERT INTO customers (first_name,last_name,email,phone,status) VALUES (?,?,?,?,1)', [$first, $last, $email, $phone]);
    sfWrite($db, 'INSERT INTO storefront_customer_links (user_id,customer_id) VALUES (?,?)', [$uid, $cid]);
    return $cid;
}

function sfGuestKey(): ?string
{
    $token = $_SESSION['sf_cart_token'] ?? null;
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? hash('sha256', $token) : null;
}

function sfCart(mysqli $db, bool $create = false, bool $lock = false): ?array
{
    $suffix = $lock ? ' FOR UPDATE' : '';
    $uid = sfUserId();
    $key = sfGuestKey();
    if ($uid) {
        $cid = sfCustomer($db, $create);
        if (!$cid) {
            return null;
        }
        $cart = sfOne($db, "SELECT * FROM storefront_carts WHERE customer_id=? AND status='active'".$suffix, [$cid]);
        if (!$cart && $create) {
            $id = sfWrite($db, "INSERT INTO storefront_carts (customer_id,status,currency) VALUES (?,'active','INR')", [$cid]);
            $cart = sfOne($db, 'SELECT * FROM storefront_carts WHERE id=?'.$suffix, [$id]);
        }
        if ($lock && $cart && $key) {
            $guest = sfOne($db, "SELECT * FROM storefront_carts WHERE session_key=? AND customer_id IS NULL AND status='active'".$suffix, [$key]);
            if ($guest && $guest['id'] !== $cart['id']) {
                foreach (sfRows($db, 'SELECT * FROM storefront_cart_items WHERE cart_id=? ORDER BY id', [$guest['id']]) as $item) {
                    $existing = sfOne($db, 'SELECT quantity FROM storefront_cart_items WHERE cart_id=? AND variant_id=?', [$cart['id'], $item['variant_id']]);
                    $qty = (int) $item['quantity'] + (int) ($existing['quantity'] ?? 0);
                    if ($qty > 9999) {
                        throw new SfError('A merged cart quantity exceeds the limit.');
                    }
                    sfWrite($db, 'INSERT INTO storefront_cart_items (cart_id,variant_id,quantity,unit_price) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)', [$cart['id'], $item['variant_id'], $qty, $item['unit_price']]);
                }
                if ($cart['coupon_id'] === null && $guest['coupon_id'] !== null) {
                    sfWrite($db, 'UPDATE storefront_carts SET coupon_id=? WHERE id=?', [$guest['coupon_id'], $cart['id']]);
                    $cart['coupon_id'] = $guest['coupon_id'];
                }
                sfWrite($db, "UPDATE storefront_carts SET status='abandoned',session_key=NULL WHERE id=?", [$guest['id']]);
            }
        }
        return $cart;
    }
    if (!$key && $create) {
        $_SESSION['sf_cart_token'] = bin2hex(random_bytes(32));
        $key = sfGuestKey();
    }
    if (!$key) {
        return null;
    }
    $cart = sfOne($db, "SELECT * FROM storefront_carts WHERE session_key=? AND customer_id IS NULL AND status='active'".$suffix, [$key]);
    if (!$cart && $create) {
        $id = sfWrite($db, "INSERT INTO storefront_carts (session_key,status,currency) VALUES (?,'active','INR')", [$key]);
        $cart = sfOne($db, 'SELECT * FROM storefront_carts WHERE id=?'.$suffix, [$id]);
    }
    return $cart;
}

function sfAdoptGuest(mysqli $db): void
{
    if (sfUserId() && sfGuestKey()) {
        sfTransaction($db, fn() => sfCart($db, true, true));
        unset($_SESSION['sf_cart_token']);
    }
}

// Shared by catalogue and checkout. Dates are inclusive in India time.
function sfOfferJoin(): string
{
    return ' LEFT JOIN today_offers o ON o.variant_id=v.id AND o.status=1
        AND DATE(UTC_TIMESTAMP() + INTERVAL 330 MINUTE) BETWEEN o.start_date AND o.end_date
        AND o.offer_price>0 AND o.offer_price<COALESCE(v.sale_price,v.price) ';
}

function sfVariantPrice(array $v): int
{
    $base = sfMinor($v['sale_price'] !== null && $v['sale_price'] !== '' ? $v['sale_price'] : $v['price']);
    return isset($v['offer_price']) ? min($base, sfMinor($v['offer_price'])) : $base;
}

function sfVariant(mysqli $db, string $id, bool $lock = false): ?array
{
    return sfOne($db, 'SELECT v.*,o.offer_price,p.name AS product_name,p.status AS product_status,p.weight,
        (SELECT i.image FROM product_images i WHERE i.product_id=p.id ORDER BY i.is_primary DESC,i.id LIMIT 1) AS image
        FROM product_variants v JOIN product p ON p.id=v.product_id'.sfOfferJoin().
        ' WHERE v.id=?'.($lock ? ' FOR UPDATE' : ''), [$id]);
}

function sfLines(mysqli $db, string $cartId, bool $lock = false): array
{
    $items = sfRows($db, 'SELECT * FROM storefront_cart_items WHERE cart_id=? ORDER BY variant_id'.($lock ? ' FOR UPDATE' : ''), [$cartId]);
    $lines = [];
    foreach ($items as $item) {
        $v = sfVariant($db, (string) $item['variant_id'], $lock);
        $valid = $v && (int) $v['status'] === 1 && (int) $v['product_status'] === 1;
        $price = $valid ? sfVariantPrice($v) : sfMinor($item['unit_price']);
        $qty = (int) $item['quantity'];
        $lines[] = ['item' => $item, 'variant' => $v, 'available' => $valid && (int) $v['stock'] >= $qty,
            'price' => $price, 'quantity' => $qty, 'total' => $price * $qty];
    }
    return $lines;
}

function sfSubtotal(array $lines): int
{
    $sum = 0;
    foreach ($lines as $line) {
        $sum += $line['total'];
        if ($sum > 999999999999) {
            throw new SfError('Cart total exceeds the supported limit.');
        }
    }
    return $sum;
}

function sfAddLocked(mysqli $db, string $variantId, int $qty, ?string $productId = null): void
{
    $cart = sfCart($db, true, true);
    $v = sfVariant($db, $variantId, true);
    if (!$v || (int) $v['status'] !== 1 || (int) $v['product_status'] !== 1 ||
        ($productId !== null && (string) $v['product_id'] !== $productId)) {
        throw new SfError('This variant is unavailable.');
    }
    $existing = sfOne($db, 'SELECT quantity FROM storefront_cart_items WHERE cart_id=? AND variant_id=?', [$cart['id'], $variantId]);
    $newQty = $qty + (int) ($existing['quantity'] ?? 0);
    if ($newQty > 9999 || $newQty > (int) $v['stock']) {
        throw new SfError('The requested quantity exceeds available stock.');
    }
    sfWrite($db, 'INSERT INTO storefront_cart_items (cart_id,variant_id,quantity,unit_price) VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),unit_price=VALUES(unit_price)',
        [$cart['id'], $variantId, $newQty, sfDecimal(sfVariantPrice($v))]);
}

function sfAdd(mysqli $db, string $variantId, int $qty, ?string $productId = null): void
{
    sfTransaction($db, fn() => sfAddLocked($db, $variantId, $qty, $productId));
}

function sfChange(mysqli $db, string $itemId, ?int $qty): void
{
    sfTransaction($db, function () use ($db, $itemId, $qty) {
        $cart = sfCart($db, false, true);
        if (!$cart) {
            throw new SfError('Cart not found.');
        }
        $item = sfOne($db, 'SELECT * FROM storefront_cart_items WHERE id=? AND cart_id=? FOR UPDATE', [$itemId, $cart['id']]);
        if (!$item) {
            throw new SfError('Cart item not found.');
        }
        if ($qty === null) {
            sfWrite($db, 'DELETE FROM storefront_cart_items WHERE id=? AND cart_id=?', [$itemId, $cart['id']]);
        } else {
            $v = sfVariant($db, (string) $item['variant_id'], true);
            if (!$v || (int) $v['status'] !== 1 || (int) $v['product_status'] !== 1 || $qty > (int) $v['stock']) {
                throw new SfError('The requested quantity is unavailable.');
            }
            sfWrite($db, 'UPDATE storefront_cart_items SET quantity=?,unit_price=? WHERE id=? AND cart_id=?',
                [$qty, sfDecimal(sfVariantPrice($v)), $itemId, $cart['id']]);
        }
    });
}

function sfImage(?string $filename): string
{
    if (!$filename || basename($filename) !== $filename || !preg_match('/^[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp)$/iD', $filename)) {
        return '';
    }
    return 'admin/image/products/'.rawurlencode($filename);
}

function sfVariants(mysqli $db, string $productId): array
{
    $variants = sfRows($db, 'SELECT v.*,o.offer_price FROM product_variants v'.sfOfferJoin().
        ' WHERE v.product_id=? AND v.status=1 ORDER BY v.id', [$productId]);
    foreach ($variants as &$v) {
        $attrs = sfRows($db, 'SELECT a.name,av.value FROM variant_attribute_values x
            JOIN attributes a ON a.id=x.attribute_id
            JOIN attribute_values av ON av.id=x.attribute_value_id AND av.attribute_id=x.attribute_id
            WHERE x.variant_id=? ORDER BY a.id', [$v['id']]);
        $v['label'] = implode(', ', array_map(fn($a) => $a['name'].': '.$a['value'], $attrs)) ?: $v['sku'];
    }
    unset($v);
    return $variants;
}

// Legacy rows are imported only on request and only when one active variant matches.
function sfLegacyRows(mysqli $db): array
{
    $uid = sfUserId();
    if (!$uid) {
        return [];
    }
    $column = sfOne($db, "SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cart' AND COLUMN_NAME='user_id'");
    if (!$column) {
        return [];
    }
    return sfRows($db, 'SELECT c.* FROM cart c LEFT JOIN storefront_legacy_imports i
        ON i.user_id=c.user_id AND i.legacy_cart_id=c.id WHERE c.user_id=? AND i.legacy_cart_id IS NULL ORDER BY c.id', [$uid]);
}

function sfImportLegacy(mysqli $db): array
{
    $uid = sfUserId();
    if (!$uid) {
        throw new SfError('Sign in to import your old cart.');
    }
    $rows = sfLegacyRows($db);
    $imported = 0;
    foreach ($rows as $row) {
        try {
            sfTransaction($db, function () use ($db, $uid, $row) {
                // sfAddLocked locks the user and active cart before changing items.
                $productId = sfId($row['product_id']);
                $qty = sfQuantity($row['num_product']);
                $matches = [];
                foreach (sfVariants($db, $productId) as $variant) {
                    $attrs = sfRows($db, 'SELECT a.name,av.value FROM variant_attribute_values x
                        JOIN attributes a ON a.id=x.attribute_id JOIN attribute_values av
                        ON av.id=x.attribute_value_id AND av.attribute_id=x.attribute_id WHERE x.variant_id=?', [$variant['id']]);
                    $values = [];
                    foreach ($attrs as $attr) {
                        $values[strtolower(trim($attr['name']))] = strtolower(trim($attr['value']));
                    }
                    $size = strtolower(trim((string) ($row['size'] ?? '')));
                    $color = strtolower(trim((string) ($row['color'] ?? '')));
                    if ($size !== '' && ($values['size'] ?? '') !== $size) {
                        continue;
                    }
                    if ($color !== '' && ($values['color'] ?? $values['colour'] ?? '') !== $color) {
                        continue;
                    }
                    $matches[] = $variant['id'];
                }
                if (count($matches) !== 1) {
                    throw new SfError('No unique matching variant.');
                }
                $cart = sfCart($db, true, true);
                if (sfOne($db, 'SELECT legacy_cart_id FROM storefront_legacy_imports WHERE user_id=? AND legacy_cart_id=?', [$uid, $row['id']])) {
                    throw new SfError('Already imported.');
                }
                // sfAddLocked obtains the same cart lock within this transaction.
                sfAddLocked($db, (string) $matches[0], $qty, $productId);
                sfWrite($db, 'INSERT INTO storefront_legacy_imports (user_id,legacy_cart_id) VALUES (?,?)', [$uid, $row['id']]);
            });
            $imported++;
        } catch (SfError $e) {
            // Leave unmatched, unavailable and already imported rows untouched.
        }
    }
    return [$imported, count($rows) - $imported];
}

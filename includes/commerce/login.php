<?php
require_once __DIR__.'/commerce.php';
function sfLogin(mysqli $db, $email, $password, bool $cartPage): ?string {
    if (!is_string($email) || !is_string($password) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) return 'Invalid email or password.';
    $rows = sfRows($db, 'SELECT * FROM `user` WHERE email=? LIMIT 2', [trim($email)]);
    if (count($rows) !== 1) return 'Invalid email or password.';
    $user = $rows[0];
    $stored = (string)$user['password'];
    $info = password_get_info($stored);
    $valid = ($info['algo'] ?? null) !== null ? password_verify($password, $stored) : hash_equals($stored, $password);
    if (!$valid) return 'Invalid email or password.';
    session_regenerate_id(true);
    $_SESSION['login'] = (string)$user['id'];
    unset($_SESSION['sf_checkout'], $_SESSION['sf_last_order_id'], $_SESSION['cart_id'], $_SESSION['num_product'],
        $_SESSION['size_p'], $_SESSION['color_p']);
    $hadGuestCart = sfGuestKey() !== null;
    if ($hadGuestCart) {
        try { sfAdoptGuest($db); }
        catch (Throwable $e) { sfFlash(sfPublicError($e), true); }
    }
    sfRedirect($cartPage || $hadGuestCart ? 'shoping-cart.php' : 'index.php');
    return null;
}

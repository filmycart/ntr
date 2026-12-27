<?php
require_once __DIR__.'/site_connection.php';
unset($_SESSION['login'], $_SESSION['sf_cart_token'], $_SESSION['sf_checkout'], $_SESSION['sf_last_order_id'], $_SESSION['sf_csrf']);
session_regenerate_id(true);
header('Location: login_home.php', true, 303);
exit;

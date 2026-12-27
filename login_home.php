<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/login.php';
$ntError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        $ntError = sfLogin($conn, $_POST['email'] ?? '', $_POST['password'] ?? '', defined('NT_CART_LOGIN'));
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
$ntFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-account-page">
  <section class="nt-form-panel">
    <span class="nt-kicker">YOUR ACCOUNT</span><h1>Login</h1>
    <?php if ($ntFlash): ?><p class="alert alert-info" role="status"><?= sfEscape($ntFlash[0]) ?></p><?php endif; ?>
    <?php if ($ntError): ?><p class="alert alert-danger" role="alert"><?= sfEscape($ntError) ?></p><?php endif; ?>
    <form method="post" class="nt-form">
      <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
      <label>Email<input type="email" name="email" autocomplete="email" required maxlength="254"></label>
      <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
      <button class="nt-button" name="login" type="submit">Login</button>
    </form>
    <div class="nt-form-links"><a href="forgot.php">Forgot password?</a><a href="register.php">Create account</a></div>
  </section>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
if (!sfUserId()) sfRedirect('login_home.php');
$ntUser = sfOne($conn,'SELECT id,name,email,mobile_number,password FROM `user` WHERE id=?',[sfUserId()]);
if (!$ntUser) { unset($_SESSION['login']); sfRedirect('login_home.php'); }
$ntError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $stored = (string)$ntUser['password'];
        $info = password_get_info($stored);
        $valid = ($info['algo'] ?? null) !== null ? password_verify($current,$stored) : hash_equals($stored,$current);
        if (!$valid) throw new SfError('Current password is incorrect.');
        if (($_POST['action'] ?? '') === 'profile') {
            $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
            $mobile = trim(is_string($_POST['mobile'] ?? null) ? $_POST['mobile'] : '');
            if (!$name || strlen($name)>100 || !preg_match('/^[0-9+ -]{10,20}$/D',$mobile)) throw new SfError('Enter a valid name and mobile number.');
            if (sfOne($conn,'SELECT id FROM `user` WHERE mobile_number=? AND id<>? LIMIT 1',[$mobile,sfUserId()]))
                throw new SfError('This mobile number is already registered.');
            sfWrite($conn,'UPDATE `user` SET name=?,mobile_number=? WHERE id=?',[$name,$mobile,sfUserId()]);
        } elseif (($_POST['action'] ?? '') === 'password') {
            $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            if (strlen($new)<8 || strlen($new)>72 || $new !== ($_POST['confirm'] ?? null)) throw new SfError('Use matching passwords between 8 and 72 bytes.');
            sfWrite($conn,'UPDATE `user` SET password=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),sfUserId()]);
            session_regenerate_id(true);
        } else throw new SfError('Invalid account action.');
        sfFlash('Account updated.');
        sfRedirect('my_profile.php');
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
$ntFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-account-page"><section class="nt-form-panel">
  <span class="nt-kicker">YOUR ACCOUNT</span><h1>My profile</h1>
  <?php if ($ntError): ?><p class="alert alert-danger" role="alert"><?= sfEscape($ntError) ?></p><?php endif; ?>
  <?php if ($ntFlash): ?><p class="alert alert-success" role="status"><?= sfEscape($ntFlash[0]) ?></p><?php endif; ?>
  <form method="post" class="nt-form">
    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>"><input type="hidden" name="action" value="profile">
    <label>Name<input name="name" value="<?= sfEscape($ntUser['name']) ?>" maxlength="100" required></label>
    <label>Email<input type="email" value="<?= sfEscape($ntUser['email']) ?>" disabled></label>
    <label>Mobile<input type="tel" name="mobile" value="<?= sfEscape($ntUser['mobile_number']) ?>" maxlength="20" required></label>
    <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
    <button class="nt-button">Save profile</button>
  </form>
  <details class="nt-password-details"><summary>Change password</summary>
    <form method="post" class="nt-form">
      <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>"><input type="hidden" name="action" value="password">
      <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
      <label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
      <label>Confirm password<input type="password" name="confirm" autocomplete="new-password" minlength="8" maxlength="72" required></label>
      <button class="nt-button">Update password</button>
    </form>
  </details>
  <div class="nt-form-links"><a href="order-list.php">My orders</a><a href="logouts.php">Logout</a></div>
</section></main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
$ntError = null;
$ntNotice = null;
$ntReset = $_SESSION['nt_reset'] ?? null;
if ($ntReset && $ntReset['expires'] < time()) { unset($_SESSION['nt_reset']); $ntReset = null; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        if (($_POST['action'] ?? '') === 'request') {
            if (($_SESSION['nt_reset_sent'] ?? 0) > time()-60) throw new SfError('Please wait a minute before requesting another code.');
            $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new SfError('Enter a valid email address.');
            $user = sfOne($conn,'SELECT id FROM `user` WHERE email=? LIMIT 1',[$email]);
            $code = (string)random_int(100000,999999);
            $_SESSION['nt_reset_sent'] = time();
            $_SESSION['nt_reset'] = ['id'=>$user['id'] ?? null,'hash'=>hash('sha256',$code),'expires'=>time()+600,'attempts'=>0];
            $ntReset = $_SESSION['nt_reset'];
            if ($user) {
                // Configure PHP's mail transport for delivery in production.
                if (!@mail($email,'Nachiyaar Traders password reset','Your reset code is '.$code.'. It expires in 10 minutes.')) {
                    error_log('Storefront reset email delivery failed.');
                    $_SESSION['nt_reset']['id'] = null;
                    $ntReset = $_SESSION['nt_reset'];
                }
            }
            $ntNotice = 'If the email is registered, a reset code has been sent.';
        } elseif (($_POST['action'] ?? '') === 'reset') {
            if (!$ntReset || $ntReset['expires'] < time() || $ntReset['attempts'] >= 5) throw new SfError('Request a new reset code.');
            $_SESSION['nt_reset']['attempts']++;
            $code = is_string($_POST['code'] ?? null) ? $_POST['code'] : '';
            if (!$ntReset['id'] || !hash_equals($ntReset['hash'],hash('sha256',$code))) throw new SfError('Invalid reset code.');
            $new = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (strlen($new)<8 || strlen($new)>72 || $new !== ($_POST['confirm'] ?? null)) throw new SfError('Use matching passwords between 8 and 72 bytes.');
            sfWrite($conn,'UPDATE `user` SET password=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$ntReset['id']]);
            unset($_SESSION['nt_reset'],$_SESSION['nt_reset_sent']);
            sfFlash('Password updated. Please log in.');
            sfRedirect('login_home.php');
        }
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-account-page"><section class="nt-form-panel">
  <span class="nt-kicker">ACCOUNT RECOVERY</span><h1>Reset password</h1>
  <?php if ($ntError): ?><p class="alert alert-danger" role="alert"><?= sfEscape($ntError) ?></p><?php endif; ?>
  <?php if ($ntNotice): ?><p class="alert alert-info" role="status"><?= sfEscape($ntNotice) ?></p><?php endif; ?>
  <form method="post" class="nt-form">
    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>"><input type="hidden" name="action" value="request">
    <label>Registered email<input name="email" type="email" autocomplete="email" required maxlength="254"></label>
    <button class="nt-button">Send reset code</button>
  </form>
  <?php if ($ntReset): ?>
  <hr><form method="post" class="nt-form">
    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>"><input type="hidden" name="action" value="reset">
    <label>Reset code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required></label>
    <label>New password<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
    <label>Confirm password<input name="confirm" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
    <button class="nt-button">Update password</button>
  </form>
  <?php endif; ?>
  <div class="nt-form-links"><a href="login_home.php">Back to login</a></div>
</section></main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

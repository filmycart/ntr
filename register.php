<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
$ntError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
        $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        $mobile = trim(is_string($_POST['mobile'] ?? null) ? $_POST['mobile'] : '');
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if ($name === '' || strlen($name)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 ||
            !preg_match('/^[0-9+ -]{10,20}$/D',$mobile)) throw new SfError('Enter a valid name, email and mobile number.');
        if (strlen($password)<8 || strlen($password)>72 || $password !== ($_POST['confirm'] ?? null))
            throw new SfError('Use matching passwords between 8 and 72 bytes.');
        if (sfOne($conn,'SELECT id FROM `user` WHERE email=? OR mobile_number=? LIMIT 1',[$email,$mobile]))
            throw new SfError('This email or mobile number is already registered.');
        sfWrite($conn,'INSERT INTO `user` (name,email,mobile_number,password) VALUES (?,?,?,?)',
            [$name,$email,$mobile,password_hash($password,PASSWORD_DEFAULT)]);
        sfFlash('Account created. You can now log in.');
        sfRedirect('login_home.php?created=1');
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-account-page"><section class="nt-form-panel">
  <span class="nt-kicker">NEW ACCOUNT</span><h1>Register</h1>
  <?php if ($ntError): ?><p class="alert alert-danger" role="alert"><?= sfEscape($ntError) ?></p><?php endif; ?>
  <form method="post" class="nt-form">
    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
    <label>Full name<input name="name" autocomplete="name" maxlength="100" required></label>
    <label>Email<input name="email" type="email" autocomplete="email" maxlength="254" required></label>
    <label>Mobile number<input name="mobile" type="tel" autocomplete="tel" maxlength="20" required></label>
    <label>Password<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
    <label>Confirm password<input name="confirm" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
    <button class="nt-button" type="submit">Create account</button>
  </form><div class="nt-form-links"><a href="login_home.php">Already registered? Login</a></div>
</section></main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

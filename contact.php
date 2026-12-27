<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
$ntSeller = ($_GET['subject'] ?? '') === 'seller';
$ntError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
        $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        $msg = trim(is_string($_POST['msg'] ?? null) ? $_POST['msg'] : '');
        if (!$name || strlen($name)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 || !$msg || strlen($msg)>500)
            throw new SfError('Enter a valid name, email and message (up to 500 characters).');
        if ($ntSeller) {
            if (strlen($msg)>484) throw new SfError('Keep seller messages within 484 characters.');
            $msg = 'Seller inquiry: '.$msg;
        }
        sfWrite($conn,'INSERT INTO contact (name,email,msg,time) VALUES (?,?,?,NOW())',[$name,$email,$msg]);
        sfFlash('Your message has been submitted.');
        sfRedirect('contact.php'.($ntSeller ? '?subject=seller' : ''));
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
$ntFlash = sfTakeFlash();
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-account-page"><section class="nt-form-panel">
  <span class="nt-kicker">GET IN TOUCH</span><h1><?= $ntSeller ? 'Sell with us' : 'Contact us' ?></h1>
  <?php if ($ntFlash): ?><p class="alert alert-success" role="status"><?= sfEscape($ntFlash[0]) ?></p><?php endif; ?>
  <?php if ($ntError): ?><p class="alert alert-danger" role="alert"><?= sfEscape($ntError) ?></p><?php endif; ?>
  <form method="post" class="nt-form">
    <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
    <label>Name<input name="name" autocomplete="name" maxlength="100" required></label>
    <label>Email<input name="email" type="email" autocomplete="email" maxlength="254" required></label>
    <label>Message<textarea name="msg" rows="5" maxlength="500" required></textarea></label>
    <button class="nt-button" type="submit">Send message</button>
  </form>
  <?php if (!empty($contactEmail)): ?><p>Support <a href="mailto:<?= sfEscape($contactEmail) ?>"><?= sfEscape($contactEmail) ?></a></p><?php endif; ?>
</section></main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
$ntAbout = sfOne($conn,'SELECT * FROM about LIMIT 1');
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb"><a href="index.php">Home</a> / About</nav>
  <article class="nt-reading"><span class="nt-kicker">OUR STORE</span>
    <h1>About <?= sfEscape($siteName ?: 'Nachiyaar Traders') ?></h1>
    <div><?= ntArticleText($ntAbout['story_detail'] ?? '') ?></div>
    <p><a class="nt-button" href="contact.php">Contact us</a></p>
  </article>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

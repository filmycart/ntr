<script>
  document.addEventListener('DOMContentLoaded', function () {
    const dialog = document.getElementById('nt-location-dialog');
    if (!dialog) return;

    // Close automatically on page load
    if (dialog.open) {
        dialog.close();
    }

    // Fix close icon
    dialog.querySelector('[data-nt-close]')?.addEventListener('click', function (event) {
        event.preventDefault();
        dialog.close();
    });
  });

  document.addEventListener('DOMContentLoaded', function () {
    const dialog = document.getElementById('nt-location-dialog');

    if (!dialog) return;

    dialog.querySelectorAll('[data-nt-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            dialog.close();
        });
    });
  });
</script>
<footer class="nt-footer">
  <div class="nt-shell nt-footer-grid">
    <div><h2><?= sfEscape($siteName ?: 'Nachiyaar Traders') ?></h2><p>Explore our catalogue and manage your orders online.</p></div>
    <div><h3>Shop</h3><a href="product.php">All products</a><a href="product.php?sort=offers">Today's offers</a><a href="shoping-cart.php">Shopping cart</a></div>
    <div><h3>Account</h3><a href="my_profile.php">My profile</a><a href="order-list.php">My orders</a><a href="contact.php?subject=seller">Sell with us</a></div>
    <div><h3>Help</h3><a href="contact.php">Contact us</a><a href="about.php">About us</a><a href="blog.php">Store journal</a>
      <?php if (!empty($contactEmail)): ?><a href="mailto:<?= sfEscape($contactEmail) ?>"><?= sfEscape($contactEmail) ?></a><?php endif; ?>
      <?php if (!empty($contactPhone)): ?><a href="tel:<?= sfEscape($contactPhone) ?>"><?= sfEscape($contactPhone) ?></a><?php endif; ?>
      <?php
      if (isset($menus)) {
        foreach (['Policy','Help','About'] as $group) {
          foreach (getMenuByCode($menus, 'footer', $group) as $item) {
            echo '<a href="'.menuEscape(getMenuUrl($item)).'">'.sfEscape($item['label']).'</a>';
          }
        }
      }
      ?>
    </div>
  </div>
  <div class="nt-shell nt-footer-copy">© <?= date('Y') ?> <?= sfEscape($footerCopyright ?: ($siteName ?: 'Nachiyaar Traders')) ?></div>
</footer>

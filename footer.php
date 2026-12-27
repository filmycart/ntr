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
<?php
    $policyMenus = getMenuByCode($menus, 'footer', 'Policy');

    $policyItems = array();
    foreach($policyMenus as $policyMenuVal){
      $policyItems[$policyMenuVal['group']][] = $policyMenuVal;
    }

    $helpMenus = getMenuByCode($menus, 'footer', 'Help');

    $helpItems = array();
    foreach($helpMenus as $helpMenusVal){
      $helpItems[$helpMenusVal['group']][] = $helpMenusVal;
    }

    $pageMenus = getMenuByCode($menus, 'footer','CMS');

    $pageItems = array();
    foreach($pageMenus as $pageMenusVal){
      $pageItems[$pageMenusVal['group']][] = $pageMenusVal;
    }
?>
<style>
  .nt-footer .nt-footer-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 24px;
      align-items: start;
  }

  .nt-footer .nt-footer-grid > div {
      min-width: 0;
      width: 100%;
      box-sizing: border-box;
  }

  .nt-footer ul {
      list-style: none;
      padding: 0;
      margin: 0 0 16px;
  }

  .nt-footer li {
      margin-bottom: 8px;
  }

  .nt-footer a {
      overflow-wrap: anywhere;
      white-space: normal;
  }

  /* Tablet */
  @media (max-width: 991px) {
      .nt-footer .nt-footer-grid {
          grid-template-columns: repeat(2, minmax(0, 1fr));
      }
  }

  /* Mobile */
  @media (max-width: 575px) {
      .nt-footer .nt-footer-grid {
          grid-template-columns: minmax(0, 1fr);
          gap: 20px;
      }
  }
</style>  
<footer class="nt-footer">
    <div class="nt-shell nt-footer-grid">
        <div class="nt-footer-policy">
          <?php 
            foreach ($policyItems as $group => $policyItemsVal) { 
          ?>
              <h4 class="stext-301"><?= htmlspecialchars($group) ?></h4>
              <ul>
                  <?php foreach ($policyItemsVal as $item) { ?>
                      <li>
                          <a href="page.php?slug=<?= urlencode($item['page_slug']) ?>" class="stext-107 cl7 hov-cl1 trans-04">
                              <?=htmlspecialchars($item['label'])?>
                          </a>
                      </li>
                  <?php } ?>
              </ul>
          <?php 
            }
          ?>    
        </div>  

        <!-- Account -->
        <div>
            <?php
              $accountItems = [
                  'My Profile'  => 'my_profile.php',
                  'My Orders'   => 'order-list.php',
                  'Sell With Us'=> 'contact.php?subject=seller',
              ];
            ?>
            <h4 class="stext-301">Account</h4>
            <ul class="account-menu">
                <?php 
                  foreach ($accountItems as $label => $url) { 
                ?>
                    <li>
                        <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="stext-107 cl7 hov-cl1 trans-04">
                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    </li>
                <?php 
                  }
                ?>
            </ul>
        </div>

        <!-- Help -->
        <div>
            <?php 
              foreach ($pageItems as $group => $pageItemsVal) { 
            ?>
                <h4 class="stext-301"><?=htmlspecialchars($group)?></h4>
                <ul>
                    <?php foreach ($pageItemsVal as $item) { ?>
                        <li>
                            <a href="page.php?slug=<?= urlencode($item['page_slug']) ?>" class="stext-107 cl7 hov-cl1 trans-04">
                                <?= htmlspecialchars($item['label']) ?>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            <?php 
              }
            ?>
            <ul>
              <li>  
                <a href="contact.php" class="stext-107 cl7 hov-cl1 trans-04">Contact Us</a>
              </li>
              <li>
                <a href="blog.php" class="stext-107 cl7 hov-cl1 trans-04">Blog</a>
              </li>
            </ul>    
        </div>
        <!-- Contact Info -->
        <div>
            <h4 class="stext-301">Contacts</h4>
            <?php if (!empty($contactEmail)){ ?>
                <a href="mailto:<?= sfEscape($contactEmail) ?>">
                    <?=sfEscape($contactEmail) ?>
                </a>
            <?php } ?>
            <?php if (!empty($contactPhone)){ ?>
                <a href="tel:<?= sfEscape($contactPhone) ?>">
                    <?=sfEscape($contactPhone) ?>
                </a>
            <?php } ?>
            <?php if (!empty($contactAddress)){ ?>
                <?=sfEscape($contactAddress)?>
            <?php } ?>
        </div>       
    </div>
    <!-- Copyright -->
    <div class="nt-shell nt-footer-copy">
        &copy; <?= date('Y') ?>
        <?= sfEscape($footerCopyright ?: ($siteName ?: 'Nachiyaar Traders')) ?>
    </div>
</footer>

	<?php
		$menus = getMenus($conn);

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

		$pageMenus = getMenuByCode($menus, 'footer','About');

		$pageItems = array();
		foreach($pageMenus as $pageMenusVal){
			$pageItems[$pageMenusVal['group']][] = $pageMenusVal;
		}
	?>
	<!-- Footer -->
	<footer class="bg3 p-t-75 p-b-32">
		<div class="container">
			<div class="row">
				<div class="col-sm-6 col-lg-3 p-b-50">
					<?php 
						foreach ($policyItems as $group => $policyItemsVal) { 
					?>
				    	<h4 class="stext-301 cl0 p-b-30"><?= htmlspecialchars($group) ?></h4>
					    <ul>
					        <?php foreach ($policyItemsVal as $item) { ?>
					            <li class="p-b-10">
					                <a href="<?= menuEscape(getMenuUrl($item)) ?>" class="stext-107 cl7 hov-cl1 trans-04">
					                    <?= htmlspecialchars($item['label']) ?>
					                </a>
					            </li>
					        <?php } ?>
					    </ul>
					<?php 
						}
					?>
				</div>
				<div class="col-sm-6 col-lg-3 p-b-50">
					<h4 class="stext-301 cl0 p-b-30">
						CONTACTS
					</h4>
					<p class="stext-107 cl7 size-201">
						<!-- Email -->
						<i class="fa fa-envelope"></i>
						<a href="mailto:<?= menuEscape($contactEmail ?? '') ?>">
						    <?=$contactEmail?>
						</a>
					</p>
					<p class="stext-107 cl7 size-201">
						<!-- Mobile Number -->
						<i class="fa fa-mobile"></i>
						<a href="tel:<?=$contactPhone?>">
						    <?=$contactPhone?>
						</a>	
					</p>
					<p class="stext-107 cl7 size-201">
						<i class="fa fa-map-marker"></i>
						<?=$contactAddress?>
					</p>
					<div class="p-t-27">
						<?php
							$platforms = [
							    'facebook',
							    'instagram',
							    'youtube',
							    'x',
							    'linkedin'
							];

							foreach ($platforms as $platform) {

							    $url = $social[$platform . '_url'] ?? '';
							    $icon = $social[$platform . '_fa_class'] ?? '';

							    if (!wcHttpUrl($url) || !wcValidFaClass($icon)) {
							        continue;
							    }
							?>
							    <a href="<?=wcEscape($url)?>" class="fs-18 cl7 hov-cl1 trans-04 m-r-16"
							    	target="_blank"
							        rel="noopener noreferrer"
							        aria-label="<?=wcEscape(ucfirst($platform))?>">
									<i class="<?=wcEscape($icon)?>"></i>
								</a>
						<?php	    
							}
						?>
					</div>
				</div>
                <div class="col-sm-6 col-lg-3 p-b-50">
                    <?php foreach ($helpItems as $group => $items): ?>
                        <h4 class="stext-301 cl0 p-b-30"><?= menuEscape($group) ?></h4>
                        <ul>
                            <?php foreach ($items as $item): ?>
                                <li class="p-b-10"><a class="stext-107 cl7 hov-cl1 trans-04"
                                    href="<?= menuEscape(getMenuUrl($item)) ?>"><?= menuEscape($item['label']) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endforeach; ?>
                </div>
				<div class="col-sm-6 col-lg-3 p-b-50">
					<?php 
						foreach ($pageItems as $group => $pageItemsVal) { 
					?>
				    	<h4 class="stext-301 cl0 p-b-30"><?= htmlspecialchars($group) ?></h4>
					    <ul>
					        <?php foreach ($pageItemsVal as $item) { ?>
					            <li class="p-b-10">
					                <a href="<?= menuEscape(getMenuUrl($item)) ?>" class="stext-107 cl7 hov-cl1 trans-04">
					                    <?= htmlspecialchars($item['label']) ?>
					                </a>
					            </li>
					        <?php } ?>
					    </ul>
					<?php 
						}
					?>
				</div>
			</div>
			<div class="p-t-40">
				<div class="flex-c-m flex-w p-b-18">
					<a href="#" class="m-all-1">
						<img src="images/icons/icon-pay-01.png" alt="ICON-PAY">
					</a>
					<a href="#" class="m-all-1">
						<img src="images/icons/icon-pay-02.png" alt="ICON-PAY">
					</a>
					<a href="#" class="m-all-1">
						<img src="images/icons/icon-pay-03.png" alt="ICON-PAY">
					</a>
					<a href="#" class="m-all-1">
						<img src="images/icons/icon-pay-04.png" alt="ICON-PAY">
					</a>
					<a href="#" class="m-all-1">
						<img src="images/icons/icon-pay-05.png" alt="ICON-PAY">
					</a>
				</div>
				<p class="stext-107 cl6 txt-center">
					Copyright &copy;<script>document.write(new Date().getFullYear());</script> All rights reserved <b><?=$footerCopyright?></b>
				</p>
			</div>
		</div>
	</footer>
	<!-- Back to top -->
	<div class="btn-back-to-top" id="myBtn">
		<span class="symbol-btn-back-to-top">
			<i class="zmdi zmdi-chevron-up"></i>
		</span>
	</div>
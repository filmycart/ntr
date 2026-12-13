<?php 
	include_once('site_connection.php'); 
?>
<header class="header-v4">
<?php 
	include_once('header.php'); 
?>
</header>
<?php
	$_SESSION['short']='default';

	//$sql_select_data = "select * from `product` where `stock`='In Stock'";

	/*$sql_select_data = "SELECT 
							p.*,
							pv.id AS stock_id,
							pv.stock,
							pv.price,
							pv.sale_price,
							pi.image,
							pi.is_primary 
						FROM product AS p
							LEFT JOIN product_variants AS pv 
						ON p.id = pv.product_id
							LEFT JOIN product_images AS pi 
						ON p.id = pi.product_id    
							ORDER BY p.id DESC";*/

	$sql_select_data = "SELECT
						    p.*,

						    (
						        SELECT GROUP_CONCAT(
						            c.name ORDER BY c.id SEPARATOR ', '
						        )
						        FROM product_categories AS c
						        WHERE FIND_IN_SET(c.id, p.category_id)
						    ) AS category_names,

						    pv.stock_id,
						    pv.sku,
						    pv.combination_key,
						    pv.stock,
						    pv.total_stock,
						    pv.price,
						    pv.sale_price,
						    pv.min_price,
						    pv.max_price,
						    pv.variant_status,
						    pv.attribute_details,

						    pi.image,
						    pi.is_primary,
						    pi.primary_image

						FROM product AS p

						LEFT JOIN (
						    SELECT
						        v.product_id,

						        GROUP_CONCAT(
						            v.id ORDER BY v.id DESC
						        ) AS stock_id,

						        GROUP_CONCAT(
						            v.sku ORDER BY v.id DESC
						        ) AS sku,

						        GROUP_CONCAT(
						            v.combination_key ORDER BY v.id DESC
						        ) AS combination_key,

						        GROUP_CONCAT(
						            v.stock ORDER BY v.id DESC
						        ) AS stock,

						        SUM(v.stock) AS total_stock,

						        GROUP_CONCAT(
						            v.price ORDER BY v.id DESC
						        ) AS price,

						        GROUP_CONCAT(
						            COALESCE(v.sale_price, 'NULL')
						            ORDER BY v.id DESC
						        ) AS sale_price,

						        MIN(v.price) AS min_price,

						        MAX(v.price) AS max_price,

						        GROUP_CONCAT(
						            v.status ORDER BY v.id DESC
						        ) AS variant_status,

						        GROUP_CONCAT(
						            COALESCE(va.attribute_details, '')
						            ORDER BY v.id DESC
						            SEPARATOR ' | '
						        ) AS attribute_details

						    FROM product_variants AS v

						    LEFT JOIN (
						        SELECT
						            vav.variant_id,

						            GROUP_CONCAT(
						                CONCAT(a.name, ': ', av.value)
						                ORDER BY a.id
						                SEPARATOR ', '
						            ) AS attribute_details

						        FROM variant_attribute_values AS vav

						        INNER JOIN attributes AS a
						            ON a.id = vav.attribute_id

						        INNER JOIN attribute_values AS av
						            ON av.id = vav.attribute_value_id
						            AND av.attribute_id = vav.attribute_id

						        GROUP BY vav.variant_id

						    ) AS va
						        ON va.variant_id = v.id

						    GROUP BY v.product_id

						) AS pv
						    ON pv.product_id = p.id

						LEFT JOIN (
						    SELECT
						        product_id,

						        GROUP_CONCAT(
						            image
						            ORDER BY is_primary DESC, sort_order ASC, id DESC
						        ) AS image,

						        GROUP_CONCAT(
						            is_primary
						            ORDER BY is_primary DESC, sort_order ASC, id DESC
						        ) AS is_primary,

						        MAX(
						            CASE
						                WHEN is_primary = 1 THEN image
						                ELSE NULL
						            END
						        ) AS primary_image

						    FROM product_images
						    GROUP BY product_id
						) AS pi
						    ON pi.product_id = p.id

						GROUP BY p.id, p.name

						ORDER BY p.id DESC";

	$data_data = mysqli_query($conn,$sql_select_data);
	$data_count = mysqli_num_rows($data_data);

	$limit = 8;
	$page_count = ceil($data_count/$limit);

	if (isset($_GET['all_pro_p_id'])) {
		$page_no = $_GET['all_pro_p_id'];
	} else {
		$page_no=1;
	}

	$start = ($page_no-1)*$limit;

	$previous = $page_no-1;
	$next = $page_no+1;

	if(isset($_SESSION['short'])){

		if($_SESSION['short']=='default') {

			//$sql_select = "select * from `product` where `stock`='In Stock' limit $start,$limit";
		
			/*$start = max(0, (int)$start);
			$limit = max(1, (int)$limit);

			$sql_select = "SELECT 
		                    p.*,
		                    pv.id AS stock_id,
		                    pv.stock,
		                    pv.price,
		                    pv.sale_price,
		                    pi.image,
    						pi.is_primary 
		                FROM product AS p
		                INNER JOIN product_variants AS pv 
		                    ON p.id = pv.product_id
		                LEFT JOIN product_images AS pi 
    						ON p.id = pi.product_id       
		                WHERE pv.stock > 0
		                    AND p.status = 1
		                ORDER BY p.id DESC, pv.id DESC
		                LIMIT $start, $limit";*/

		    $start = max(0, (int) $start);
			$limit = max(1, (int) $limit);

			$sql_select = "SELECT
                    p.*,
                    (
                        SELECT GROUP_CONCAT(
                            c.name
                            ORDER BY c.id
                            SEPARATOR ', '
                        )
                        FROM product_categories AS c
                        WHERE FIND_IN_SET(c.id, p.category_id)
                    ) AS category_names,
                    pv.stock_id,
                    pv.sku,
                    pv.combination_key,
                    pv.stock,
                    pv.total_stock,
                    pv.price,
                    pv.sale_price,
                    pv.min_price,
                    pv.max_price,
                    pv.attribute_details,
                    pi.image,
                    pi.is_primary
                FROM product AS p
                INNER JOIN (
                    SELECT
                        v.product_id,
                        GROUP_CONCAT(
                            v.id ORDER BY v.id DESC
                        ) AS stock_id,
                        GROUP_CONCAT(
                            v.sku ORDER BY v.id DESC
                        ) AS sku,
                        GROUP_CONCAT(
                            v.combination_key ORDER BY v.id DESC
                        ) AS combination_key,
                        GROUP_CONCAT(
                            v.stock ORDER BY v.id DESC
                        ) AS stock,
                        SUM(v.stock) AS total_stock,
                        GROUP_CONCAT(
                            v.price ORDER BY v.id DESC
                        ) AS price,
                        GROUP_CONCAT(
                            COALESCE(v.sale_price, v.price)
                            ORDER BY v.id DESC
                        ) AS sale_price,
                        MIN(
                            COALESCE(v.sale_price, v.price)
                        ) AS min_price,
                        MAX(
                            COALESCE(v.sale_price, v.price)
                        ) AS max_price,
                        GROUP_CONCAT(
                            COALESCE(va.attribute_details, '')
                            ORDER BY v.id DESC
                            SEPARATOR ' | '
                        ) AS attribute_details
                    FROM product_variants AS v
                    LEFT JOIN (
                        SELECT
                            vav.variant_id,
                            GROUP_CONCAT(
                                CONCAT(a.name, ': ', av.value)
                                ORDER BY a.id
                                SEPARATOR ', '
                            ) AS attribute_details
                        FROM variant_attribute_values AS vav
                        INNER JOIN attributes AS a
                            ON a.id = vav.attribute_id
                        INNER JOIN attribute_values AS av
                            ON av.id = vav.attribute_value_id
                            AND av.attribute_id = vav.attribute_id
                        GROUP BY vav.variant_id
                    ) AS va
                        ON va.variant_id = v.id
                    WHERE v.stock > 0
                        AND v.status = 1
                    GROUP BY v.product_id
                ) AS pv
                    ON p.id = pv.product_id
                LEFT JOIN product_images AS pi
                    ON pi.id = (
                        SELECT img.id
                        FROM product_images AS img
                        WHERE img.product_id = p.id
                            AND img.variant_id IS NULL
                        ORDER BY
                            img.is_primary DESC,
                            img.sort_order ASC,
                            img.id ASC
                        LIMIT 1
                    )
                WHERE p.status = 1
                ORDER BY p.id DESC
                LIMIT $start, $limit";

			$data = mysqli_query($conn,$sql_select);
		}

		if($_SESSION['short']=='newness') {
			//$sql_select = "select * from `product` where `stock`='In Stock' order by `id` asc limit $start,$limit";
			
			$start = max(0, (int)$start);
			$limit = max(1, (int)$limit);

			$sql_select = "SELECT 
			                    p.*,
			                    pv.id AS stock_id,
			                    pv.stock,
			                    pv.price,
			                    pv.sale_price
			                FROM product AS p
			                INNER JOIN product_variants AS pv 
			                    ON p.id = pv.product_id
			                WHERE pv.stock > 0
			                    AND p.status = 1
			                ORDER BY p.id DESC, pv.id ASC
			                LIMIT $start, $limit";

			$data = mysqli_query($conn,$sql_select);
		}

		if($_SESSION['short']=='low_high') {
			//$sql_select = "select * from `product` where `stock`='In Stock' order by `price` DESC limit $start,$limit";
			
			$start = max(0, (int)$start);
			$limit = max(1, (int)$limit);

			$sql_select = "SELECT 
			                    p.*,
			                    pv.id AS stock_id,
			                    pv.stock,
			                    pv.price,
			                    pv.sale_price
			                FROM product AS p
			                INNER JOIN product_variants AS pv 
			                    ON p.id = pv.product_id
			                WHERE pv.stock > 0
			                    AND p.status = 1
			                ORDER BY pv.price DESC
			                LIMIT $start, $limit";
			$data = mysqli_query($conn,$sql_select);
		}

		if($_SESSION['short']=='high_low') {
			//$sql_select = "select * from `product` where `stock`='In Stock' order by `price` desc limit $start,$limit";
			
			$start = max(0, (int)$start);
			$limit = max(1, (int)$limit);

			$sql_select = "SELECT 
			                    p.*,
			                    pv.id AS stock_id,
			                    pv.stock,
			                    pv.price,
			                    pv.sale_price
			                FROM product AS p
			                INNER JOIN product_variants AS pv 
			                    ON p.id = pv.product_id
			                WHERE pv.stock > 0
			                    AND p.status = 1
			                ORDER BY pv.price DESC
			                LIMIT $start, $limit";
			$data = mysqli_query($conn,$sql_select);
		}	
	}

	if(isset($_GET['search_product'])) {

		$search_pro = $_GET['search_product'];

		$sql_select_data = "select * from `product` where `stock`='In Stock' AND (`name` like '%$search_pro%' OR `category` like '%$search_pro%' OR `tag` like '%$search_pro%' OR `type` like '%$search_pro%' OR `one_line_title` like '%$search_pro%' OR `size` like '%$search_pro%' OR `color` like '%$search_pro%' OR `description` like '%$search_pro%' OR `weight` like '%$search_pro%' OR `dimension` like '%$search_pro%' OR `material` like '%$search_pro%')";

		$data_data = mysqli_query($conn,$sql_select_data);
		$data_count = mysqli_num_rows($data_data);

		$limit = 8;
		$page_count_s = ceil($data_count/$limit);

		if (isset($_GET['all_pro_p_id_s'])) {
			$page_no = $_GET['all_pro_p_id_s'];
		} else {
			$page_no=1;
		}

		$start = ($page_no-1)*$limit;

		if(isset($_SESSION['short'])) {

			if($_SESSION['short']=='default') {

				$sql_select = "select * from `product` where `stock`='In Stock' AND (`name` like '%$search_pro%' OR `category` like '%$search_pro%' OR `tag` like '%$search_pro%' OR `type` like '%$search_pro%' OR `one_line_title` like '%$search_pro%' OR `size` like '%$search_pro%' OR `color` like '%$search_pro%' OR `description` like '%$search_pro%' OR `weight` like '%$search_pro%' OR `dimension` like '%$search_pro%' OR `material` like '%$search_pro%') order by `id` asc limit $start,$limit";
				$data = mysqli_query($conn,$sql_select);
			}

			if($_SESSION['short']=='newness') {
				$sql_select = "select * from `product` where `stock`='In Stock' AND (`name` like '%$search_pro%' OR `category` like '%$search_pro%' OR `tag` like '%$search_pro%' OR `type` like '%$search_pro%' OR `one_line_title` like '%$search_pro%' OR `size` like '%$search_pro%' OR `color` like '%$search_pro%' OR `description` like '%$search_pro%' OR `weight` like '%$search_pro%' OR `dimension` like '%$search_pro%' OR `material` like '%$search_pro%') order by `price` asc limit $start,$limit";
				$data = mysqli_query($conn,$sql_select);
			}

			if($_SESSION['short']=='low_high') {
				$sql_select = "select * from `product` where `stock`='In Stock' AND (`name` like '%$search_pro%' OR `category` like '%$search_pro%' OR `tag` like '%$search_pro%' OR `type` like '%$search_pro%' OR `one_line_title` like '%$search_pro%' OR `size` like '%$search_pro%' OR `color` like '%$search_pro%' OR `description` like '%$search_pro%' OR `weight` like '%$search_pro%' OR `dimension` like '%$search_pro%' OR `material` like '%$search_pro%') limit $start,$limit";
				$data = mysqli_query($conn,$sql_select);
			}

			if($_SESSION['short']=='high_low') {
				$sql_select = "select * from `product` where `stock`='In Stock' AND (`name` like '%$search_pro%' OR `category` like '%$search_pro%' OR `tag` like '%$search_pro%' OR `type` like '%$search_pro%' OR `one_line_title` like '%$search_pro%' OR `size` like '%$search_pro%' OR `color` like '%$search_pro%' OR `description` like '%$search_pro%' OR `weight` like '%$search_pro%' OR `dimension` like '%$search_pro%' OR `material` like '%$search_pro%') order by `price` desc limit $start,$limit";
				$data = mysqli_query($conn,$sql_select);
			}
		}

		$previous = $page_no-1;
		$next = $page_no+1;

	}
 ?>
	<!-- Product -->
	<div class="bg0 m-t-23 p-b-140">
		<div class="container">
			<div class="flex-w flex-sb-m p-b-52">
				<div class="flex-w flex-l-m filter-tope-group m-tb-10">					
					<button class="stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5 how-active1" data-filter="*">
						All products
					</button>
					<a href="women-product.php" class="stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5">
						Women-Products
					</a>
					<a href="men-product.php" class="stext-106 stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5">
						Men-Products
					</a>
					<a href="accessories-product.php" class="stext-106 stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5">
						Fashion Accessories
					</a>
				</div>
				<div class="flex-w flex-c-m m-tb-10">
					<div class="flex-c-m stext-106 cl6 size-105 bor4 pointer hov-btn3 trans-04 m-tb-4 js-show-search">
						<i class="icon-search cl2 m-r-6 fs-15 trans-04 zmdi zmdi-search"></i>
						<i class="icon-close-search cl2 m-r-6 fs-15 trans-04 zmdi zmdi-close dis-none"></i>
						Search
					</div>
				</div>				
				<!-- Search product -->
				<div class="dis-none panel-search w-full p-t-10 p-b-15">
					<div class="bor8 dis-flex p-l-15">
						<button class="size-113 flex-c-m fs-16 cl2 hov-cl1 trans-04">
							<i class="zmdi zmdi-search"></i>
						</button>
						<form method="get">
							<input class="mtext-107 cl2 size-114 plh2 p-r-15 search-product" type="text" name="search_product" placeholder="Search" id="search_product_text">
						</form>
					</div>					
				</div>
				<!-- Filter -->
				<div class="dis-none panel-filter w-full p-t-10">
					<div class="wrap-filter flex-w bg6 w-full p-lr-40 p-t-27 p-lr-15-sm">
						<div class="filter-col1 p-r-15 p-b-27">
							<div class="mtext-102 cl2 p-b-15">
								Sort By
							</div>
							<ul>
								<li class="p-b-6">
									<?php 
										if(isset($_GET['search_product'])){ 
									?>
										<a href="product.php?search_product=<?php echo $search_pro; ?>" id="default_s" class="filter-link stext-106 trans-04								
											<?php if($_SESSION['short']=='default'){echo "filter-link-active";} ?>">
												Default
										</a>
									<?php 
										} else { 
									?>
										<a href="product.php" id="default" class="filter-link stext-106 trans-04		<?php if($_SESSION['short']=='default'){echo "filter-link-active";} ?>">
												Default
										</a>
									<?php 
										}
									?>
								</li>
								<li class="p-b-6">
									<?php 
										if(isset($_GET['search_product'])) { 
									?>
										<a href="javascript:void(0)" attr_id="short" attr_id_s=<?php echo $search_pro; ?> id="newness_s" class="filter-link stext-106 trans-04">
										Newness
										</a>
									<?php 
										} else { 
									?>
										<a href="javascript:void(0)" attr_id="short" id="newness" class="filter-link stext-106 trans-04">
										Newness
										</a>
									<?php 
										}
									?>
								</li>
								<li class="p-b-6">
									<?php 
									if(isset($_GET['search_product']))
									{ ?>
										<a href="javascript:void(0)" attr_id="short" attr_id_s="<?php echo $search_pro; ?>" id="low_high_s" class="filter-link stext-106 trans-04 low_high_active">
											Price: Low to High
										</a>
									<?php }
									else
									{ ?>
										<a href="javascript:void(0)" attr_id="short" id="low_high" class="filter-link stext-106 trans-04 low_high_active">
											Price: Low to High
										</a>
									<?php }
									 ?>
								</li>								
								<li class="p-b-6">
									<?php 
									if(isset($_GET['search_product']))
									{ ?>
										<a href="javascript:void(0)" attr_id="short" attr_id_s=<?php echo $search_pro; ?> id="high_low_s" class="filter-link stext-106 trans-04">
											Price: High to Low
										</a>
									<?php }
									else
									{ ?>
										<a href="javascript:void(0)" attr_id="short" id="high_low" class="filter-link stext-106 trans-04">
											Price: High to Low
										</a>
									<?php }
									 ?>
								</li>
							</ul>
						</div>
					</div>
				</div>
			</div>
			<!-- products -->
			<div id="all_product_page_change_data">
				<div class="row isotope-grid">
					<?php
						while ($row = mysqli_fetch_assoc($data)) {
							/*print"<pre>";
							print_r($row);
							exit;*/
						?>	
						<div class="col-sm-6 col-md-4 col-lg-3 p-b-35 isotope-item">
							<div class="block2">
								<div class="block2-pic hov-img0">
									<img src="admin/image/products/<?=$row['image']?>" alt="IMG-PRODUCT">
									<!--<a href="javascript:void(0)" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1 quick_view" attr_id="<?php echo $row['id']; ?>">
										Quick View
									</a>-->
									<a href="javascript:void(0)" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1 view_prod" attr_id="<?=$row['id']; ?>">
										View
									</a>
								</div>
								<div class="block2-txt flex-w flex-t p-t-14">
									<div class="block2-txt-child1 flex-col-l ">
										<a href="product-detail.php?id=<?=$row['id'];?>" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
											<?=$row['name']?>
											<?php 
												if (isset($_GET['search_product'])) {
											?>
													<input type="hidden" name="search_txt" value="<?php echo $_GET['search_product']; ?>" id="srch_txt">
											<?php 
												}
											?>									
										</a>
										<span class="stext-105 cl3">
											<?php
												$prices = array_map('floatval', explode(',', $row['price']));
												$minPrice = min($prices);
												$maxPrice = max($prices);
											?>
											₹<?= number_format($minPrice, 2) ?> - ₹<?= number_format($maxPrice, 2) ?>
										</span>
									</div>
									<div class="block2-txt-child2 flex-r p-t-3">
										<a href="#" class="btn-addwish-b2 dis-block pos-relative js-addwish-b2">
											<img class="icon-heart1 dis-block trans-04" src="images/icons/icon-heart-01.png" alt="ICON">
											<img class="icon-heart2 dis-block trans-04 ab-t-l" src="images/icons/icon-heart-02.png" alt="ICON">
										</a>
									</div>
								</div>
							</div>
						</div>
					<?php } ?>
				</div>
				<!-- Pagination -->
				<div class="flex-l-m flex-w w-full p-t-10 m-lr--7">
					<?php 
						if (isset($_GET['search_product'])) {
							if ($page_no > 1) { 
					?>
								<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 search_product_page_change" attr_id=<?=$previous?> style="font-size: 13px;">
									Pre
								</a>
					<?php 
							} 
						} else {
							if ($page_no > 1) { 
					?>
								<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 all_product_page_change" attr_id=<?=$previous?> style="font-size: 13px;">
									Pre
								</a>
					<?php 
							}
						} 
					?>
					<?php 
						if (isset($_GET['search_product'])) {
							for ($i=1; $i<=$page_count_s; $i++) {
					?>
								<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 
									<?php 
										if(isset($_GET['all_pro_p_id_s'])) {
											if($_GET['all_pro_p_id_s']==$i) {
												echo "active-pagination1";
											} else {
												echo "";
											}
										} else {
											if($i==1){
												echo "active-pagination1";
											}
										}
									?> search_product_page_change" attr_id=<?=$i?>>
									<?=$i?>
								</a>
					<?php } 
						} else {
							for ($i=1; $i<=$page_count; $i++) { 
					?>
							<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 
							<?php 
								if(isset($_GET['all_pro_p_id'])) {
								if($_GET['all_pro_p_id']==$i) {
									echo "active-pagination1";
								} else {
									echo "";
								}
							} else {
								if($i==1) {
									echo "active-pagination1";
								}
							} 
							?> all_product_page_change" attr_id=<?=$i?>>
							<?=$i;?>
						</a>
					<?php 
							} 
						} 
					?>
					<?php 
						if (isset($_GET['search_product'])) {
							if ($page_no<$page_count_s) { ?>
								<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 search_product_page_change" attr_id=<?php echo $next; ?> style="font-size: 13px;">
									Next
								</a>
					<?php 
							} 
						}
						else {
							if ($page_no<$page_count) { 
					?>
							<a href="javascript:void(0)" class="flex-c-m how-pagination1 trans-04 m-all-7 all_product_page_change" attr_id=<?php echo $next; ?> style="font-size: 13px;">
								Next
							</a>
					<?php 
							}
						} 
					?>
				</div>
			</div>			
		</div>
	</div>
	<?php 
		include_once('footer.php'); 
	?>
	<?php 
		include_once('scripts.php');
	?>
	<script> 
		$(document).on('click', '.view_prod', function(e) {
		    e.preventDefault();
		    let productId = $(this).attr('attr_id');
		    viewProduct(productId);
		});

		function viewProduct(productId) {
		    window.location.href = 'product-detail.php?id=' + productId;
		}
	</script>>

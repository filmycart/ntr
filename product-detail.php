<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
try {
    $detail_id = sfId($_GET['id'] ?? $_GET['detail_id'] ?? '');
    $sfProduct = sfOne($conn, 'SELECT * FROM product WHERE id=? AND status=1', [$detail_id]);
    if (!$sfProduct) throw new SfError('Product not found.');
    $sfVariants = sfVariants($conn, $detail_id);
    $sfImages = sfRows($conn, 'SELECT image FROM product_images WHERE product_id=? ORDER BY is_primary DESC,id', [$detail_id]);
    $sfProduct['image'] = $sfImages[0]['image'] ?? '';
    $sfProduct['price'] = $sfVariants ? sfMoney(sfVariantPrice($sfVariants[0])) : '';
} catch (Throwable $e) {
    http_response_code($e instanceof SfError ? 404 : 500);
    exit(sfEscape(sfPublicError($e)));
}
$category_related = implode(',', array_filter(explode(',', (string)($sfProduct['category_id'] ?? '')), fn($id) => ctype_digit(trim($id))));
$productId = (int)$detail_id;
$sql_select_related = "SELECT p.*,pv.price,pv.sale_price,pi.image
    FROM product p JOIN product_variants pv ON p.id=pv.product_id AND pv.status=1 AND pv.stock>0
    LEFT JOIN product_images pi ON pi.product_id=p.id AND pi.is_primary=1
    WHERE p.status=1 AND p.id<>$productId AND FIND_IN_SET(p.category_id, '$category_related')>0
    ORDER BY p.id DESC LIMIT 8";
$data_related = mysqli_query($conn, $sql_select_related);
try {
    $sfCommentStmt = sfQuery($conn, 'SELECT * FROM product_comment WHERE userid=?', [$detail_id]);
    $data_comment = $sfCommentStmt->get_result();
    $comment_count = $data_comment->num_rows;
    $sfCommentStmt->close();
} catch (Throwable $e) { $data_comment = null; $comment_count = 0; }
include_once __DIR__.'/header.php';
$row = $sfProduct;
$row['category'] = 'Products';
?>

	<!-- breadcrumb -->
	<div class="container">
		<div class="bread-crumb flex-w p-l-25 p-r-15 p-t-30 p-lr-0-lg">
			<a href="index.php" class="stext-109 cl8 hov-cl1 trans-04">
				Home
				<i class="fa fa-angle-right m-l-9 m-r-10" aria-hidden="true"></i>
			</a>
            <a href="product.php" class="stext-109 cl8 hov-cl1 trans-04">Products
                <i class="fa fa-angle-right m-l-9 m-r-10" aria-hidden="true"></i>
            </a>
			<span class="stext-109 cl4">
				<?= sfEscape($row['name']) ?>
			</span>
		</div>
	</div>
	<!-- Product Detail -->
	<section class="sec-product-detail bg0 p-t-65 p-b-60">
		<div class="container">
			<div class="row">
				<div class="col-md-6 col-lg-7 p-b-30">
					<div class="p-l-25 p-r-30 p-lr-0-lg">
						<div class="wrap-slick3 flex-sb flex-w">
							<div class="wrap-slick3-dots"></div>
							<div class="wrap-slick3-arrows flex-sb-m flex-w"></div>
							<div class="slick3 gallery-lb">
                                <?php foreach ($sfImages as $sfI): $sfSrc = sfImage($sfI['image']); if (!$sfSrc) continue; ?>
                                <div class="item-slick3" data-thumb="<?= sfEscape($sfSrc) ?>">
                                    <div class="wrap-pic-w pos-relative">
                                        <img src="<?= sfEscape($sfSrc) ?>" alt="<?= sfEscape($sfProduct['name']) ?>">
                                        <a class="flex-c-m size-108 how-pos1 bor0 fs-16 cl10 bg0 hov-btn3 trans-04" href="<?= sfEscape($sfSrc) ?>"><i class="fa fa-expand"></i></a>
                                    </div>
                                </div>
                                <?php endforeach; ?>
							</div>
						</div>
					</div>
				</div>					
				<div class="col-md-6 col-lg-5 p-b-30">
					<div class="p-r-50 p-t-5 p-lr-0-lg">
						<h4 class="mtext-105 cl2 js-name-detail p-b-14">
							<?= sfEscape($row['name']) ?>
						</h4>
						<span class="mtext-106 cl2">
							<?= sfEscape($row['price'] ?: 'Unavailable') ?>
						</span>
						<p class="stext-102 cl3 p-t-23">
							<?= sfEscape($row['one_line_title'] ?? '') ?>
						</p>
                    <form method="post" action="cart-action.php" id="add_cart" class="mt-4">
                        <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="product_id" value="<?= sfEscape($detail_id) ?>">
                        <?php if ($sfVariants): ?>
                            <div class="form-group">
                                <label for="variant">Select variant</label>
                                <select class="form-control" id="variant" name="variant_id" required>
                                    <option value="">Choose an option</option>
                                    <?php foreach ($sfVariants as $sfV): ?>
                                        <option value="<?= sfEscape($sfV['id']) ?>" <?= (int)$sfV['stock'] < 1 ? 'disabled' : '' ?>>
                                            <?= sfEscape($sfV['label'].' · '.sfMoney(sfVariantPrice($sfV)).((int)$sfV['stock'] < 1 ? ' · Out of stock' : '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="product-qty">Quantity</label>
                                <input class="form-control" style="max-width:100px" id="product-qty" type="number" name="quantity" min="1" max="9999" value="1" required>
                            </div>
                            <button class="btn btn-dark" type="submit">Add to cart</button>
                        <?php else: ?><p class="text-muted">No variants are available.</p><?php endif; ?>
                    </form>

						<!--  -->
						<div class="flex-w flex-m p-l-100 p-t-40 respon7">
							<div class="flex-m bor9 p-r-10 m-r-11">
								<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 js-addwish-detail tooltip100" data-tooltip="Add to Wishlist">
									<i class="zmdi zmdi-favorite"></i>
								</a>
							</div>

							<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Facebook">
								<i class="fa fa-facebook"></i>
							</a>

							<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Twitter">
								<i class="fa fa-twitter"></i>
							</a>

							<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Google Plus">
								<i class="fa fa-google-plus"></i>
							</a>
						</div>
					</div>
				</div>
			</div>


			<div class="bor10 m-t-50 p-t-43 p-b-40">
				<!-- Tab01 -->
				<div class="tab01">
					<!-- Nav tabs -->
					<ul class="nav nav-tabs" role="tablist">
						<li class="nav-item p-b-10">
							<a class="nav-link active" data-toggle="tab" href="#description" role="tab">Description</a>
						</li>

						<li class="nav-item p-b-10">
							<a class="nav-link" data-toggle="tab" href="#information" role="tab">Additional information</a>
						</li>

						<li class="nav-item p-b-10">
							<a class="nav-link" data-toggle="tab" href="#reviews" role="tab" id="comment_count">Reviews (<?php echo $comment_count; ?>)</a>
						</li>
					</ul>

					<!-- Tab panes -->
					<div class="tab-content p-t-43">
						<!-- - -->
						<div class="tab-pane fade show active" id="description" role="tabpanel">
							<div class="how-pos2 p-lr-15-md">
								<p class="stext-102 cl6">
									<?= nl2br(sfEscape($row['description'] ?? '')) ?>
								</p>
							</div>
						</div>

						<!-- - -->
						<div class="tab-pane fade" id="information" role="tabpanel">
							<div class="row">
								<div class="col-sm-10 col-md-8 col-lg-6 m-lr-auto">
									<ul class="p-lr-28 p-lr-15-sm">
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Weight
											</span>

											<span class="stext-102 cl6 size-206">
												<?php echo $row['weight']; ?>
											</span>
										</li>

										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Dimensions
											</span>

											<span class="stext-102 cl6 size-206">
												<?php echo $row['dimension']; ?>
											</span>
										</li>

										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Materials
											</span>

											<span class="stext-102 cl6 size-206">
												<?php echo $row['material']; ?>
											</span>
										</li>

										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Color
											</span>

											<span class="stext-102 cl6 size-206">
												<?php echo sfEscape($row['color'] ?? ''); ?>
											</span>
										</li>

										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Size
											</span>

											<span class="stext-102 cl6 size-206">
												<?php echo sfEscape($row['size'] ?? ''); ?>
											</span>
										</li>
									</ul>
								</div>
							</div>
						</div>

						<!-- - -->
						<div class="tab-pane fade" id="reviews" role="tabpanel">
							<div class="row">
								<div class="col-sm-10 col-md-8 col-lg-6 m-lr-auto">
									<div class="p-b-30 m-lr-15-sm">

								<div id="display_data">
									<?php 
									while ($data_comment && $row_comment = mysqli_fetch_assoc($data_comment)) { ?>
											
										<!-- Review -->
									
										<div class="flex-w flex-t p-b-68">
											<div class="wrap-pic-s size-109 bor0 of-hidden m-r-18 m-t-6">
												<img src="images/01.jpg" alt="AVATAR">
											</div>

											<div class="size-207">
												<div class="flex-w flex-sb-m p-b-17">
													<span class="mtext-107 cl2 p-r-20">
														<?php echo $row_comment['name']; ?>
													</span>

													<span class="fs-18 cl11">

													<?php $star='<i class="zmdi zmdi-star"></i>' ?>

													<?php for ($i=1; $i<=$row_comment['rating']; $i++) { 
														echo $star;
													} ?>
													</span>
												</div>


												<p class="stext-102 cl6">
													<?php echo $row_comment['review']; ?>
												</p>

													<span class="fs-18 cl11">
														<a href="javascript:void(0)" class="stext-109 cl8 hov-cl1 trans-04 delete_review" attr_id=<?php echo $row_comment['id']; ?>> Delete Review </a>
													</span>
											</div>
										</div>
							
									<?php } ?>
								</div>
										
										<!-- Add review -->
										<form method="post" class="w-full" id="review_submit">

											<input type="hidden" name="user_id" id="id" value="<?php echo $detail_id; ?>">

											<h5 class="mtext-108 cl2 p-b-7">
												Add a review
											</h5>

											<p class="stext-102 cl6">
												Your email address will not be published. Required fields are marked *
											</p>

											<div class="flex-w flex-m p-t-50 p-b-23">
												<span class="stext-102 cl3 m-r-16">
													Your Rating
												</span>

												<span class="wrap-rating fs-18 cl11 pointer">
													<i class="item-rating pointer zmdi zmdi-star-outline"></i>
													<i class="item-rating pointer zmdi zmdi-star-outline"></i>
													<i class="item-rating pointer zmdi zmdi-star-outline"></i>
													<i class="item-rating pointer zmdi zmdi-star-outline"></i>
													<i class="item-rating pointer zmdi zmdi-star-outline"></i>
													<input class="dis-none" type="number" name="rating">
												</span>
											</div>

											<div class="row p-b-25">
												<div class="col-12 p-b-5">
													<label class="stext-102 cl3" for="review">Your review</label>
													<textarea class="size-110 bor8 stext-102 cl2 p-lr-20 p-tb-10" id="review" name="review"></textarea>
												</div>

												<div class="col-sm-6 p-b-5">
													<label class="stext-102 cl3" for="name">Name</label>
													<input class="size-111 bor8 stext-102 cl2 p-lr-20" id="name" type="text" name="name">
												</div>

												<div class="col-sm-6 p-b-5">
													<label class="stext-102 cl3" for="email">Email</label>
													<input class="size-111 bor8 stext-102 cl2 p-lr-20" id="email" type="text" name="email">
												</div>
											</div>

											<button class="flex-c-m stext-101 cl0 size-112 bg7 bor11 hov-btn3 p-lr-15 trans-04 m-b-10" name="review_submit" id="review_count">
												Submit
											</button>
										</form>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="bg6 flex-c-m flex-w size-302 m-t-73 p-tb-15">
			<span class="stext-107 cl6 p-lr-25">
				SKU: JAK-01
			</span>

			<span class="stext-107 cl6 p-lr-25">
				Categories: <?= sfEscape($row['type'] ?? '') ?>
			</span>
		</div>
	</section>


	<!-- Related Products -->
	<section class="sec-relate-product bg0 p-t-45 p-b-105">
		<div class="container">
			<!-- <div class="p-b-45">
				<h3 class="ltext-106 cl5 txt-center">
					Related Products
				</h3>
			</div> -->

			<!-- Slide2 -->
			<div class="wrap-slick2">
				<div class="slick2">


					<?php 
						while ($row = mysqli_fetch_assoc($data_related)) {
							/*print"<pre>";
							print_r($row);
							exit;*/
					?>
					
					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<?php if ($sfRelatedImage = sfImage($row['image'] ?? null)): ?><img src="<?= sfEscape($sfRelatedImage) ?>" alt=""><?php endif; ?>
								<!-- <a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a> -->
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.php?id=<?php echo $row['id']; ?>" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										<?= sfEscape($row['name'] ?? '') ?>
									</a>

									<span class="stext-105 cl3">
										<?= sfEscape(sfMoney(sfVariantPrice($row))) ?>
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
			</div>
		</div>
	</section>
		

<?php include_once 'footer.php'; ?>

<?php include_once 'scripts.php'; ?>
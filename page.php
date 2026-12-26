<?php
	require_once 'site_connection.php';
	require_once 'includes/menu-functions.php';

	$slug = $_GET['slug'] ?? '';

	if (
	    !is_string($slug) ||
	    strlen($slug) > 150 ||
	    !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
	) {
	    http_response_code(404);
	    exit('Page not found');
	}

	/**
	 * Get page details.
	 */
	$stmt = $conn->prepare("
	    SELECT *
	    FROM pages
	    WHERE slug = ?
	    AND status = 1
	    LIMIT 1
	");

	$stmt->bind_param('s', $slug);
	$stmt->execute();

	$page = $stmt->get_result()->fetch_assoc();

	$stmt->close();

	if (!$page) {

	    http_response_code(404);

	    exit('Page not found');
	}

	/**
	 * Get all active page sections.
	 */
	$stmt = $conn->prepare("
	    SELECT *
	    FROM page_sections
	    WHERE page_id = ?
	    AND status = 1
	    ORDER BY sort_order ASC, id ASC
	");

	$stmt->bind_param('s', $page['id']);
	$stmt->execute();

	$sections = $stmt->get_result()
	                  ->fetch_all(MYSQLI_ASSOC);

	$stmt->close();

	$pageTitle = $page['title'];
    // Use the uploaded page banner when available.
    $bannerName = $page['image'] ?? '';
    $bannerUrl = is_string($bannerName) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,249}\.(?:jpg|jpeg|png|webp)$/iD', $bannerName)
        ? 'admin/image/pages/' . rawurlencode($bannerName)
        : 'images/bg-01.jpg';


	//require_once 'header.php';

?>

<!-- <div class="container py-5">
    <div class="page-content mb-4">
        <?= nl2br(menuEscape($page['content'])) ?>
    </div> -->
    <?php //foreach ($sections as $section): ?>
        <?php //include 'includes/page-section.php'; ?>
    <?php //endforeach; ?>
<!-- </div> -->
<?php //require_once 'footer.php'; ?>
<?php //include_once 'scripts.php'; ?>







<?php include_once 'site_connection.php'; ?>
<header class="header-v4">
<?php include_once 'header.php'; ?>
</header>
<?php
	$sql_select = "select * from `about`";
	$data = mysqli_query($conn,$sql_select);
	$row = mysqli_fetch_assoc($data);
 ?>
	<!-- Title page -->
	<section class="bg-img1 txt-center p-lr-15 p-tb-92" style="background-image: url('<?= menuEscape($bannerUrl) ?>');">
		<h2 class="ltext-105 cl0 txt-center">
			<?=$pageTitle?>
		</h2>
	</section>
	<!-- Content page -->
	<section class="bg0 p-t-75 p-b-120">
		<div class="container">
			<div class="row p-b-148">
				<div class="col-md-12 col-lg-12">
					<div class="p-t-7 p-r-85 p-r-15-lg p-r-0-md">
						<h3 class="mtext-111 cl2 p-b-16">
							<?=$pageTitle?>
						</h3>
						<div class="section-content">
                			<div class="p-4 bg-white rounded shadow-sm overflow-hidden mw-100 text-left"> 
								<?php 
									foreach ($sections as $section) {
										include('includes/page-section.php');
									}
								?>
							</div>
            			</div>	    
					</div>
				</div>				
			</div>
		</div>
	</section>	

<?php include_once 'footer.php'; ?>


<?php include_once 'scripts.php'; ?>
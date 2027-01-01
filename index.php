<?php
require_once __DIR__ . '/site_connection.php';
require_once __DIR__ . '/includes/commerce/commerce.php';
require_once __DIR__ . '/includes/storefront-ui.php';
require_once __DIR__ . '/includes/slider-link.php';

$ntCats = ntCategories($conn);

$ntSlides = sfRows(
    $conn,
    'SELECT * FROM slider WHERE status=1 ORDER BY id'
);

$ntSlides = array_values(
    array_filter(
        $ntSlides,
        fn($s) => !empty($s['image'])
            && basename($s['image']) === $s['image']
    )
);

[$ntOffers] = ntCatalog($conn, ['sort' => 'offers'], 12);
[$ntNew] = ntCatalog($conn, ['sort' => 'new'], 12);

include_once __DIR__ . '/header.php';
?>

<main class="nt-home nt-shell">

    <section
        class="nt-hero"
        aria-label="Store promotions"
        <?= $ntSlides ? 'data-nt-carousel' : '' ?>
    >
        <?php if ($ntSlides): ?>

            <?php foreach ($ntSlides as $i => $slide): ?>
                <?php
                    try {
                        $slideLink = ntSliderLink((string) ($slide['link_url'] ?? ''));
                    } catch (InvalidArgumentException $e) {
                        $slideLink = '';
                    }
                ?>
                <article class="nt-hero-slide" <?= $i ? 'hidden' : '' ?>>
                    <img
                        class="nt-hero-image"
                        src="admin/image/<?= rawurlencode($slide['image']) ?>"
                        alt=""
                        <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>
                    >
                    <div class="nt-hero-copy">
                        <!-- <a class="nt-button-slider" href="product-detail.php?id=<?=$slideLink?>">SHOP NOW</a> -->
                        <!-- <span class="nt-eyebrow">NACHIYAAR TRADERS</span> -->
                        <!-- <h1>sssss&nbsp;</h1> -->
                        <?php
                        // if (!empty($slide['desc'])) {
                        ?>
                        <!--
                        <p>
                            <?= sfEscape($slide['desc']) ?>
                        </p>
                        -->
                        <p>&nbsp;</p>
                        <?php
                        // }
                        ?>

                       <!--  <a
                            class="nt-button"
                            href="product-detail.php?id=3"
                        >
                            SHOP NOW -->
                            <!-- <span aria-hidden="true">→</span> -->
                        <!-- </a> -->
                    </div>
                </article>
            <?php endforeach; ?>            

        <?php else: ?>

            <article class="nt-hero-slide nt-hero-fallback">

                <div class="nt-hero-copy">
                    <span class="nt-eyebrow">NACHIYAAR TRADERS</span>

                    <h1>Stock up on everyday essentials</h1>

                    <p>
                        Explore groceries, household goods and more for your business.
                    </p>

                    <a class="nt-button" href="product.php">
                        Shop the catalogue →
                    </a>
                </div>

                <div class="nt-hero-art" aria-hidden="true">
                    <?php foreach (
                        array_slice(
                            array_values(
                                array_filter(
                                    $ntCats,
                                    fn($c) => !empty($c['image'])
                                )
                            ),
                            0,
                            3
                        ) as $cat
                    ): ?>
                        <img
                            src="<?= sfEscape(ntCategoryImage($cat['image'])) ?>"
                            alt=""
                        >
                    <?php endforeach; ?>
                </div>

            </article>

        <?php endif; ?>

        <?php if (count($ntSlides) > 1): ?>
            <div class="nt-hero-controls">

                <button
                    type="button"
                    data-nt-prev
                    aria-label="Previous"
                >
                    ‹
                </button>

                <div class="nt-hero-dots" data-nt-dots></div>

                <button
                    type="button"
                    data-nt-next
                    aria-label="Next"
                >
                    ›
                </button>

                <!--
                <button
                    type="button"
                    data-nt-pause
                    aria-label="Pause promotions"
                >
                    Ⅱ
                </button>
                -->

            </div>
        <?php endif; ?>            
    </section>

    <?php
    $sections = [
        [
            'title' => "Today's Offers",
            'kicker' => '',
            'items' => $ntOffers,
            'sort' => 'offers',
        ],
        [
            'title' => 'New Arrivals',
            'kicker' => '',
            'items' => $ntNew,
            'sort' => 'new',
        ],
    ];
    ?>

    <?php foreach ($sections as $section): ?>

        <section class="nt-section">

            <div class="nt-section-heading">

                <div>
                    <span class="nt-kicker">
                        <?= sfEscape($section['kicker']) ?>
                    </span>

                    <h2><?= sfEscape($section['title']) ?></h2>
                </div>

                <a href="product.php?sort=<?= $section['sort'] ?>">
                    View all →
                </a>

            </div>

            <?php if ($section['items']): ?>

                <div class="nt-product-grid">
                    <?php foreach ($section['items'] as $p): ?>
                        <?php ntProductCard($p); ?>
                    <?php endforeach; ?>
                </div>

            <?php else: ?>

                <p class="nt-muted">
                    No products available in this collection yet.
                </p>

            <?php endif; ?>

        </section>

    <?php endforeach; ?>

    <section id="categories" class="nt-section">

        <div class="nt-section-heading">

            <div>
                <span class="nt-kicker">EXPLORE THE STORE</span>
                <h2>Shop by category</h2>
            </div>

            <a href="product-category.php">
                View all →
            </a>

        </div>

        <?php if ($ntCats): ?>

            <div class="nt-category-grid">

                <?php foreach (
                    array_slice(
                        array_values(
                            array_filter(
                                $ntCats,
                                fn($c) => $c['parent_id'] === null
                            )
                        ),
                        0,
                        12
                    ) as $cat
                ): ?>

                    <a
                        class="nt-category-card"
                        href="product.php?cat=<?= rawurlencode($cat['slug']) ?>"
                    >
                        <img
                            src="<?= sfEscape(ntCategoryImage($cat['image'] ?? null)) ?>"
                            alt=""
                            loading="lazy"
                        >

                        <span><?= sfEscape($cat['name']) ?></span>
                    </a>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="nt-muted">
                Categories will appear here when added to the catalogue.
            </p>

        <?php endif; ?>

    </section>

</main>

<?php
include_once __DIR__ . '/footer.php';
include_once __DIR__ . '/scripts.php';
?>
<?php
    $image = '';

    if (
        !empty($section['image']) &&
        preg_match(
            '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/iD',
            $section['image']
        )
    ) {
        $image = 'admin/image/page-sections/' .
            rawurlencode($section['image']);
    }

    $sectionType = $section['section_type'] ?? 'content';

    $cssClass = $section['css_class'] ?? '';

    $buttonUrl = safeMenuUrl(
        $section['button_url'] ?? ''
    );
?>
<section class="page-section <?= menuEscape($sectionType) ?> <?= menuEscape($cssClass) ?>">
    <div class="row align-items-center">
        <?php if ($image !== ''): ?>
            <div class="col-md-6 mb-3">
                <img
                    src="<?= menuEscape($image) ?>"
                    alt="<?= menuEscape($section['title']) ?>"
                    class="img-fluid rounded"
                    loading="lazy"
                >
            </div>
        <?php endif; ?>
        <div class="<?=$image !== ''
            ? 'col-md-6'
            : 'col-md-12' ?>">
            <?=$section['content'] ?? ''?>
            <?php if (
                !empty($section['button_text']) &&
                $buttonUrl !== '#'
            ): ?>
                <a href="<?= menuEscape($buttonUrl) ?>"
                   class="btn btn-success mt-3">
                    <?= menuEscape($section['button_text']) ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>
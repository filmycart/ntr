<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
$ntSearch = trim(is_string($_GET['search'] ?? null) ? substr($_GET['search'],0,150) : '');
$ntArticles = $ntSearch === '' ? sfRows($conn,'SELECT id,title,short_detail,image FROM blog ORDER BY id DESC LIMIT 100')
    : sfRows($conn,"SELECT id,title,short_detail,image FROM blog WHERE title LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 100",
        ['%'.str_replace(['!','%','_'],['!!','!%','!_'],$ntSearch).'%']);
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb"><a href="index.php">Home</a> / Journal</nav>
  <div class="nt-catalog-heading"><h1>Store journal</h1></div>
  <form class="nt-filters" action="blog.php"><div class="nt-filter-search"><label for="blog-search">Search articles</label>
    <input id="blog-search" name="search" value="<?= sfEscape($ntSearch) ?>"></div><button class="nt-button">Search</button></form>
  <div class="nt-article-grid">
    <?php foreach ($ntArticles as $a): ?>
    <article class="nt-article-card"><a href="blog-detail.php?detail_id=<?= sfEscape($a['id']) ?>">
      <img src="<?= sfEscape(ntArticleImage($a['image'])) ?>" alt="" loading="lazy"></a>
      <div><h2><a href="blog-detail.php?detail_id=<?= sfEscape($a['id']) ?>"><?= sfEscape($a['title']) ?></a></h2>
      <p><?= sfEscape(strip_tags((string)$a['short_detail'])) ?></p><a href="blog-detail.php?detail_id=<?= sfEscape($a['id']) ?>">Read article →</a></div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php if (!$ntArticles): ?><p>No articles found.</p><?php endif; ?>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

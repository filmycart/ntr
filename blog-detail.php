<?php
require_once __DIR__.'/site_connection.php';
require_once __DIR__.'/includes/commerce/commerce.php';
require_once __DIR__.'/includes/storefront-ui.php';
try {
    $ntId = sfId($_GET['detail_id'] ?? '');
    $ntArticle = sfOne($conn,'SELECT * FROM blog WHERE id=?',[$ntId]);
} catch (SfError $e) { $ntArticle = null; }
if (!$ntArticle) { http_response_code(404); exit('Article not found.'); }
$ntError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        sfCheckCsrf($_POST['csrf'] ?? null);
        if (!sfUserId()) throw new SfError('Please log in to comment.');
        $ntUser = sfOne($conn,'SELECT name,email FROM `user` WHERE id=?',[sfUserId()]);
        $ntComment = trim(is_string($_POST['comment'] ?? null) ? $_POST['comment'] : '');
        if (!$ntUser || !$ntComment || strlen($ntComment)>500) throw new SfError('Enter a comment up to 500 characters.');
        sfWrite($conn,'INSERT INTO blog_comment (userid,name,email,comment,website) VALUES (?,?,?,?,?)',
            [$ntId,$ntUser['name'],$ntUser['email'],$ntComment,'']);
        sfRedirect('blog-detail.php?detail_id='.$ntId);
    } catch (Throwable $e) { $ntError = sfPublicError($e); }
}
$ntComments = sfRows($conn,'SELECT name,comment FROM blog_comment WHERE userid=? ORDER BY id DESC',[$ntId]);
include_once __DIR__.'/header.php';
?>
<main class="nt-shell nt-catalog">
  <nav class="nt-breadcrumb"><a href="index.php">Home</a> / <a href="blog.php">Journal</a> / Article</nav>
  <article class="nt-reading">
    <h1><?= sfEscape($ntArticle['title']) ?></h1>
    <img class="nt-reading-image" src="<?= sfEscape(ntArticleImage($ntArticle['image'])) ?>" alt="">
    <div><?= ntArticleText($ntArticle['full_detail']) ?></div>
    <h2>Comments</h2>
    <?php foreach ($ntComments as $comment): ?><div class="nt-comment"><strong><?= sfEscape($comment['name']) ?></strong><p><?= sfEscape($comment['comment']) ?></p></div><?php endforeach; ?>
    <?php if ($ntError): ?><p class="alert alert-danger"><?= sfEscape($ntError) ?></p><?php endif; ?>
    <?php if (sfUserId()): ?><form method="post" class="nt-form">
      <input type="hidden" name="csrf" value="<?= sfEscape(sfCsrf()) ?>">
      <label>Comment<textarea name="comment" maxlength="500" required></textarea></label><button class="nt-button">Post comment</button>
    </form><?php else: ?><p><a href="login_home.php">Log in</a> to comment.</p><?php endif; ?>
  </article>
</main>
<?php include_once __DIR__.'/footer.php'; include_once __DIR__.'/scripts.php'; ?>

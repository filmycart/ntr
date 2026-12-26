<?php
require_once __DIR__ . '/cms-config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['login_id'])) { echo 'Login required'; return; }
$_SESSION['cms_csrf'] ??= bin2hex(random_bytes(32));
$config = cmsConfig($cmsModule);
$title = $config['title'];
$plural = $config['plural'];
$route = $config['route'];
try { $data = $conn->query($config['list']); }
catch (Throwable $e) {
    error_log('CMS list: ' . $e->getMessage());
    echo '<div class="alert alert-danger">Unable to load ' . cmsEscape($plural) . '. Check the database schema and connection.</div>';
    return;
}
if (!$data) { echo '<div class="alert alert-danger">Unable to load records.</div>'; return; }
?>
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<!-- 1. Include the TinyMCE script (Replace 'no-api-key' with your actual API key) -->
<script src="https://cdn.tiny.cloud/1/no-api-key/tinymce/8/tinymce.min.js" referrerpolicy="origin" crossorigin="anonymous"></script>
 <!-- 2. Initialize TinyMCE -->
<script>
    /*tinymce.init({
      selector: '#cms_content',
      plugins: 'lists link image table code help wordcount',
      toolbar: 'undo redo | blocks | bold italic | alignleft aligncenter alignright | bullist numlist | link image | code'
    });*/
</script>  
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><?= cmsEscape($plural) ?></h3></div>
            <div class="card-body">
                <?php
                $messages = ['1'=>'created','2'=>'updated','3'=>'deleted','4'=>'cloned. Review the inactive copy before publishing'];
                $msg = $_GET['msg'] ?? '';
                if (is_string($msg) && isset($messages[$msg])):
                ?>
                <div class="alert alert-<?= $msg === '3' ? 'danger' : 'success' ?> alert-dismissible">
                    <i class="icon fas fa-check-circle"></i> <?= cmsEscape($title . ' ' . $messages[$msg]) ?>.
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                </div>
                <?php endif; ?>
                <div id="cmsMessage" role="alert"></div>
                <div class="text-right mb-3">
                    <button type="button" id="cmsCreate" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> Create</button>
                </div>
                <table id="cmsList" class="table table-bordered table-hover">
                    <thead><tr class="text-center">
                        <?php foreach ($config['columns'] as $heading): ?><th><?= cmsEscape($heading) ?></th><?php endforeach; ?>
                        <th>Action</th>
                    </tr></thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                        <tr class="text-center">
                            <?php foreach ($config['columns'] as $key => $heading): ?>
                            <td>
                                <?php if ($key === 'status'): ?>
                                <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?= (int)$row['status'] === 1 ? 'Active' : 'In-Active' ?></span>
                                <?php elseif ($key === 'image'): ?>
                                    <?php $imageFolder = $config['table'] === 'pages' ? 'pages' : 'page-sections'; ?>
                                    <?php if (cmsImageName($row['image'] ?? null) && is_file(__DIR__.'/image/'.$imageFolder.'/'.$row['image'])): ?>
                                    <img src="image/<?= $imageFolder ?>/<?= cmsEscape(rawurlencode($row['image'])) ?>" class="img-thumbnail" style="width:65px;height:50px;object-fit:contain" alt="CMS image" loading="lazy">
                                    <?php else: ?>—<?php endif; ?>
                                <?php else: ?><?= cmsEscape($row[$key] ?? '—') ?><?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                            <td class="text-nowrap">
                                <?php foreach (['view'=>'eye','edit'=>'edit','clone'=>'copy','delete'=>'trash-alt'] as $action=>$icon): ?>
                                    <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : ($action === 'clone' ? 'btn-warning' : 'btn-info') ?> cms-action" data-action="<?= $action ?>" data-id="<?= cmsEscape($row['id']) ?>" title="<?= ucfirst($action) ?>" aria-label="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i></button>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<div class="modal fade" id="cmsModal" tabindex="-1" role="dialog" aria-labelledby="cmsModalTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header"><h4 class="modal-title" id="cmsModalTitle"></h4><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
            <div class="modal-body">
                <div id="cmsError" class="text-danger mb-2" role="alert"></div>
                <form id="frmCms" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= cmsEscape($_SESSION['cms_csrf']) ?>">
                    <input type="hidden" name="cmsId" id="cmsId">
                    <input type="hidden" name="cmsAction" id="cmsAction">
                    <?php if ($config['table'] === 'pages'): ?>
                    <input type="hidden" name="bannerToken" id="cmsBannerToken" value="">
                    <?php endif; ?>
                    <div class="row">
                        <?php foreach ($config['fields'] as $key => [$label,$type,$max,$required]): ?>
                        <div class="<?= in_array($type,['textarea','image'],true) ? 'col-12' : 'col-md-6' ?>">
                            <div class="form-group">
                                <label for="cms_<?= $key ?>"><?= cmsEscape($label) ?><?= $required ? '<span class="text-danger">*</span>' : '' ?></label>
                                <?php if ($type === 'textarea'): ?>
                                <textarea class="form-control" id="cms_<?= $key ?>" name="<?= $key ?>" rows="7" <?= $required ? 'required' : '' ?>></textarea>
                                <small class="text-muted">Content is stored as entered. HTML requires sanitization before public rendering.</small>
                                <?php elseif (in_array($type,['menu','parent','page'],true)): ?>
                                <select class="form-control" id="cms_<?= $key ?>" name="<?= $key ?>" <?= $required ? 'required' : '' ?>><option value="">Select <?= cmsEscape($label) ?></option></select>
                                <?php if ($type === 'parent'): ?><small class="text-muted">Leave empty for a top-level item.</small><?php endif; ?>
                                <?php elseif ($type === 'status'): ?>
                                <div><label class="mr-3"><input id="cms_status" type="radio" name="status" value="1"> Active</label><label><input type="radio" name="status" value="2" checked> In-Active</label></div>
                                <?php elseif ($type === 'image'): ?>
                                <input type="file" class="form-control" id="cms_image" name="image" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">JPG, PNG or WEBP, maximum 2 MB. A new upload replaces the current image.</small>
                                <?php if ($config['table'] === 'pages'): ?><div id="cmsUploadStatus" class="small mt-1" role="status" aria-live="polite"></div><?php endif; ?>
                                <div id="cmsImagePreview" class="mt-2"></div>
                                <div id="cmsRemoveWrap" class="mt-2"><label><input type="checkbox" name="removeImage" value="1" id="cmsRemoveImage"> Remove existing image</label></div>
                                <?php else: ?>
                                <input class="form-control" id="cms_<?= $key ?>" name="<?= $key ?>" type="<?= $type === 'number' ? 'number' : 'text' ?>" <?= $max ? 'maxlength="'.$max.'"' : '' ?> <?= $required ? 'required' : '' ?> <?= $type === 'number' ? 'min="0" max="4294967295" step="1" value="0"' : '' ?> <?= $key === 'section_type' ? 'value="content" list="cmsSectionTypes"' : '' ?>>
                                <?php if ($key === 'section_type'): ?>
                                <datalist id="cmsSectionTypes"><?php foreach (['content','hero','banner','features','gallery','cta','faq','testimonials'] as $sectionType): ?><option value="<?= $sectionType ?>"><?php endforeach; ?></datalist>
                                <small class="text-muted">Choose a suggested type or enter a custom type supported by your storefront.</small>
                                <?php elseif ($key === 'url'): ?><small class="text-muted">Use a custom URL or a linked page; leave both empty for a dropdown heading.</small>
                                <?php elseif ($type === 'slug' || $type === 'code'): ?><small class="text-muted">Lowercase letters and numbers, separated by <?= $type === 'slug' ? 'hyphens' : 'hyphens or underscores' ?>.</small>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="cmsAudit" class="text-muted mb-3"></div>
                    <button type="submit" id="cmsSubmit" class="btn btn-primary">Submit</button>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/jquery-validation/jquery.validate.min.js"></script>
<script src="plugins/jquery-validation/additional-methods.min.js"></script>
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>
<script src="plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.bootstrap4.min.js"></script>
<script src="plugins/jszip/jszip.min.js"></script>
<script src="plugins/pdfmake/pdfmake.min.js"></script>
<script src="plugins/pdfmake/vfs_fonts.js"></script>
<script src="plugins/datatables-buttons/js/buttons.html5.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.print.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.colVis.min.js"></script>
<script>
window.cmsManagement = <?= json_encode(['title'=>$title,'plural'=>$plural,'route'=>$route,'table'=>$config['table'],'endpoint'=>$config['endpoint'],'fields'=>$config['fields'],'source'=>$config['source'],'unique'=>$config['unique']??null], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="cms-management.js"></script>

<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['login_id'])) {
    echo 'Login required';
    return;
}
$_SESSION['brand_csrf'] ??= bin2hex(random_bytes(32));

function brandEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$data = $conn->query('SELECT * FROM brands ORDER BY id DESC');
$messages = [
    '1' => 'Brand created successfully',
    '2' => 'Brand updated successfully',
    '3' => 'Brand deleted successfully'
];
$msg = $_GET['msg'] ?? '';
?>
<!-- DataTables -->
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Brands</h3>
            </div>
            <div class="card-body">
                <?php if (is_string($msg) && isset($messages[$msg])): ?>
                    <div class="alert alert-success alert-dismissible" role="alert">
                        <i class="icon fas fa-check-circle"></i><?= brandEscape($messages[$msg]) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    </div>
                <?php endif; ?>
                <div id="brandMessage" role="alert"></div>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openBrand('add')">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <table id="brandList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Logo</th>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>Website</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                            <tr class="text-center">
                                <td><?=brandEscape($row['id']) ?></td>
                                <td>
                                    <?php if ($row['logo']): ?>
                                        <img src="image/brands/<?= brandEscape(rawurlencode($row['logo'])) ?>" alt="<?= brandEscape($row['name']) ?> logo" class="img-thumbnail" style="width:65px;height:50px;object-fit:contain" loading="lazy">
                                    <?php else: ?>
                                        <span class="text-muted">No logo</span>
                                    <?php endif; ?>
                                </td>
                                <td><?=brandEscape($row['name']) ?></td>
                                <td><?=brandEscape($row['slug']) ?></td>
                                <td><?=brandEscape($row['website']) ?></td>
                                <td>
                                    <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span>
                                </td>
                                <td class="text-nowrap">
                                    <?php foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action => $icon): ?>
                                        <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> brand-action" data-action="<?= $action ?>" data-id="<?= brandEscape($row['id']) ?>" title="<?= ucfirst($action) ?>" aria-label="<?= ucfirst($action) ?> brand"><i class="fas fa-<?= $icon ?>"></i></button>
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
<div class="modal fade" id="add-brand-modal" tabindex="-1" aria-labelledby="brand-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="brand-modal-title"></h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="brandError" class="text-danger mb-2" role="alert"></div>
                <form id="frmBrand" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= brandEscape($_SESSION['brand_csrf']) ?>">
                    <input type="hidden" name="brandId" id="brandId">
                    <input type="hidden" name="brandAction" id="brandAction">
                    <input type="hidden" name="brandRemoveLogo" id="brandRemoveLogo" value="0">
                    <div class="row">
                        <div class="col-md-6"><div class="form-group">
                            <label for="brandName">Brand Name<span class="text-danger">*</span></label>
                            <input class="form-control" id="brandName" name="brandName" maxlength="100" required>
                        </div></div>
                        <div class="col-md-6"><div class="form-group">
                            <label for="brandSlug">Slug<span class="text-danger">*</span></label>
                            <input class="form-control" id="brandSlug" name="brandSlug" maxlength="100" required>
                        </div></div>
                        <div class="col-md-6"><div class="form-group">
                            <label for="brandWebsite">Website</label>
                            <input type="url" class="form-control" id="brandWebsite" name="brandWebsite" maxlength="255" placeholder="https://example.com">
                        </div></div>
                        <div class="col-md-6"><div class="form-group">
                            <label for="brandSortOrder">Sort Order<span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="brandSortOrder" name="brandSortOrder" min="0" max="4294967295" step="1" value="0" required>
                        </div></div>
                        <div class="col-md-6"><div class="form-group">
                            <label for="brandLogo">Brand Logo</label>
                            <input type="file" class="form-control" id="brandLogo" name="brandLogo" accept="image/jpeg,image/png,image/webp">
                            <small class="text-muted">Optional. JPG, PNG or WEBP; maximum 2 MB.</small>
                        </div></div>
                        <div class="col-md-6"><div class="form-group">
                            <label class="d-block">Status<span class="text-danger">*</span></label>
                            <label class="mr-3"><input type="radio" name="brandStatus" value="1"> Active</label>
                            <label><input type="radio" name="brandStatus" value="2" checked> In-Active</label>
                            <div id="brandStatusError"></div>
                        </div></div>
                    </div>
                    <div id="brandLogoPreview" class="mb-3"></div>
                    <button type="button" id="removeBrandLogo" class="btn btn-outline-danger btn-sm mb-3" style="display:none">Remove Logo</button>
                    <button type="button" id="restoreBrandLogo" class="btn btn-outline-secondary btn-sm mb-3" style="display:none">Restore Existing Logo</button>
                    <div class="form-group">
                        <label for="brandDesc">Description</label>
                        <textarea class="form-control" id="brandDesc" name="brandDesc" rows="4" maxlength="500"></textarea>
                    </div>
                    <div id="brandAudit" class="text-muted mb-3"></div>
                    <button type="submit" id="btnBrandSubmit" class="btn btn-primary">Submit</button>
                </form>
            </div>
        </div>
    </div>
</div>
<!-- Same plugin paths as products.php -->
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
(function ($) {
    'use strict';
    const endpoint = 'brand-src.php';
    const form = $('#frmBrand');
    const modal = $('#add-brand-modal');
    const logoInput = $('#brandLogo');
    let busy = false, existingLogo = '', previewUrl = '', readonly = false;
    const fields = { Name: 'name', Slug: 'slug', Website: 'website', SortOrder: 'sort_order', Desc: 'description' };

    function errorMessage(xhr) {
        return xhr.responseJSON?.message || 'Unable to complete request';
    }
    function message(text) {
        $('#brandMessage').empty().append($('<div>', { class: 'alert alert-danger' }).text(text));
    }
    function revokePreview() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = '';
    }
    function renderLogo() {
        revokePreview();
        const box = $('#brandLogoPreview').empty();
        const file = logoInput[0].files[0];
        const removed = $('#brandRemoveLogo').val() === '1';
        let src = '';
        if (file) {
            previewUrl = URL.createObjectURL(file);
            src = previewUrl;
        } else if (existingLogo && !removed) {
            src = 'image/brands/' + encodeURIComponent(existingLogo);
        }
        if (src) {
            box.append($('<img>', { src, alt: 'Brand logo', class: 'img-thumbnail' }).css({ width:'180px', height:'120px', objectFit:'contain' }));
        } else {
            box.append($('<span>', { class:'text-muted' }).text('No logo selected'));
        }
        $('#removeBrandLogo').toggle(!readonly && !!src);
        $('#restoreBrandLogo').toggle(!readonly && !!existingLogo && (!!file || removed));
    }
    function validLogo(file) {
        return !file || (file.size > 0 && file.size <= 2097152 && ['image/jpeg','image/png','image/webp'].includes(file.type));
    }
    window.openBrand = function (action, id) {
        if (busy) return;
        busy = true;
        $('#brandMessage').empty();
        $.getJSON(endpoint, { action, id }).done(response => {
            if (response.status !== 'success') {
                message(response.message);
                return;
            }
            form[0].reset();
            validator.resetForm();
            form.find('.is-invalid').removeClass('is-invalid');
            form.find(':input').prop('disabled', false);
            $('#brandError,#brandAudit,#brandStatusError').empty();
            readonly = action === 'view';
            const b = response.data.brand || {};
            $('#brandId').val(b.id || '');
            $('#brandAction').val(action === 'add' ? 'create' : 'update');
            $('#brandRemoveLogo').val('0');
            $('#brand-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View') + ' Brand' + (b.name ? ' - ' + b.name : ''));
            Object.entries(fields).forEach(([key, col]) => $('#brand' + key).val(b[col] ?? (key === 'SortOrder' ? '0' : '')));
            form.find('[name=brandStatus]').filter(function () { return this.value === String(b.status ?? 2); }).prop('checked', true);
            existingLogo = b.logo || '';
            renderLogo();
            if (action !== 'add') {
                $('#brandAudit').text('Created: ' + (b.created_at || '—') + ' | By: ' + (b.created_by || '—') + ' | Updated: ' + (b.updated_at || '—') + ' | By: ' + (b.updated_by || '—'));
            }
            if (readonly) form.find(':input').prop('disabled', true);
            $('#btnBrandSubmit').toggle(!readonly);
            modal.modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    };
    $('#brandList').on('click', '.brand-action', function () {
        const action = $(this).attr('data-action'), id = $(this).attr('data-id');
        if (action !== 'delete') { openBrand(action, id); return; }
        if (busy || !confirm('Are you sure you want to delete this brand?')) return;
        busy = true;
        $.post(endpoint, { brandAction: 'delete', brandId: id, csrf_token: form.find('[name=csrf_token]').val() }, null, 'json')
            .done(r => { if (r.status === 'success') location.href = 'admin.php?pg-url=brands&msg=3'; else message(r.message); })
            .fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    });
    $('#brandName').on('input', function () {
        if ($('#brandAction').val() === 'create') {
            $('#brandSlug').val(this.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0,100).replace(/-$/, ''));
        }
    });
    logoInput.on('change', function () {
        $('#brandError').empty();
        if (!validLogo(this.files[0])) {
            this.value = '';
            $('#brandError').text('Use JPG, PNG or WEBP logos up to 2 MB');
        } else if (this.files.length) {
            $('#brandRemoveLogo').val('0');
        }
        renderLogo();
    });
    $('#removeBrandLogo').on('click', function () {
        logoInput.val('');
        $('#brandRemoveLogo').val('1');
        renderLogo();
    });
    $('#restoreBrandLogo').on('click', function () {
        logoInput.val('');
        $('#brandRemoveLogo').val('0');
        renderLogo();
    });
    $.validator.addMethod('brandSlugFormat', v => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v), 'Use lowercase letters, numbers and hyphens');
    $.validator.addMethod('brandHttpUrl', function (v, element) {
        return this.optional(element) || /^https?:\/\//i.test(v);
    }, 'Enter a URL starting with http:// or https://');
    const trim = v => v.trim();
    const validator = form.validate({
        rules: {
            brandName: { required:true, minlength:2, maxlength:100, normalizer:trim },
            brandSlug: { required:true, minlength:2, maxlength:100, brandSlugFormat:true, normalizer:trim },
            brandWebsite: { url:true, brandHttpUrl:true, maxlength:255, normalizer:trim },
            brandSortOrder: { required:true, digits:true, min:0, max:4294967295 },
            brandStatus: { required:true },
            brandDesc: { maxlength:500, normalizer:trim }
        },
        messages: {
            brandName: { required:'Please enter brand name', minlength:'Minimum 2 characters required', maxlength:'Maximum 100 characters allowed' },
            brandSlug: { required:'Please enter brand slug', minlength:'Minimum 2 characters required', maxlength:'Maximum 100 characters allowed' },
            brandWebsite: { url:'Please enter a valid website URL', maxlength:'Maximum 255 characters allowed' },
            brandSortOrder: { required:'Please enter sort order', digits:'Enter a whole number', min:'Minimum value is 0', max:'Maximum value is 4294967295' },
            brandStatus: { required:'Please select status' },
            brandDesc: { maxlength:'Maximum 500 characters allowed' }
        },
        errorElement:'span', errorClass:'error invalid-feedback',
        errorPlacement: function (error, element) {
            if (element.attr('name') === 'brandStatus') error.addClass('d-block').appendTo('#brandStatusError');
            else error.insertAfter(element);
        },
        highlight: element => $(element).addClass('is-invalid'),
        unhighlight: element => $(element).removeClass('is-invalid'),
        submitHandler: function (element) {
            if (busy || readonly) return false;
            const action = $('#brandAction').val();
            $('#brandError').empty();
            if (!validLogo(logoInput[0].files[0])) {
                $('#brandError').text('Use JPG, PNG or WEBP logos up to 2 MB');
                return false;
            }
            busy = true;
            $('#btnBrandSubmit').prop('disabled', true).text('Saving...');
            $.ajax({ url:endpoint, type:'POST', data:new FormData(element), processData:false, contentType:false, dataType:'json' })
                .done(r => { if (r.status === 'success') location.href = 'admin.php?pg-url=brands&msg=' + (action === 'create' ? 1 : 2); else $('#brandError').text(r.message); })
                .fail(xhr => $('#brandError').text(errorMessage(xhr)))
                .always(() => { busy = false; $('#btnBrandSubmit').prop('disabled', false).text('Submit'); });
            return false;
        }
    });
    modal.on('hide.bs.modal', function (e) { if (busy) e.preventDefault(); }).on('hidden.bs.modal', revokePreview);
    
    $('#brandList').DataTable({
        order: [[0, 'desc']],
        responsive: true,
        autoWidth: false,
        columnDefs: [
            {
                targets: 6,
                orderable: false
            }
        ],
        buttons: [
          "copy",
          {
              extend: "csvHtml5",
              text: "CSV",
              filename: "Brand",
              title: "Brand"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Brand",
              title: "Brand"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Brand",
              title: "Brand"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#brandList_wrapper .col-md-6:eq(0)');

})(jQuery);
</script>

<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['login_id'])) {
    echo 'Login required';
    return;
}

$_SESSION['category_csrf'] ??= bin2hex(random_bytes(32));

function categoryEscape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$data = $conn->query("SELECT c.*, p.name AS parent_name, (SELECT COUNT(*) FROM product_category_images i WHERE i.category_id=c.id) AS image_count FROM product_categories c LEFT JOIN product_categories p ON p.id=c.parent_id ORDER BY c.id DESC");
?>
<!-- DataTables -->
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Categories</h3>
            </div>
            <div class="card-body">
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2','4'], true)): ?>
                    <div class="alert alert-success">
                        <i class="icon fas fa-check-circle"></i>
                        <?=['1'=>'Category created successfully','2'=>'Category updated successfully','4'=>'Category cloned successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): ?>
                    <div class="alert alert-danger">
                        <i class="icon fas fa-check-circle"></i>
                        <?= ['3'=>'Category deleted successfully'][$_GET['msg']] ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
                <div id="categoryMessage" role="alert"></div>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openCategory('add')">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <table id="categoryList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>Parent Category</th>
                            <th>Images</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                            while ($row = $data->fetch_assoc()):
                        ?>
                            <tr class="text-center">
                                <?php 
                                    foreach (['id','name','slug','parent_name','image_count'] as $field): 
                                ?>
                                    <td><?= categoryEscape($row[$field] ?? '') ?></td>
                                <?php 
                                    endforeach; 
                                ?>
                                <td><span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span></td>
                                <td class="text-nowrap">
                                    <?php 
                                        foreach (['view'=>'eye','edit'=>'edit','clone'=>'copy','delete'=>'trash-alt'] as $action=>$icon): 
                                    ?>
                                        <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : ($action === 'clone' ? 'btn-warning' : 'btn-info') ?> category-action" data-action="<?= $action ?>" data-id="<?= categoryEscape($row['id']) ?>" title="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i>
                                        </button>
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
<div class="modal fade" id="add-category-modal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="category-modal-title">
                </h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="categoryError" class="text-danger mb-2" role="alert">
                </div>
                <form id="frmCategory" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= categoryEscape($_SESSION['category_csrf']) ?>">
                    <input type="hidden" name="categoryId" id="categoryId">
                    <input type="hidden" name="categoryAction" id="categoryAction">
                    <input type="hidden" name="primaryImageId" id="primaryImageId">
                    <div class="row">
                            <?php foreach (['Name'=>150,'Slug'=>150] as $field=>$max): ?>
                            <div class="col-md-4"><div class="form-group"><label for="category<?= $field ?>"><?= $field ?><span class="text-danger">*</span></label><input class="form-control" id="category<?= $field ?>" name="category<?= $field ?>" maxlength="<?= $max ?>" required></div></div>
                            <?php endforeach; ?>
                            <div class="col-md-4"><div class="form-group"><label for="categoryParentId">Parent Category</label><select class="form-control" id="categoryParentId" name="categoryParentId"></select></div></div>
                            <div class="col-md-4">
                            <div class="form-group">
                                <label for="categoryImages">Category Images</label>
                                <input type="file" class="form-control" name="categoryImages[]" id="categoryImages" accept="image/jpeg,image/png,image/webp" multiple><small class="text-muted">Max 2 MB each. New uploads replace existing images.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="d-block">Status<span class="text-danger">*</span></label>
                                <label class="mr-3">
                                <input type="radio" name="categoryStatus" value="1"> Active</label>
                                <label>
                                <input type="radio" name="categoryStatus" value="2" checked> In-Active</label>
                            </div>
                        </div>
                    </div>
                    <div class="row" id="categoryImagePreview">
                    </div>
                    <div id="categoryAudit" class="text-muted mb-3">
                    </div>
                    <button type="submit" id="btnSubmit" class="btn btn-primary">Submit</button>
                </form>
            </div>
        </div>
    </div>
</div>
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- jquery-validation -->
<script src="plugins/jquery-validation/jquery.validate.min.js"></script>
<script src="plugins/jquery-validation/additional-methods.min.js"></script>
<!-- DataTables  & Plugins -->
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
    const form = $('#frmCategory');
    let existingImages = [], busy = false, urls = [];
    const fields = { Name: 'name', Slug: 'slug' };
    function errorMessage(xhr) { return xhr.responseJSON?.message || 'Unable to complete request'; }
    function message(text) { $('#categoryMessage').empty().append($('<div>', { class: 'alert alert-danger' }).text(text)); }
    
    function renderImages(files, fresh, readonly) {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        const container = $('#categoryImagePreview').empty();
        $('#primaryImageId').val('');
        if (!files.length) {
            container.text('No images available');
            return;
        }
        let selected = fresh ? 0 : files.findIndex(image => Number(image.is_primary) === 1);
        if (selected < 0)
            selected = 0;
        files.forEach((image, index) => {
            const value = fresh ? String(index + 1) : String(image.id);
            const src = fresh ? URL.createObjectURL(image) : 'image/categories/' + encodeURIComponent(image.image);
            if (fresh)
                urls.push(src);
            const card = $('<div>', { class: 'border rounded p-2 text-center h-100' });
            card.append($('<a>', { href: src, target: '_blank', rel: 'noopener noreferrer' }).append($('<img>', { src, alt: 'Category image', class: 'img-thumbnail' }).css({ width: '100%', height: '130px', objectFit: 'contain' })));
            if (readonly) {
                if (Number(image.is_primary) === 1)
                    card.append($('<div>', { class: 'text-success' }).text('Primary Image'));
            }
            else {
                const radio = $('<input>', { type: 'radio', name: 'primaryImage', value }).prop('checked', index === selected);
                radio.on('change', () => $('#primaryImageId').val(value));
                card.append($('<label>', { class: 'd-block mt-2' }).append(radio, ' Is Primary'));
                if (index === selected)
                    $('#primaryImageId').val(value);
            }
            container.append($('<div>', { class: 'col-md-3 col-6 mb-2' }).append(card));
        });
    }

    function renderParents(parents, current) {
        const select = $('#categoryParentId').empty().append($('<option>', {value: '', text: 'No parent (root category)'}));
        const tree = new Map(parents.map(p => [String(p.id), p]));
        parents.forEach(p => {
            let cursor = String(p.id), seen = new Set();
            while (cursor) {
                if (cursor === String(current.id || '') || seen.has(cursor)) return;
                seen.add(cursor); cursor = String(tree.get(cursor)?.parent_id || '');
            }
            select.append($('<option>', {value: p.id, text: p.name + (Number(p.status) === 1 ? '' : ' (In-Active)')}));
        });
        select.val(String(current.parent_id || ''));
    }
    window.openCategory = function (action, id) {
        if (busy)
            return;
        busy = true;
        $.getJSON('product-category-src.php', { action, id }).done(response => {
            if (response.status !== 'success') {
                message(response.message);
                return;
            }
            form[0].reset();
            validator.resetForm();
            form.find('.is-invalid').removeClass('is-invalid');
            form.find(':input').prop('disabled', false);
            $('#categoryError,#categoryAudit').empty();
            const data = response.data, p = action === 'add' ? {} : data.category;
            $('#categoryId').val(p.id || '');
            $('#categoryAction').val(action === 'add' ? 'create' : action === 'clone' ? 'clone' : 'update');
            $('#category-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : action === 'clone' ? 'Clone' : 'View') + ' Category' + (p.name ? ' - ' + p.name : ''));
            Object.entries(fields).forEach(([key, col]) => $('#category' + key).val(p[col] ?? ''));
            form.find('[name=categoryStatus]').filter(function () { return this.value === String(p.status ?? 2); }).prop('checked', true);
            renderParents(data.parents, action === 'clone' ? {parent_id: p.parent_id} : p);
            existingImages = data.images || [];
            renderImages(existingImages, false, action === 'view');
            if (action === 'clone') {
                $('#categoryName').val(p.clone_name);
                $('#categorySlug').val(p.clone_slug);
                form.find('[name=categoryStatus][value=2]').prop('checked', true);
                $('#categoryAudit').text('Cloning category #' + p.id + '. Existing images will be copied unless you select new images. Products and child categories are not copied.');
            } else if (action !== 'add')
                $('#categoryAudit').text('Created: ' + (p.created_at || '—') + ' | By: ' + (p.created_by || '—') + ' | Updated: ' + (p.updated_at || '—') + ' | By: ' + (p.updated_by || '—'));
            if (action === 'view')
                form.find(':input').prop('disabled', true);
            $('#btnSubmit').text(action === 'clone' ? 'Clone' : 'Submit').toggle(action !== 'view');
            $('#add-category-modal').modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    };

    $('#categoryList').on('click', '.category-action', function () {
        const action = $(this).attr('data-action'), id = $(this).attr('data-id');
        if (action !== 'delete') {
            openCategory(action, id);
            return;
        }
        if (busy || !confirm('Are you sure you want to delete this category?'))
            return;
        busy = true;
        $.post('product-category-src.php', { categoryAction: 'delete', categoryId: id, csrf_token: form.find('[name=csrf_token]').val() }, null, 'json').done(r => {
            if (r.status === 'success')
                location.href = 'admin.php?pg-url=categories&msg=3';
            else
                message(r.message);
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    });

    $('#categoryName').on('input', function () { if ($('#categoryAction').val() === 'create')
        $('#categorySlug').val(this.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 150).replace(/-$/, '')); 
    });

    $('#categoryImages').on('change', function () {
     renderImages(this.files.length ? Array.from(this.files) : existingImages, !!this.files.length, false); 
    });

    $.validator.addMethod('categorySlugFormat', v => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v), 'Use lowercase letters, numbers and hyphens');
    const validator = form.validate({
        rules: {
            categoryName: {
                required: true,
                minlength: 3,
                maxlength: 150,
                normalizer: v => v.trim()
            },
            categorySlug: {
                required: true,
                minlength: 3,
                maxlength: 150,
                categorySlugFormat: true,
                normalizer: v => v.trim()
            }
        },
        messages: {
            categoryName: {
                required: "Please enter category name",
                minlength: "Minimum 3 characters required",
                maxlength: "Maximum 150 characters allowed"
            },
            categorySlug: {
                required: "Please enter category slug",
                minlength: "Minimum 3 characters required",
                maxlength: "Maximum 150 characters allowed",
                categorySlugFormat: "Use only lowercase letters, numbers and hyphens"
            }
        },
        errorElement: 'span', 
        errorClass: 'error invalid-feedback',
        errorPlacement: function (error, element) { error.insertAfter(element); },
        highlight: function (element) {
            $(element).addClass('is-invalid');
        },
        unhighlight: function (element) {
            $(element).removeClass('is-invalid');
        },
        submitHandler: function (element) {
            if (busy)
                return false;
            const files = $('#categoryImages')[0].files, action = $('#categoryAction').val();
            $('#categoryError').empty();
            if (Array.from(files).some(f => f.size > 2097152 || !['image/jpeg', 'image/png', 'image/webp'].includes(f.type))) {
                $('#categoryError').text('Use JPG, PNG or WEBP images up to 2 MB');
                return false;
            }
            busy = true;
            $('#btnSubmit').prop('disabled', true).text('Saving...');
            $.ajax({ url: 'product-category-src.php', type: 'POST', data: new FormData(element), processData: false, contentType: false, dataType: 'json' }).done(r => {
                if (r.status === 'success')
                    location.href = 'admin.php?pg-url=categories&msg=' + (action === 'create' ? 1 : action === 'clone' ? 4 : 2);
                else
                    $('#categoryError').text(r.message);
            }).fail(xhr => $('#categoryError').text(errorMessage(xhr))).always(() => { busy = false; $('#btnSubmit').prop('disabled', false).text(action === 'clone' ? 'Clone' : 'Submit'); });
            return false;
        }
    });

    $('#add-category-modal').on('hide.bs.modal', function (e) { if (busy)
        e.preventDefault(); }).on('hidden.bs.modal', function () { urls.forEach(url => URL.revokeObjectURL(url)); urls = []; });
    
    $('#categoryList').DataTable({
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
              filename: "Category",
              title: "Category"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Category",
              title: "Category"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Category",
              title: "Category"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#categoryList_wrapper .col-md-6:eq(0)');
})(jQuery);
</script>

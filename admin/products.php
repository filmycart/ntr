<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['login_id'])) {
    echo 'Login required';
    return;
}

$_SESSION['product_csrf'] ??= bin2hex(random_bytes(32));

function productEscape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$data = $conn->query("
    SELECT
        p.*,
        b.name AS brand_name,
        (
            SELECT GROUP_CONCAT(
                c.name
                ORDER BY c.id
                SEPARATOR ', '
            )
            FROM product_categories AS c
            WHERE FIND_IN_SET(c.id, p.category_id)
        ) AS category_names,

        variants.variant_ids,
        variants.sku,
        variants.combination_key,
        variants.price,
        variants.sale_price,
        variants.stock,
        variants.variant_status,
        variants.attribute_details,
        COALESCE(variants.total_variants, 0) AS total_variants,
        COALESCE(variants.total_stock, 0) AS total_stock
    FROM product AS p
    LEFT JOIN brands AS b ON b.id = p.brand_id
    LEFT JOIN (
        SELECT
            pv.product_id,
            GROUP_CONCAT(
                pv.id ORDER BY pv.id DESC
            ) AS variant_ids,

            GROUP_CONCAT(
                pv.sku ORDER BY pv.id DESC
            ) AS sku,

            GROUP_CONCAT(
                pv.combination_key ORDER BY pv.id DESC
            ) AS combination_key,

            GROUP_CONCAT(
                pv.price ORDER BY pv.id DESC
            ) AS price,

            GROUP_CONCAT(
                COALESCE(pv.sale_price, 'NULL')
                ORDER BY pv.id DESC
            ) AS sale_price,

            GROUP_CONCAT(
                pv.stock ORDER BY pv.id DESC
            ) AS stock,

            GROUP_CONCAT(
                pv.status ORDER BY pv.id DESC
            ) AS variant_status,

            GROUP_CONCAT(
                COALESCE(va.attribute_details, '')
                ORDER BY pv.id DESC
                SEPARATOR ' | '
            ) AS attribute_details,

            COUNT(pv.id) AS total_variants,

            SUM(pv.stock) AS total_stock

        FROM product_variants AS pv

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
            ON va.variant_id = pv.id

        GROUP BY pv.product_id

    ) AS variants
        ON variants.product_id = p.id

    ORDER BY p.name DESC
");
?>
<!-- DataTables -->
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Products</h3>
            </div>
            <div class="card-body">
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2','4'], true)): ?>
                    <div class="alert alert-success">
                        <i class="icon fas fa-check-circle"></i>
                        <?=['1'=>'Product created successfully','2'=>'Product updated successfully','4'=>'Product cloned successfully. Review the inactive copy and update its stock before publishing.'][$_GET['msg']] ?>
                      <button type="button" class="close"
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): ?>
                    <div class="alert alert-danger">
                        <i class="icon fas fa-check-circle"></i>
                        <?= ['3'=>'Product deleted successfully'][$_GET['msg']] ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
                <div id="productMessage" role="alert"></div>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openProduct('add')">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <table id="productList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>Brand</th>
                            <th>Slug</th>
                            <th>SKU</th>
                            <th>Price</th>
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
                                    foreach (['id','name','brand_name','slug','sku','price'] as $field): 
                                ?>
                                    <td><?= productEscape($row[$field] ?? ($field === 'brand_name' ? 'Unassigned' : '')) ?></td>
                                <?php 
                                    endforeach; 
                                ?>
                                <td><span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span></td>
                                <td class="text-nowrap">
                                    <?php 
                                        foreach (['view'=>'eye','edit'=>'edit','clone'=>'copy','delete'=>'trash-alt'] as $action=>$icon): 
                                    ?>
                                        <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : ($action === 'clone' ? 'btn-warning' : 'btn-info') ?> product-action" data-action="<?= $action ?>" data-id="<?= productEscape($row['id']) ?>" title="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i>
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
<div class="modal fade" id="add-product-modal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="product-modal-title">
                </h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="productError" class="text-danger mb-2" role="alert">
                </div>
                <form id="frmProduct" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= productEscape($_SESSION['product_csrf']) ?>">
                    <input type="hidden" name="productId" id="productId">
                    <input type="hidden" name="productAction" id="productAction">
                    <input type="hidden" name="primaryImageId" id="primaryImageId">
                    <div class="row">
                        <?php foreach (['Name'=>100,'Slug'=>30,'Type'=>30,'Material'=>30,'Weight'=>5,'Dimension'=>5] as $field=>$max): ?>
                            <div class="col-md-4 col-12">
                                <div class="form-group">
                                    <label for="product<?= $field ?>"><?= $field ?><span class="text-danger">*</span>
                                    </label>
                                    <input class="form-control" id="product<?= $field ?>" name="product<?= $field ?>" maxlength="<?= $max ?>" required>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="productBrand">Brand<span class="text-danger">*</span></label>
                                <select class="form-control" id="productBrand" name="productBrand" required>
                                    <option value="">Select Brand</option>
                                </select>
                                <small id="productBrandHelp" class="text-muted"></small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Category<span class="text-danger">*</span></label>
                                <div id="productCategoryList">
                                </div>
                                <div id="productCategoryError">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="productImages">Product Images<span class="text-danger">*</span></label>
                                <input type="file" class="form-control" name="productImages[]" id="productImages" accept="image/jpeg,image/png,image/webp" multiple><small class="text-muted">Max 2 MB each. New uploads replace existing images.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="d-block">Status<span class="text-danger">*</span></label>
                                <label class="mr-3">
                                <input type="radio" name="productStatus" value="1"> Active</label>
                                <label>
                                <input type="radio" name="productStatus" value="2" checked> In-Active</label>
                            </div>
                        </div>
                    </div>
                    <div class="row" id="productImagePreview">
                    </div>
                    <div class="form-group">
                        <label for="productDesc">Description<span class="text-danger">*</span>
                        </label>
                        <textarea class="form-control" id="productDesc" name="productDesc" rows="5" maxlength="5000" required>
                        </textarea>
                    </div>
                    <div id="productAudit" class="text-muted mb-3">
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
    const form = $('#frmProduct');
    let existingImages = [], busy = false, urls = [];
    const fields = { Name: 'name', Slug: 'slug', Type: 'type', Material: 'material', Weight: 'weight', Dimension: 'dimension', Desc: 'description' };
    function errorMessage(xhr) { return xhr.responseJSON?.message || 'Unable to complete request'; }
    function message(text) { $('#productMessage').empty().append($('<div>', { class: 'alert alert-danger' }).text(text)); }
    
    function renderImages(files, fresh, readonly) {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        const container = $('#productImagePreview').empty();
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
            const src = fresh ? URL.createObjectURL(image) : 'image/products/' + encodeURIComponent(image.image);
            if (fresh)
                urls.push(src);
            const card = $('<div>', { class: 'border rounded p-2 text-center h-100' });
            card.append($('<a>', { href: src, target: '_blank', rel: 'noopener noreferrer' }).append($('<img>', { src, alt: 'Product image', class: 'img-thumbnail' }).css({ width: '100%', height: '130px', objectFit: 'contain' })));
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

    function renderCategories(categories, selected) {
        const container = $('#productCategoryList').empty();
        categories.forEach(c => {
            const id = 'productCategory_' + c.id;
            const label = (c.parent_name ? c.parent_name + ' / ' : '') + c.name + (Number(c.status) === 1 ? '' : ' (In-Active)');
            container.append($('<div>', { class: 'custom-control custom-checkbox' }).append($('<input>', { type: 'checkbox', class: 'custom-control-input', id, name: 'productCategory[]', value: c.id }).prop('checked', selected.includes(String(c.id))), $('<label>', { class: 'custom-control-label', for: id }).text(label)));
        });
        if (!categories.length)
            container.text('No active categories available');
    }
    function renderBrands(brands, selected) {
        const select = $('#productBrand').empty();
        select.append($('<option>', { value: '', text: 'Select Brand' }));
        brands.forEach(brand => {
            const label = brand.name + (Number(brand.status) === 1 ? '' : ' (In-Active)');
            select.append($('<option>', { value: String(brand.id), text: label }));
        });
        select.val(String(selected ?? ''));
        if (select.val() === null) select.val('');
        $('#productBrandHelp').text(brands.some(b => Number(b.status) === 1)
            ? '' : 'No active brands available. Activate or create a brand in Brand Management.');
    }

    window.openProduct = function (action, id) {
        if (busy)
            return;
        busy = true;
        $.getJSON('product-src.php', { action, id }).done(response => {
            if (response.status !== 'success') {
                message(response.message);
                return;
            }
            form[0].reset();
            validator.resetForm();
            form.find('.is-invalid').removeClass('is-invalid');
            form.find(':input').prop('disabled', false);
            $('#productError,#productAudit,#productCategoryError').empty();
            const data = response.data, p = action === 'add' ? {} : data.product;
            $('#productId').val(p.id || '');
            $('#productAction').val(action === 'add' ? 'create' : 'update');
            $('#product-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View') + ' Product' + (p.name ? ' - ' + p.name : ''));
            Object.entries(fields).forEach(([key, col]) => $('#product' + key).val(p[col] ?? ''));
            form.find('[name=productStatus]').filter(function () { return this.value === String(p.status ?? 2); }).prop('checked', true);
            renderCategories(data.categories, String(p.category_id || '').split(','));
            renderBrands(data.brands, p.brand_id);
            existingImages = data.images || [];
            renderImages(existingImages, false, action === 'view');
            if (action !== 'add')
                $('#productAudit').text('Created: ' + (p.created_at || '—') + ' | By: ' + (p.created_by || '—') + ' | Updated: ' + (p.updated_at || '—') + ' | By: ' + (p.updated_by || '—'));
            if (action === 'view')
                form.find(':input').prop('disabled', true);
            $('#btnSubmit').toggle(action !== 'view');
            $('#add-product-modal').modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    };

    $('#productList').on('click', '.product-action', function () {
        const action = $(this).attr('data-action'), id = $(this).attr('data-id');
        if (!['delete', 'clone'].includes(action)) {
            openProduct(action, id);
            return;
        }
        const cloning = action === 'clone';
        const prompt = cloning
            ? 'Clone this product, including its images and variants? The copy will be inactive with zero stock.'
            : 'Are you sure you want to delete this product?';
        if (busy || !confirm(prompt))
            return;
        busy = true;
        const button = $(this).prop('disabled', true);
        $.post('product-src.php', { productAction: action, productId: id, csrf_token: form.find('[name=csrf_token]').val() }, null, 'json').done(r => {
            if (r.status === 'success')
                location.href = 'admin.php?pg-url=products&msg=' + (cloning ? '4' : '3');
            else
                message(r.message);
        }).fail(xhr => message(errorMessage(xhr))).always(() => {
            busy = false;
            button.prop('disabled', false);
        });
    });

    $('#productName').on('input', function () { if ($('#productAction').val() === 'create')
        $('#productSlug').val(this.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 30).replace(/-$/, '')); 
    });

    $('#productImages').on('change', function () {
     renderImages(this.files.length ? Array.from(this.files) : existingImages, !!this.files.length, false); 
    });

    $.validator.addMethod('productSlugFormat', v => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v), 'Use lowercase letters, numbers and hyphens');
    const validator = form.validate({
        rules: {
            productBrand: { required: true },
            productName: {
                required: true,
                minlength: 3,
                maxlength: 100
            },
            productSlug: {
                required: true,
                minlength: 3,
                maxlength: 30,
                productSlugFormat: true
            },
            productType: {
                required: true,
                minlength: 3,
                maxlength: 30
            },
            productMaterial: {
                required: true,
                minlength: 3,
                maxlength: 30
            },
            productWeight: {
                required: true,
                number: true,
                min: 0.000001,
                maxlength: 5
            },
            productDimension: {
                required: true,
                minlength: 2,
                maxlength: 5
            },
            productDesc: {
                required: true,
                minlength: 10,
                maxlength: 5000
            },
            'productCategory[]': {
                required: true
            }
        },
        messages: {
          productBrand: { required: 'Please select a brand' },
          productName: {
              required: "Please enter name",
              minlength: "Minimum 3 characters required",
              maxlength: "Maximum 100 characters allowed"
          },
          productSlug: {
              required: "Please enter slug",
              minlength: "Minimum 3 characters required",
              maxlength: "Maximum 30 characters allowed"
          },
          productType: {
              required: "Please enter type",
              minlength: "Minimum 3 characters required",
              maxlength: "Maximum 10 characters allowed"
          },
          productMaterial: {
              required: "Please enter material",
              minlength: "Minimum 3 characters required",
              maxlength: "Maximum 30 characters allowed"
          },
          productWeight: {
              required: "Please enter weight",
              minlength: "Minimum 2 characters required",
              maxlength: "Maximum 5 characters allowed",
              number: 'Please enter only number'
          },
          productDimension: {
              required: "Please enter dimension",
              minlength: "Minimum 2 characters required",
              maxlength: "Maximum 5 characters allowed"
          },
          productDesc: {
              required: "Please enter description",
              minlength: "Minimum 10 characters required",
              maxlength: "Maximum 5000 characters allowed"
          },
          'productCategory[]': {
            required: 'Please select at least one category'/*,
            minCategory: 'Please select at least one category'*/
          }
        },
        errorElement: 'span', 
        errorClass: 'error invalid-feedback',
        errorPlacement: function (error, element) { if (element.attr('name') === 'productCategory[]')
            error.appendTo('#productCategoryError');
        else
            error.insertAfter(element); },
        highlight: function (element) {
            $(element).addClass('is-invalid');
        },
        unhighlight: function (element) {
            $(element).removeClass('is-invalid');
        },
        submitHandler: function (element) {
            if (busy)
                return false;
            const files = $('#productImages')[0].files, action = $('#productAction').val();
            $('#productError').empty();
            if (!form.find('[name="productCategory[]"]:checked').length) {
                $('#productError').text('Select at least one category');
                return false;
            }
            if (action === 'create' && !files.length) {
                $('#productError').text('Select at least one image');
                return false;
            }
            if (Array.from(files).some(f => f.size > 2097152 || !['image/jpeg', 'image/png', 'image/webp'].includes(f.type))) {
                $('#productError').text('Use JPG, PNG or WEBP images up to 2 MB');
                return false;
            }
            busy = true;
            $('#btnSubmit').prop('disabled', true).text('Saving...');
            $.ajax({ url: 'product-src.php', type: 'POST', data: new FormData(element), processData: false, contentType: false, dataType: 'json' }).done(r => {
                if (r.status === 'success')
                    location.href = 'admin.php?pg-url=products&msg=' + (action === 'create' ? 1 : 2);
                else
                    $('#productError').text(r.message);
            }).fail(xhr => $('#productError').text(errorMessage(xhr))).always(() => { busy = false; $('#btnSubmit').prop('disabled', false).text('Submit'); });
            return false;
        }
    });

    $('#add-product-modal').on('hide.bs.modal', function (e) { if (busy)
        e.preventDefault(); }).on('hidden.bs.modal', function () { urls.forEach(url => URL.revokeObjectURL(url)); urls = []; });
    
    $('#productList').DataTable({
        order: [[0, 'desc']],
        responsive: true,
        autoWidth: false,
        columnDefs: [
            {
                targets: 7,
                orderable: false
            }
        ],
        buttons: [
          "copy",
          {
              extend: "csvHtml5",
              text: "CSV",
              filename: "Product",
              title: "Product"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Product",
              title: "Product"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Product",
              title: "Product"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#productList_wrapper .col-md-6:eq(0)');
})(jQuery);
</script>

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
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
  }

  $data = $conn->query("
                SELECT 
                  c.*,
                p.name AS parent_name
                FROM product_categories c
                LEFT JOIN product_categories p 
                ON p.id = c.parent_id
                ORDER BY c.id DESC
          ");
?>
<!-- DataTables CSS -->
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<!-- Main Content -->
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <!-- Card Header -->
            <div class="card-header">
                <h3 class="card-title">Categories</h3>
            </div>
            <!-- Card Body -->
            <div class="card-body">
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2'], true)): ?>
                    <div class="alert alert-success"><i class="icon fas fa-check-circle"></i><?=['1'=>'Category created successfully','2'=>'Category updated successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"Z
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): ?>
                    <div class="alert alert-danger"><i class="icon fas fa-check-circle"></i><?= ['3'=>'Category deleted successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"Z
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <div id="categoryMessage" role="alert"></div>
                <!-- Create Category Button -->
                <div class="text-right mb-3">
                    <button
                        class="btn btn-info btn-sm"
                        onclick="openCategory('add')">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <!-- Category List -->
                <table id="categoryList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>Parent Category</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                            <tr class="text-center">
                                <td>
                                    <?= (int)$row['id'] ?>
                                </td>
                                <td>
                                    <?= categoryEscape($row['name']) ?>
                                </td>
                                <td>
                                    <?= categoryEscape($row['slug']) ?>
                                </td>
                                <td>
                                    <?= categoryEscape(
                                        $row['parent_name'] ?? 'Root'
                                    ) ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span>
                                </td>
                                <td>
                                    <!-- View Category -->
                                    <button
                                        class="btn btn-info btn-sm"
                                        title="View"
                                        onclick="openCategory(
                                            'view',
                                            <?= (int)$row['id'] ?>
                                        )">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <!-- Edit Category -->
                                    <button
                                        class="btn btn-info btn-sm"
                                        title="Edit"
                                        onclick="openCategory(
                                            'edit',
                                            <?= (int)$row['id'] ?>
                                        )">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <!-- Delete Category -->
                                    <button
                                        class="btn btn-danger btn-sm"
                                        title="Delete"
                                        onclick="deleteCategory(
                                            <?= (int)$row['id'] ?>
                                        )">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <!-- /.card-body -->
        </div>
        <!-- /.card -->
    </div>
    <!-- /.container-fluid -->
</section>
<!-- Category Modal -->
<div class="modal fade" id="category-modal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <!-- Modal Header -->
            <div class="modal-header">
                <h4 class="modal-title" id="category-modal-title"></h4>
                <button
                    class="close"
                    data-dismiss="modal"
                    aria-label="Close">
                    &times;
                </button>
            </div>
            <!-- Modal Body -->
            <div class="modal-body">
                <div
                    id="categoryError"
                    class="text-danger mb-2"
                    role="alert">
                </div>
                <form id="frmCategory" method="post">
                    <!-- Hidden Fields -->
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?=categoryEscape(
                            $_SESSION['category_csrf']
                        ) ?>">
                    <input
                        type="hidden"
                        name="categoryId"
                        id="categoryId">

                    <input
                        type="hidden"
                        name="categoryAction"
                        id="categoryAction">

                    <!-- Category Name and Slug -->
                    <div class="row">
                        <!-- Category Name -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="categoryName">
                                    Name
                                    <span class="text-danger">*</span>
                                </label>
                                <input
                                    class="form-control"
                                    id="categoryName"
                                    name="categoryName"
                                    maxlength="150"
                                    required>
                            </div>
                        </div>
                        <!-- Category Slug -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="categorySlug">
                                    Slug
                                    <span class="text-danger">*</span>
                                </label>
                                <input
                                    class="form-control"
                                    id="categorySlug"
                                    name="categorySlug"
                                    maxlength="150"
                                    required>
                            </div>
                        </div>
                    </div>
                    <!-- Parent Category and Status -->
                    <div class="row">
                        <!-- Parent Category -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="categoryParent">
                                    Parent Category
                                </label>
                                <select
                                    class="form-control"
                                    name="categoryParent"
                                    id="categoryParent">
                                    <option value="">
                                        None (Root)
                                    </option>
                                </select>
                            </div>
                        </div>
                        <!-- Category Status -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="d-block">
                                    Status
                                </label>
                                <label class="mr-3">
                                    <input
                                        type="radio"
                                        name="categoryStatus"
                                        value="1">
                                    Active
                                </label>
                                <label>
                                    <input
                                        type="radio"
                                        name="categoryStatus"
                                        value="2"
                                        checked>
                                    In-Active
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- Category Audit Information -->
                    <div
                        id="categoryAudit"
                        class="text-muted mb-3">
                    </div>
                    <!-- Submit Button -->
                    <button
                        class="btn btn-primary"
                        id="categorySubmit"
                        type="submit">
                        Submit
                    </button>
                </form>
            </div>
            <!-- /.modal-body -->
        </div>
        <!-- /.modal-content -->
    </div>
    <!-- /.modal-dialog -->
</div>
<!-- /.modal -->
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- jQuery Validation -->
<script src="plugins/jquery-validation/jquery.validate.min.js"></script>
<script src="plugins/jquery-validation/additional-methods.min.js"></script>
<!-- DataTables & Plugins -->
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
<!-- AdminLTE App -->
<!-- <script src="dist/js/adminlte.min.js"></script> -->
<!-- AdminLTE Demo -->
<!-- <script src="dist/js/demo.js"></script> -->
<script>
    $(function () {
        /*
        |--------------------------------------------------------------------------
        | Initialize Category DataTable
        |--------------------------------------------------------------------------
        */
        $('#categoryList').DataTable({
            order: [[0, 'desc']],
            responsive: true,
            autoWidth: false,
            columnDefs: [
                {
                    targets: 5,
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

        /*
        |--------------------------------------------------------------------------
        | Custom Slug Validation
        |--------------------------------------------------------------------------
        */
        $.validator.addMethod(
            'categorySlugFormat',
            function (value) {
                return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value);
            },
            'Use lowercase letters, numbers and hyphens'
        );
        /*
        |--------------------------------------------------------------------------
        | Category Form Validation
        |--------------------------------------------------------------------------
        */

        $('#frmCategory').validate({
            rules: {
                categoryName: {
                    required: true,
                    maxlength: 150
                },
                categorySlug: {
                    required: true,
                    maxlength: 150,
                    categorySlugFormat: true
                }
            },
            errorElement: 'span', 
            errorClass: 'error invalid-feedback',
            highlight: function (element) {
                $(element).addClass('is-invalid');
            },
            unhighlight: function (element) {
                $(element).removeClass('is-invalid');
            },
            submitHandler: function (form) {
                const data = $(form).serialize();
                const categoryAction = $(form)
                    .find('[name="categoryAction"]').val();

                console.log("data", data);
                console.log("categoryAction", categoryAction);

                $('#categorySubmit').prop('disabled', true);
                $.post(
                    'product-category-src.php',
                    data,
                    null,
                    'json'
                )
                .done(function (response) {
                    if (response.status === 'success') {
                        //location.reload();
                        if(categoryAction == 'create'){
                          window.location.href = 'admin.php?pg-url=categories&msg=1';
                        }else if(categoryAction == 'update'){
                          window.location.href = 'admin.php?pg-url=categories&msg=2';
                        }                        
                    } else {
                        $('#categoryError').text(response.message);
                    }
                })
                .fail(function (xhr) {
                    $('#categoryError').text(
                        xhr.responseJSON?.message || 'Request failed'
                    );
                })
                .always(function () {
                    $('#categorySubmit').prop('disabled', false);
                });
                return false;
            }
        });

        /*
        |--------------------------------------------------------------------------
        | Automatically Generate Category Slug
        |--------------------------------------------------------------------------
        */

        $('#categoryName').on('input', function () {
            if ($('#categoryAction').val() === 'create') {
                const slug = $(this).val()
                    .normalize('NFKD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '');
                $('#categorySlug').val(slug);
            }
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Open Category Modal - Add, View and Edit
    |--------------------------------------------------------------------------
    */

    function openCategory(action, id) {
        const form = $('#frmCategory');
        // Reset category form
        form[0].reset();
        // Reset validation errors
        form.validate().resetForm();
        // Clear previous messages
        $('#categoryError, #categoryAudit').empty();
        // Enable all form inputs
        form.find(':input').prop('disabled', false);
        // Display submit button
        $('#categorySubmit').show();

        /*
        |--------------------------------------------------------------------------
        | Fetch Category Details
        |--------------------------------------------------------------------------
        */
        $.getJSON(
            'product-category-src.php',{
                action: action,
                id: id
            }
        )
        .done(function (response) {
            const category = response.data.category;
            const categories = response.data.categories;

            /*
            |--------------------------------------------------------------------------
            | Exclude Current Category and Its Child Categories
            |--------------------------------------------------------------------------
            */

            const excluded = new Set(
                id ? [String(id)] : []
            );

            let changed = true;

            while (changed) {
                changed = false;

                categories.forEach(function (row) {
                    if (
                        excluded.has(String(row.parent_id)) &&
                        !excluded.has(String(row.id))
                    ) {
                        excluded.add(String(row.id));
                        changed = true;
                    }
                });
            }

            /*
            |--------------------------------------------------------------------------
            | Populate Parent Category Dropdown
            |--------------------------------------------------------------------------
            */

            const select = $('#categoryParent')
                .empty()
                .append(
                    new Option('None (Root)', '')
                );

            categories.forEach(function (row) {
                if (!excluded.has(String(row.id))) {
                    const categoryName = row.name +
                        (
                            Number(row.status) === 2
                                ? ' (In-Active)'
                                : ''
                        );

                    select.append(
                        new Option(categoryName, row.id)
                    );
                }
            });

            /*
            |--------------------------------------------------------------------------
            | Set Category ID and Action
            |--------------------------------------------------------------------------
            */

            $('#categoryId').val(
                category ? category.id : ''
            );

            $('#categoryAction').val(
                category ? 'update' : 'create'
            );

            /*
            |--------------------------------------------------------------------------
            | Set Modal Title
            |--------------------------------------------------------------------------
            */

            const modalTitle =
                action.charAt(0).toUpperCase() +
                action.slice(1) +
                ' Category' +
                (category ? ' - ' + category.name : '');

            $('#category-modal-title').text(modalTitle);

            /*
            |--------------------------------------------------------------------------
            | Populate Category Details
            |--------------------------------------------------------------------------
            */

            if (category) {
                $('#categoryName').val(category.name);
                $('#categorySlug').val(category.slug);
                select.val(
                    category.parent_id === null
                        ? ''
                        : String(category.parent_id)
                );

                form.find('[name=categoryStatus]')
                    .filter(function () {
                        return this.value === String(category.status);
                    })
                    .prop('checked', true);
            }


            /*
            |--------------------------------------------------------------------------
            | View Category - Read Only Mode
            |--------------------------------------------------------------------------
            */

            if (action === 'view') {
                // Disable all form inputs
                form.find(':input').prop('disabled', true);

                // Hide submit button
                $('#categorySubmit').hide();

                // Display audit information
                const auditInformation =
                    'Created: ' +
                    (category.created_at || '—') +
                    ' | Created by: ' +
                    (category.created_by || '—') +
                    ' | Updated: ' +
                    (category.updated_at || '—') +
                    ' | Updated by: ' +
                    (category.updated_by || '—');
                $('#categoryAudit').text(auditInformation);
            }

            // Display category modal
            $('#category-modal').modal('show');
        })

        .fail(function (xhr) {
            alert(
                xhr.responseJSON?.message ||
                'Unable to load category'
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Delete Category
    |--------------------------------------------------------------------------
    */

    function deleteCategory(id) {
        // Confirm category deletion
        if (!confirm('Are you sure you want to delete this category?')) {
            return;
        }

        const csrfToken = $('#frmCategory [name=csrf_token]').val();

        $.post(
            'product-category-src.php',{
                categoryAction: 'delete',
                categoryId: id,
                csrf_token: csrfToken
            },
            null,
            'json'
        )
        .done(function (response) {
            if (response.status === 'success') {
                //location.reload();    
                window.location.href = 'admin.php?pg-url=categories&msg=3';                        
            } else {
                alert(response.message);
            }
        })
        .fail(function (xhr) {
            alert(
                xhr.responseJSON?.message ||
                'Unable to delete category'
            );
        });
    }
</script>
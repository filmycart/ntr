<?php
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['login_id'])) { 
        echo 'Login required'; return; 
    }
    
    $_SESSION['attribute_csrf'] ??= bin2hex(random_bytes(32));

    function attributeEscape($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
    
    $data = $conn->query('SELECT id, name, status FROM attributes ORDER BY id DESC');
?>
  <!-- DataTables -->
  <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
  <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
  <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Attributes</h3></div>
            <div class="card-body">
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2'], true)): ?>
                    <div class="alert alert-success"><i class="icon fas fa-check-circle"></i><?=['1'=>'Attribute created successfully','2'=>'Attribute updated successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"Z
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): ?>
                    <div class="alert alert-danger"><i class="icon fas fa-check-circle"></i><?= ['3'=>'Attribute deleted successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"Z
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <div id="productAttributesMessage" role="alert"></div>
                <div class="text-right mb-3">
                    <button class="btn btn-info btn-sm" onclick="openAttribute('add')">Create Attribute</button>
                </div>
                <table id="attributeList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($row = $data->fetch_assoc()): ?>
                        <tr class="text-center">
                            <td><?= attributeEscape($row['id']) ?></td>
                            <td><?= attributeEscape($row['name']) ?></td>
                            <td>
                                <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>">   <?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span>
                            </td>
                            <td>
                                <button class="btn btn-info btn-sm" title="View" onclick="openAttribute('view','<?= attributeEscape($row['id']) ?>')"><i class="fas fa-eye"></i></button>
                                <button class="btn btn-info btn-sm" title="Edit" onclick="openAttribute('edit','<?= attributeEscape($row['id']) ?>')"><i class="fas fa-edit"></i></button>
                                <button class="btn btn-danger btn-sm" title="Delete" onclick="deleteAttribute('<?= attributeEscape($row['id']) ?>')"><i class="fas fa-trash-alt"></i></button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<div class="modal fade" id="attribute-modal" tabindex="-1" aria-labelledby="attribute-modal-title">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="attribute-modal-title"></h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="attributeError" class="text-danger mb-2" role="alert"></div>
                <form id="frmAttribute" method="post">
                    <input type="hidden" name="csrf_token" value="<?=attributeEscape($_SESSION['attribute_csrf'])?>">
                    <input type="hidden" name="attributeId" id="attributeId">
                    <input type="hidden" name="attributeAction" id="attributeAction">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="attributeName">Name <span class="text-danger">*</span></label>
                                <input class="form-control" id="attributeName" name="attributeName" maxlength="100" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="d-block">Status <span class="text-danger">*</span></label>
                                <label class="mr-3"><input type="radio" name="attributeStatus" value="1" checked> Active</label>
                                <label><input type="radio" name="attributeStatus" value="2">In-Active</label>
                            </div>
                        </div>
                    </div>
                    <button class="btn btn-primary" id="attributeSubmit" type="submit">Submit</button>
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
  <!-- AdminLTE App -->
  <!-- <script src="dist/js/adminlte.min.js"></script> -->
  <!-- AdminLTE for demo purposes -->
  <!-- <script src="dist/js/demo.js"></script> -->
<script>
    const endpoint = 'product-attribute-src.php';
    const page = 'admin.php?pg-url=attributes';
    
    $(function () {
        $('#attributeList').DataTable({
            order: [[0, 'desc']], responsive: true, autoWidth: false,
            columnDefs: [{targets: 3, orderable: false, searchable: false}],
            buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis']
        }).buttons().container().appendTo('#attributeList_wrapper .col-md-6:eq(0)');

        $('#frmAttribute').validate({
            rules: {
                attributeName: {
                    required: true,
                    maxlength: 100,
                    normalizer: function(v) { 
                        return v.trim(); 
                    }
                },
                attributeStatus: {
                    required: true
                }
            },
            messages: {
                attributeName: {
                    required: "Please enter the name.",
                    maxlength: "Attribute name must not exceed 100 characters."
                },
                attributeStatus: {
                    required: "Please select the status."
                }
            },
            errorElement: 'div', 
            errorClass:'text-danger',
            submitHandler: function (form) {
                const data = $(form).serialize();
                $('#attributeError').empty();
                $('#attributeSubmit').prop('disabled', true);
                $.post(endpoint, data, null, 'json')
                    .done(function (r) {                    
                        var submitAction = $('#attributeAction').val();

                        if (r.status === 'success') {
                            location.href=page+'&msg='+(submitAction==='create'?1:2); 
                        } else {
                            $('#variantError').text(r.message);
                        }
                    })
                    .fail(function (x) { $('#attributeError').text(x.responseJSON?.message || 'Request failed'); })
                    .always(function () { $('#attributeSubmit').prop('disabled', false); });
                return false;
            }
        });
    });

    function errorMessage(xhr) { 
        return xhr.responseJSON?.message || 'Unable to complete request'; 
    }
    
    function message(text) { 
        $('#productAttributesMessage').empty().append($('<div>', {
         class: 'alert alert-danger' 
        }).text(text)); 
    }

    function openAttribute(action, id) {
        const form = $('#frmAttribute');
        form[0].reset();
        form.validate().resetForm();
        $('#attributeError').empty();
        form.find(':input').prop('disabled', false);
        $('#attributeSubmit').show();
        $.getJSON(endpoint, {action: action, id: id})
            .done(function (r) {
                if (r.status !== 'success') { alert(r.message); return; }
                const a = r.data.attribute;
                $('#attributeId').val(a ? a.id : '');
                $('#attributeAction').val(a ? 'update' : 'create');
                $('#attribute-modal-title').text(action.charAt(0).toUpperCase() + action.slice(1) + ' Attribute' + (a ? ' - ' + a.name : ''));
                if (a) {
                    $('#attributeName').val(a.name);
                    form.find('[name=attributeStatus]').prop('checked', false).filter(function () {
                        return this.value === String(a.status);
                    }).prop('checked', true);
                }
                if (action === 'view') {
                    form.find(':input').prop('disabled', true);
                    $('#attributeSubmit').hide();
                }
                $('#attribute-modal').modal('show');
            }).fail(function (x) { alert(x.responseJSON?.message || 'Unable to load attribute'); });
    }

    function deleteAttribute(id) {
        if (!confirm('Are you sure you want to delete this attribute?')) return;
        $.post(endpoint, {
            attributeAction: 'delete', attributeId: id,
            csrf_token: $('#frmAttribute [name=csrf_token]').val()
        }, null, 'json').done(function (r) {
            if (r.status === 'success') {
                location.href=page+'&msg=3'; 
            } else {
                $('#variantError').text(r.message);
            }
        }).fail(function (x) { alert(x.responseJSON?.message || 'Unable to delete attribute'); });
    }
</script>

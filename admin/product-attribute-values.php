<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['login_id'])) { echo 'Login required'; return; }
$_SESSION['attribute_value_csrf'] ??= bin2hex(random_bytes(32));
function attributeValueEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$data = $conn->query('SELECT v.id, v.value, a.name AS attribute_name FROM attribute_values v JOIN attributes a ON a.id=v.attribute_id ORDER BY v.id DESC');
?>
  <!-- DataTables -->
  <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
  <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
  <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Attribute Values</h3></div>
            <div class="card-body">
                <div id="attributeValueMessage" role="alert"></div>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2'], true)): ?>
                    <div class="alert alert-success"><i class="icon fas fa-check-circle"></i><?= ['1'=>'Attribute value created successfully','2'=>'Attribute value updated successfully','3'=>'Attribute value deleted successfully'][$_GET['msg']]?>
                        <button type="button" class="close"Z data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): ?>
                    <div class="alert alert-danger"><i class="icon fas fa-check-circle"></i><?= ['3'=>'Product deleted successfully'][$_GET['msg']] ?>
                      <button type="button" class="close"Z
                              data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                      </button>
                    </div>
                <?php endif; ?>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openAttributeValue('add')">Create Attribute Value</button>
                </div>
                <table id="attributeValueList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Attribute</th>
                            <th>Value</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                            <tr class="text-center">
                                <?php foreach (['id','attribute_name','value'] as $field): ?>
                                    <td><?=attributeValueEscape($row[$field])?></td>
                                <?php endforeach; ?>
                                <td class="text-nowrap">
                                    <?php foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action=>$icon): ?>
                                        <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> attribute-value-action" data-action="<?= $action ?>" data-id="<?= attributeValueEscape($row['id']) ?>" title="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i></button>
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
<div class="modal fade" id="attribute-value-modal" tabindex="-1" aria-labelledby="attribute-value-modal-title">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h4 class="modal-title" id="attribute-value-modal-title"></h4>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div id="attributeValueError" class="text-danger mb-2" role="alert"></div>
            <form id="frmAttributeValue" method="post">
                <input type="hidden" name="csrf_token" value="<?=attributeValueEscape($_SESSION['attribute_value_csrf'])?>">
                <input type="hidden" name="attributeValueId" id="attributeValueId">
                <input type="hidden" name="attributeValueAction" id="attributeValueAction">
                <div class="row">
                    <div class="col-md-6"><div class="form-group">
                        <label for="attributeValueAttributeId">Attribute <span class="text-danger">*</span></label>
                        <select class="form-control" id="attributeValueAttributeId" name="attributeValueAttributeId" required></select>
                        <small id="attributeValueHint" class="text-muted"></small>
                    </div></div>
                    <div class="col-md-6"><div class="form-group">
                        <label for="attributeValueName">Attribute Value <span class="text-danger">*</span></label>
                        <input class="form-control" id="attributeValueName" name="attributeValueName" maxlength="150" required>
                    </div></div>
                </div>
                <button type="submit" id="attributeValueSubmit" class="btn btn-primary">Submit</button>
            </form>
        </div>
    </div></div>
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
    const form = $('#frmAttributeValue');
    const endpoint = 'product-attribute-value-src.php';
    const page = 'admin.php?pg-url=attribute-values';
    let busy = false;
    function errorMessage(xhr) {
        return xhr.responseJSON?.message || 'Unable to complete request';
    }
    function message(text) {
        $('#attributeValueMessage').empty().append($('<div>', {class:'alert alert-danger'}).text(text));
    }
    window.openAttributeValue = function(action, id) {
        if (busy) return;
        busy = true;
        $.getJSON(endpoint, {action, id}).done(function(response) {
            if (response.status !== 'success') { message(response.message); return; }
            form[0].reset();
            validator.resetForm();
            form.find(':input').prop('disabled', false);
            $('#attributeValueError,#attributeValueHint').empty();
            const data = response.data;
            const item = action === 'add' ? {} : data.attributeValue;
            $('#attributeValueId').val(item.id || '');
            $('#attributeValueAction').val(action === 'add' ? 'create' : 'update');
            $('#attribute-value-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View') + ' Attribute Value');
            const select = $('#attributeValueAttributeId').empty().append($('<option>', {value:'', text:'Select Attribute'}));
            data.attributes.forEach(function(attribute) {
                select.append($('<option>', {value:attribute.id, text:attribute.name + (Number(attribute.status) === 1 ? '' : ' (Inactive)')}));
            });
            select.val(item.attribute_id || '');
            $('#attributeValueName').val(item.value || '');
            if (action === 'edit') {
                select.prop('disabled', true);
                $('#attributeValueHint').text('Existing values cannot be moved to another attribute.');
            }
            if (action === 'view') form.find(':input').prop('disabled', true);
            $('#attributeValueSubmit').toggle(action !== 'view');
            $('#attribute-value-modal').modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    };
    $('#attributeValueList').on('click', '.attribute-value-action', function() {
        const action = $(this).attr('data-action');
        const id = $(this).attr('data-id');
        if (action !== 'delete') { openAttributeValue(action, id); return; }
        if (busy || !confirm('Delete this attribute value? Related records may also be affected.')) return;
        busy = true;
        $.post(endpoint, {attributeValueAction:'delete', attributeValueId:id, csrf_token:form.find('[name=csrf_token]').val()}, null, 'json')
            .done(r => { if (r.status === 'success') location.href = page + '&msg=3'; else message(r.message); })
            .fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    });
    const validator = form.validate({
        rules: {
            attributeValueAttributeId: {required:true},
            attributeValueName: {required:true, maxlength:150, normalizer:function(v) { return v.trim(); }}
        },
        messages: {
            attributeValueAttributeId: {required:'Please select an attribute.'},
            attributeValueName: {required:'Please enter an attribute value.', maxlength:'Attribute value must not exceed 150 characters.'}
        },
        errorElement:'span',
        errorClass:'text-danger',
        submitHandler:function(element) {
            if (busy) return false;
            const action = $('#attributeValueAction').val();
            const data = new FormData(element);
            data.set('attributeValueAttributeId', $('#attributeValueAttributeId').val());
            data.set('attributeValueName', $('#attributeValueName').val().trim());
            $('#attributeValueError').empty();
            busy = true;
            $('#attributeValueSubmit').prop('disabled', true).text('Saving...');
            $.ajax({url:endpoint, type:'POST', data, processData:false, contentType:false, dataType:'json'})
                .done(r => { if (r.status === 'success') location.href = page + '&msg=' + (action === 'create' ? 1 : 2); else $('#attributeValueError').text(r.message); })
                .fail(xhr => $('#attributeValueError').text(errorMessage(xhr)))
                .always(() => { busy = false; $('#attributeValueSubmit').prop('disabled', false).text('Submit'); });
            return false;
        }
    });
    $('#attribute-value-modal').on('hide.bs.modal', function(e) { if (busy) e.preventDefault(); });
    
    $('#attributeValueList').DataTable({
        order: [[0, 'desc']],
        responsive: true,
        autoWidth: false,
        columnDefs: [
            {
                targets: 3,
                orderable: false
            }
        ],
        buttons: [
          "copy",
          {
              extend: "csvHtml5",
              text: "CSV",
              filename: "Attribute",
              title: "Attribute"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Attribute",
              title: "Attribute"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Attribute",
              title: "Attribute"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#attributeValueList_wrapper .col-md-6:eq(0)');

})(jQuery);
</script>

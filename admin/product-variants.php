<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['login_id'])) { echo 'Login required'; return; }
$_SESSION['variant_csrf'] ??= bin2hex(random_bytes(32));
function variantEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$data = $conn->query('SELECT v.*,p.name AS product_name FROM product_variants v JOIN product p ON p.id=v.product_id ORDER BY v.id DESC');
?>
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Variants</h3></div>
            <div class="card-body">
                <div id="variantMessage" role="alert"></div>
                <?php if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2','3'], true)): ?>
                    <div class="alert alert-success"><i class="icon fas fa-check-circle"></i><?= ['1'=>'Variant created successfully','2'=>'Variant updated successfully','3'=>'Variant deleted successfully'][$_GET['msg']] ?>
                        <button type="button" class="close"Z data-dismiss="alert" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openVariant('add')">Create Product Variant</button>
                </div>
                <table id="variantList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Combination Key</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr></thead>
                    <tbody>
                    <?php while ($row = $data->fetch_assoc()): ?>
                        <tr class="text-center">
                            <?php foreach (['id','product_name','sku','combination_key','price'] as $field): ?>
                                <td><?= variantEscape($row[$field] ?? '—') ?></td>
                            <?php endforeach; ?>
                            <td>
                                <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>">   <?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?>
                                </span>
                            </td>
                            <td class="text-nowrap">
                                <?php foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action=>$icon): ?>
                                    <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> variant-action" data-action="<?= $action ?>" data-id="<?= variantEscape($row['id']) ?>" title="<?= ucfirst($action) ?>" aria-label="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i></button>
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
<div class="modal fade" id="add-variant-modal">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><h4 class="modal-title" id="variant-modal-title"></h4><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
        <div class="modal-body">
            <div id="variantError" class="text-danger mb-2" role="alert"></div>
            <form id="frmVariant" method="post">
                <input type="hidden" name="csrf_token" value="<?= variantEscape($_SESSION['variant_csrf']) ?>">
                <input type="hidden" name="variantId" id="variantId">
                <input type="hidden" name="variantAction" id="variantAction">
                <div class="row">
                    <div class="col-md-6"><div class="form-group">
                        <label for="variantProductId">Product <span class="text-danger">*</span></label>
                        <select class="form-control" id="variantProductId" name="variantProductId" required></select>
                    </div></div>
                    <?php foreach (['Sku'=>['SKU',100], 'CombinationKey'=>['Combination Key',500], 'Price'=>['Price',13], 'SalePrice'=>['Sale Price',13], 'Stock'=>['Stock',10]] as $field=>[$label,$max]): ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="variant<?= $field ?>">
                                <?= $label ?>
                                <?= !in_array($field, [], true)
                                    ? '<span class="text-danger">*</span>'
                                    : '' ?>
                            </label>
                            <input class="form-control" id="variant<?= $field ?>" name="variant<?= $field ?>" maxlength="<?= $max ?>" <?= $field !== 'SalePrice' ? 'required' : '' ?> <?= $field === 'Stock' ? 'value="0" inputmode="numeric"' : '' ?> <?= in_array($field,['Price','SalePrice'],true) ? 'inputmode="decimal"' : '' ?>>
                        <?php if ($field === 'CombinationKey'): ?><small class="text-muted">Example: 1:1|2:8 (attribute ID:value ID)</small><?php endif; ?>
                        <?php if ($field === 'SalePrice'): ?><small class="text-muted">must not exceed price.</small><?php endif; ?>
                    </div></div>
                    <?php endforeach; ?>
                    <div class="col-md-6"><div class="form-group">
                        <label class="d-block">Status</label>
                        <label class="mr-3"><input type="radio" name="variantStatus" value="1" checked> Active</label>
                        <label><input type="radio" name="variantStatus" value="2"> In-Active</label>
                    </div></div>
                </div>
                <div id="variantAudit" class="text-muted mb-3"></div>
                <button type="submit" id="variantSubmit" class="btn btn-primary">Submit</button>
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
    const form = $('#frmVariant');
    const endpoint = 'product-variant-src.php';
    const page = 'admin.php?pg-url=variants';
    let busy = false;
    
    const fields = {
        Sku:'sku',
        CombinationKey:'combination_key',
        Price:'price',
        SalePrice:'sale_price',
        Stock:'stock'
    };

    function errorMessage(xhr) { 
        return xhr.responseJSON?.message || 'Unable to complete request'; 
    }

    function message(text) { 
        $('#variantMessage').empty().append($('<div>',{class:'alert alert-danger'}).text(text)); 
    }

    window.openVariant = function (action,id) {
        
        if (busy) return;
        busy = true;

        $.getJSON(endpoint,{action,id}).done(function (response) {
            if (response.status !== 'success') { 
                message(response.message); 
                return; 
            }

            form[0].reset();
            validator.resetForm();
            form.find(':input').prop('disabled',false);
            
            $('#variantError,#variantAudit').empty();
            
            const data = response.data;
            const v = data.variant || {};
            
            $('#variantId').val(v.id || '');
            $('#variantAction').val(action === 'add' ? 'create' : 'update');
            $('#variant-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View')+' Product Variant'+(v.sku ? ' - '+v.sku : ''));
            
            const select = $('#variantProductId').empty().append($('<option>',{value:'',text:'Select Product'}));
            
            data.products.forEach(p => select.append($('<option>',{value:String(p.id),text:p.name+(Number(p.status)===1?'':' (In-Active)')})));
            
            select.val(String(v.product_id ?? ''));
            
            Object.entries(fields).forEach(([key,col]) => $('#variant'+key).val(v[col] ?? (key==='Stock'?'0':'')));
            
            form.find('[name=variantStatus]').filter(function () { return this.value === String(v.status ?? 1); }).prop('checked',true);
            
            if (action !== 'add') $('#variantAudit').text('Created: '+(v.created_at||'—')+' | Updated: '+(v.updated_at||'—'));
            
            if (action === 'view') form.find(':input').prop('disabled',true);
            
            $('#variantSubmit').toggle(action !== 'view');
            $('#add-variant-modal').modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy=false);
    };

    $('#variantList').on('click','.variant-action',function () {
        const action = $(this).attr('data-action'), id = $(this).attr('data-id');
        if (action !== 'delete') { openVariant(action,id); return; }
        if (busy || !confirm('Are you sure you want to delete this variant?')) return;
        busy = true;
        $.post(endpoint,{variantAction:'delete',variantId:id,csrf_token:form.find('[name=csrf_token]').val()},null,'json').done(r => {
            if (r.status === 'success') location.href=page+'&msg=3'; else message(r.message);
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy=false);
    });

    $.validator.addMethod('variantMoney',function (v,e) {
        return this.optional(e) || /^[0-9]{1,10}(?:\.[0-9]{1,2})?$/.test(v); 
    },'Enter a valid price with up to 2 decimal places');
    
    $.validator.addMethod('variantSaleLimit',function (v,e) { 
        return this.optional(e) || Number(v)<=Number($('#variantPrice').val()); 
    },'Sale price must not exceed price');
    
    $.validator.addMethod('variantCombination',function (v,e) {
        if (this.optional(e)) return true;
        if (!/^[1-9][0-9]*:[1-9][0-9]*(?:\|[1-9][0-9]*:[1-9][0-9]*)*$/.test(v)) return false;
        const ids = v.split('|').map(pair => pair.split(':')[0]);
        return new Set(ids).size === ids.length;
    },'Use unique attribute:value pairs, e.g. 1:1|2:8');

    const validator = form.validate({
        rules: {
            variantProductId: {
                required:true
            },
            variantSku: {
                required:true,
                maxlength:100
            },
            variantCombinationKey: {
                required:true,
                maxlength:500,
                variantCombination:true
            },
            variantPrice: {
                required:true,
                variantMoney:true
            },
            variantSalePrice: {
                required:true,
                variantMoney:true,
                variantSaleLimit:true
            },
            variantStock: {
                required:true,
                digits:true,
                min:0,
                max:4294967295
            },
            variantStatus: {
                required:true
            }
        },
        messages: {
            variantProductId: {
                required: "Please select a product."
            },
            variantSku: {
                required: "Please enter the SKU.",
                maxlength: "SKU cannot exceed 100 characters."
            },
            variantCombinationKey: {
                required: "Please enter the combination.",
                maxlength: "Combination cannot exceed 500 characters.",
                variantCombination: "Please enter a valid variant combination."
            },
            variantPrice: {
                required: "Please enter the price.",
                variantMoney: "Please enter a valid price with up to 2 decimal places."
            },
            variantSalePrice: {
                required: "Please enter the sale price.",
                variantMoney: "Please enter a valid sale price with up to 2 decimal places.",
                variantSaleLimit: "Sale price cannot exceed the regular price."
            },
            variantStock: {
                required: "Please enter the stock quantity.",
                digits: "Stock must contain only whole numbers.",
                min: "Stock cannot be negative.",
                max: "Stock cannot exceed 4294967295."
            },
            variantStatus: {
                required: "Please select the status."
            }
        },
        errorElement: 'div', 
        errorClass:'text-danger',
        errorPlacement:function (error,element) { 
            if(element.is(':radio')) error.appendTo(element.closest('.form-group')); 
            else error.insertAfter(element); 
        },
        submitHandler:function (element) {
            if (busy) return false;
            const action = $('#variantAction').val();
            $('#variantError').empty();
            busy = true;
            $('#variantSubmit').prop('disabled',true).text('Saving...');
            $.ajax({
                url:endpoint,
                type:'POST',
                data:$(element).serialize(),
                dataType:'json'
            }).done(r => {
                if (r.status === 'success') {
                    location.href=page+'&msg='+(action==='create'?1:2); 
                } else {
                    $('#variantError').text(r.message);
                }
            }).fail(xhr => $('#variantError').text(errorMessage(xhr))).always(() => {
                busy=false; $('#variantSubmit').prop('disabled',false).text('Submit');
            });
            return false;
        }
    });

    $('#add-variant-modal').on('hide.bs.modal',function (e) { if(busy) e.preventDefault(); });
    
    $('#variantList').DataTable({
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
              filename: "Variant",
              title: "Variant"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Variant",
              title: "Variant"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Variant",
              title: "Variant"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#variantList_wrapper .col-md-6:eq(0)');

    })(jQuery);
</script>

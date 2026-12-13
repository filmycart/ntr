<?php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['login_id'])) {
        echo 'Login required';
        return;
    }

    $_SESSION['coupon_csrf'] ??= bin2hex(random_bytes(32));
    
    function couponEscape($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    
    $data = $conn->query('SELECT * FROM coupons ORDER BY id DESC');
?>
<!-- DataTables -->
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Coupons</h3>
            </div>
            <div class="card-body">
                <div id="couponMessage" role="alert">
                </div>
                <?php 
                    if (isset($_GET['msg']) && in_array($_GET['msg'], ['1','2'], true)): 
                ?>
                        <div class="alert alert-success"><i class="icon fas fa-check-circle"></i><?= ['1'=>'Coupon created successfully','2'=>'Coupon updated successfully','3'=>'Coupon deleted successfully'][$_GET['msg']] ?>
                            <button type="button" class="close"Z data-dismiss="alert" aria-label="Close">
                              <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                <?php 
                    endif;
                ?>
                <?php 
                    if (isset($_GET['msg']) && in_array($_GET['msg'], ['3'], true)): 
                ?>
                        <div class="alert alert-danger"><i class="icon fas fa-check-circle"></i><?= ['3'=>'Coupon deleted successfully'][$_GET['msg']] ?>
                            <button type="button" class="close"Z data-dismiss="alert" aria-label="Close">
                              <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                <?php 
                    endif;
                ?>
                <div class="text-right mb-3">
                    <button class="btn btn-info btn-sm" id="createCoupon">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <table id="couponList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Code</th>
                            <th>Type</th>
                            <th>Discount</th>
                            <th>Min Order</th>
                            <th>Start</th>
                            <th>Expiry</th>
                            <th>Usage</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                            <tr class="text-center">
                                <?php foreach (['id','code','discount_type','discount_value','min_order','starts_on','expires_on'] as $field): ?>
                                    <td><?= couponEscape($row[$field]) ?></td>
                                <?php endforeach; ?>
                                <td><?= couponEscape($row['usage_count'].' / '.($row['usage_limit'] ?? 'Unlimited')) ?></td>
                                <td><span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>"><?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?></span></td>
                                <td class="text-nowrap">
                                    <?php 
                                        foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action=>$icon): 
                                    ?>
                                        <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> coupon-action" data-action="<?= $action ?>" data-id="<?= couponEscape($row['id']) ?>" title="<?= ucfirst($action) ?>">
                                        <i class="fas fa-<?= $icon ?>"></i></button>
                                    <?php 
                                        endforeach; 
                                    ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<div class="modal fade" id="add-coupon-modal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="couponTitle">
            </h4>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div id="couponError" class="text-danger" role="alert">
            </div>
            <form id="frmCoupon" method="post">
                <input type="hidden" name="csrf_token" value="<?= couponEscape($_SESSION['coupon_csrf']) ?>">
                <input type="hidden" name="couponId" id="couponId">
                <input type="hidden" name="couponAction" id="couponAction">
                <div class="row">
                    <?php
                        $fields = [
                            'Code'        => ['Coupon Code', 'text', 50],
                            'Value'       => ['Discount Value', 'text', 13],
                            'MinOrder'    => ['Minimum Order (₹)', 'number', 13],
                            'MaxDiscount' => ['Maximum Discount (₹)', 'text', 13],
                            'Start'       => ['Start Date', 'date', 10],
                            'End'         => ['Expiry Date', 'date', 10],
                            'Limit'       => ['Usage Limit', 'text', 10]
                        ];

                        $mandatoryFields = [
                            'Code',
                            'Value',
                            'MinOrder',
                            'Start',
                            'End'
                        ];

                        foreach ($fields as $field => [$label, $type, $max]):
                    ?>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="coupon<?=$field?>">
                                    <?=$label?>
                                    <?=in_array($field, $mandatoryFields, true)
                                        ? '<span class="text-danger">*</span>'
                                        : '' ?>
                                </label>
                                <input type="<?=$type?>"
                                   class="form-control"
                                   name="coupon<?=$field?>"
                                   id="coupon<?=$field?>"
                                   placeholder="Enter <?=strtolower($label)?>"
                                   <?=$field === 'MinOrder' 
                                       ? 'min="1" max="9999999999.99" step="1"' 
                                       : ''?>>
                            </div>
                        </div>
                    <?php
                        endforeach;
                    ?>                    
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="couponType">Discount Type</label>
                            <select class="form-control" id="couponType" name="couponType">
                                <option value="percentage">Percentage (%)</option>
                                <option value="fixed">Fixed (₹)</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Status</label>
                            <select class="form-control" id="couponStatus" name="couponStatus">
                                <option value="1">Active</option>
                                <option value="2" selected>In-Active</option>
                            </select>
                        </div>
                    </div>
                </div>
                <small class="text-muted">Blank usage limit means unlimited. Maximum discount is optional for percentage coupons.</small>
                <div class="form-group">
                    <label for="couponDescription">Description</label>
                    <textarea class="form-control" id="couponDescription" name="couponDescription" maxlength="500" rows="5">
                </textarea>
            </div>
            <div id="couponAudit" class="text-muted mb-3">
            </div>
            <button type="submit" id="couponSubmit" class="btn btn-primary">Submit</button>
        </form>
    </div>
</div>
</div>
</div>
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js">
</script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js">
</script>
<!-- jquery-validation -->
<script src="plugins/jquery-validation/jquery.validate.min.js">
</script>
<script src="plugins/jquery-validation/additional-methods.min.js">
</script>
<!-- DataTables  & Plugins -->
<script src="plugins/datatables/jquery.dataTables.min.js">
</script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js">
</script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js">
</script>
<script src="plugins/datatables-responsive/js/responsive.bootstrap4.min.js">
</script>
<script src="plugins/datatables-buttons/js/dataTables.buttons.min.js">
</script>
<script src="plugins/datatables-buttons/js/buttons.bootstrap4.min.js">
</script>
<script src="plugins/jszip/jszip.min.js">
</script>
<script src="plugins/pdfmake/pdfmake.min.js">
</script>
<script src="plugins/pdfmake/vfs_fonts.js">
</script>
<script src="plugins/datatables-buttons/js/buttons.html5.min.js">
</script>
<script src="plugins/datatables-buttons/js/buttons.print.min.js">
</script>
<script src="plugins/datatables-buttons/js/buttons.colVis.min.js">
</script>
<script>
(function ($) {
    'use strict';
    const form = $('#frmCoupon'), modal = $('#add-coupon-modal');
    let busy = false;
    const fields = {
        Code:'code',
        Description:'description',
        Type:'discount_type',
        Value:'discount_value',
        MinOrder:'min_order',
        MaxDiscount:'max_discount',
        Start:'starts_on',
        End:'expires_on',
        Limit:'usage_limit',
        Status:'status'
    };
    function error(xhr) { return xhr.responseJSON?.message || 'Unable to complete request'; }
    function message(text) { $('#couponMessage').empty().append($('<div>',{class:'alert alert-danger'}).text(text)); }
    function openCoupon(action,id) {
        if (busy) return;
        busy = true;
        $.getJSON('coupon-src.php',{action,id}).done(r=>{
            if(r.status !== 'success') { message(r.message); return; }
            form[0].reset(); validator.resetForm(); form.find(':input').prop('disabled',false);
            $('#couponError,#couponAudit').empty();
            const p = action === 'add' ? {discount_type:'percentage',min_order:'0',status:2} : r.data;
            Object.entries(fields).forEach(([key,col])=>$('#coupon'+key).val(p[col] ?? ''));
            $('#couponId').val(p.id || ''); $('#couponAction').val(action==='add'?'create':'update');
            $('#couponTitle').text((action==='add'?'Create':action==='edit'?'Edit':'View')+' Coupon');
            if(action!=='add') $('#couponAudit').text('Used: '+p.usage_count+' | Created: '+p.created_at+' | By: '+p.created_by+' | Updated: '+(p.updated_at||'—')+' | By: '+(p.updated_by||'—'));
            if(action==='view') form.find(':input').prop('disabled',true);
            $('#couponSubmit').toggle(action!=='view');
            modal.modal('show');
        }).fail(xhr=>message(error(xhr))).always(()=>busy=false);
    }
    $('#createCoupon').on('click',()=>openCoupon('add'));
    $('#couponList').on('click','.coupon-action',function(){
        const action=$(this).attr('data-action'), id=$(this).attr('data-id');
        if(action!=='delete') { openCoupon(action,id); return; }
        if(busy || !confirm('Delete this coupon?')) return;
        busy=true;
        $.post('coupon-src.php',{couponAction:'delete',couponId:id,csrf_token:form.find('[name=csrf_token]').val()},null,'json').done(r=>{
            if(r.status==='success') location.href='admin.php?pg-url=coupons&msg=3'; else message(r.message);
        }).fail(xhr=>message(error(xhr))).always(()=>busy=false);
    });
    $('#couponCode').on('input',function(){this.value=this.value.toUpperCase();});
    $('#couponType').on('change',function(){if(this.value==='fixed') $('#couponMaxDiscount').val('');});
    $.validator.addMethod('couponCodeFormat',v=>/^[A-Z0-9][A-Z0-9_-]{2,49}$/.test(v),'Use 3–50 letters, numbers, underscores or hyphens');
    $.validator.addMethod('couponMoney',function(v,e){return this.optional(e)||/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/.test(v);},'Enter a valid amount with up to two decimal places');
    $.validator.addMethod('couponValueLimit',v=>Number(v)>0&&($('#couponType').val()!=='percentage'||Number(v)<=100),'Enter a positive discount; percentage cannot exceed 100');
    $.validator.addMethod('couponCap',function(v,e){return this.optional(e)||($('#couponType').val()==='percentage'&&Number(v)>0);},'Enter a positive cap for percentage coupons only');
    $.validator.addMethod('couponDateOrder',v=>v >= $('#couponStart').val(),'Expiry must be on or after start date');
    const validator=form.validate({
        rules: {
            couponCode: {
                required: true,
                couponCodeFormat: true
            },
            couponType: {
                required: true
            },
            couponValue: {
                required: true,
                couponMoney: true,
                couponValueLimit: true
            },
            couponMinOrder: {
                required: true,
                number: true,
                min: 1,
                couponMoney: true
            },
            couponMaxDiscount: {
                couponMoney: true,
                couponCap: true
            },
            couponStart: {
                required: true,
                dateISO: true
            },
            couponEnd: {
                required: true,
                dateISO: true,
                couponDateOrder: true
            },
            couponLimit: {
                digits: true,
                min: 1,
                max: 4294967295
            },
            couponStatus: {
                required: true
            },
            couponDescription: {
                maxlength: 500
            }
        },
        messages: {
            couponCode: {
                required: "Please enter the code.",
                couponCodeFormat: "Please enter a valid code."
            },
            couponType: {
                required: "Please select the type."
            },
            couponValue: {
                required: "Please enter the value.",
                couponMoney: "Please enter a valid value.",
                couponValueLimit: "Please enter a valid discount value for the selected type."
            },
            couponMinOrder: {
                required: "Please enter the minimum order amount.",
                number: "Please enter a valid number.",
                min: "Minimum order amount must be greater than zero.",
                couponMoney: "Please enter a valid amount with up to two decimal places."
            },
            couponMaxDiscount: {
                couponMoney: "Please enter a valid maximum discount amount.",
                couponCap: "Please enter a valid maximum discount limit for the selected type."
            },
            couponStart: {
                required: "Please select the start date.",
                dateISO: "Please enter a valid start date in YYYY-MM-DD format."
            },
            couponEnd: {
                required: "Please select the end date.",
                dateISO: "Please enter a valid end date in YYYY-MM-DD format.",
                couponDateOrder: "End date must be on or after the start date."
            },
            couponLimit: {
                digits: "Usage limit must contain only digits.",
                min: "Usage limit must be at least 1.",
                max: "Usage limit cannot exceed 4294967295."
            },
            couponStatus: {
                required: "Please select the status."
            },
            couponDescription: {
                maxlength: "Description cannot exceed 500 characters."
            }
        },
        errorElement: 'span',
        errorClass: 'error invalid-feedback',
        errorPlacement: function(error, element) {
            element.closest('.form-group').append(error);
        },

        highlight: function(element) {
            $(element).addClass('is-invalid');
        },

        unhighlight: function(element) {
            $(element).removeClass('is-invalid');
        },
        submitHandler:function(element){
            if(busy) return false;
            busy=true; $('#couponError').empty(); $('#couponSubmit').prop('disabled',true).text('Saving...');
            const action=$('#couponAction').val();
            $.ajax({url:'coupon-src.php',type:'POST',data:new FormData(element),processData:false,contentType:false,dataType:'json'}).done(r=>{
                if(r.status==='success') location.href='admin.php?pg-url=coupons&msg='+(action==='create'?1:2); else $('#couponError').text(r.message);
            }).fail(xhr=>$('#couponError').text(error(xhr))).always(()=>{busy=false;$('#couponSubmit').prop('disabled',false).text('Submit');});
            return false;
        }
    });

    modal.on('hide.bs.modal',function(e){if(busy)e.preventDefault();});

    $('#couponList').DataTable({
        order: [[0, 'desc']],
        responsive: true,
        autoWidth: false,
        columnDefs: [
            {
                targets: 9,
                orderable: false
            }
        ],
        buttons: [
          "copy",
          {
              extend: "csvHtml5",
              text: "CSV",
              filename: "Coupon",
              title: "Coupon"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Coupon",
              title: "Coupon"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Coupon",
              title: "Coupon"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#couponList_wrapper .col-md-6:eq(0)');

    /*jQuery(document).ready(function () {
      jQuery('.nav-sidebar').on('click', '.nav-item > a[href="#"]', function (e) {
        e.preventDefault();
        const parent = $(this).parent('.nav-item');
        const submenu = parent.children('.nav-treeview');
        parent.toggleClass('menu-open');
        submenu.stop(true, true).slideToggle(300);
      });
    })(jQuery);*/  

})(jQuery);
</script>

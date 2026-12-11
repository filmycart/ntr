<?php
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['login_id'])) { 
        echo 'Login required'; 
        return; 
    }

    $_SESSION['payment_csrf'] ??= bin2hex(random_bytes(32));
    
    function paymentEscape($value) { 
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); 
    }

    $data = $conn->query('SELECT * FROM payment_methods WHERE deleted_at IS NULL ORDER BY sort_order,id DESC');

    $fields = [
        'Name'     => ['name', 'text'],
        'Code'     => ['code', 'text'],
        'Provider' => ['provider', 'text'],
        'Mode'     => ['mode', 'text'],
        'Min'      => ['min_amount', 'number'],
        'Max'      => ['max_amount', 'number'],
        'Sort'     => ['sort_order', 'number'],
        'Desc'     => ['description', 'text'],
        'Status'   => ['status', 'number']
    ];

    $mandatoryFields = [
        'Name',
        'Code',
        'Provider',
        'Mode',
        'Min',
        'Status'
    ];

    $options = [
        'Provider'=>
            [
                'razorpay'=>'Razorpay',
                'stripe'=>'Stripe',
                'paypal'=>'PayPal',
                'cod'=>'Cash on Delivery',
                'bank_transfer'=>'Bank Transfer'
            ],
        'Mode'=>[
            'test'=>'Test',
            'live'=>'Live'
        ],
        'Status'=>
            [
                '2'=>'In-Active','1'=>'Active'
            ]
    ];
?>
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Payment Methods</h3>
            </div>
            <div class="card-body">
                <?php if (is_string($msg) && isset($messages[$msg])): ?>
                    <div class="alert alert-success alert-dismissible" role="alert">
                        <i class="icon fas fa-check-circle"></i><?=paymentEscape($messages[$msg]) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    </div>
                <?php endif; ?>
                <div id="paymentMessage" role="alert" class="text-danger"></div>
                <div class="text-right mb-3">
                    <button class="btn btn-info btn-sm" id="createPayment"><i class="fas fa-plus"></i> Create</button>
                </div>
                <table id="paymentList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>Code</th>
                            <th>Provider</th>
                            <th>Mode</th>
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
                                    foreach (['id','name','code','provider','mode'] as $field): 
                                ?>
                                        <td>
                                            <?=paymentEscape($row[$field] ?? 'Unlimited')?>
                                        </td>
                                <?php 
                                    endforeach;
                                ?>
                                <td>
                                    <span class="badge badge-<?= (int)$row['status'] === 1 ? 'success' : 'secondary' ?>">
                                        <?=(int)$row['status'] === 1 ? 'Active' : 'In-Active'?>
                                    </span>
                                </td>
                                <td class="text-nowrap">
                                    <?php
                                        foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action=>$icon): ?>
                                            <button class="btn btn-sm <?=$action==='delete'?'btn-danger':'btn-info'?> payment-action" data-action="<?=$action?>" data-id="<?=paymentEscape($row['id']) ?>" title="<?= ucfirst($action) ?>">
                                                <i class="fas fa-<?= $icon ?>"></i>
                                            </button>
                                    <?php 
                                        endforeach; 
                                    ?>
                                </td>
                            </tr>
                        <?php 
                            endwhile;
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<div class="modal fade" id="paymentModal"><div class="modal-dialog modal-lg"><div class="modal-content">
<div class="modal-header"><h4 class="modal-title" id="paymentTitle"></h4><button class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body"><div id="paymentError" class="text-danger" role="alert"></div>
<form id="frmPayment" method="post">
<input type="hidden" name="csrf_token" value="<?= paymentEscape($_SESSION['payment_csrf']) ?>">
<input type="hidden" name="paymentId" id="paymentId"><input type="hidden" name="paymentAction" id="paymentAction">
<div class="row">
    <?php 
        foreach ($fields as $field => [$label, $type, $max]): 
    ?>
            <div class="<?=$field==='Desc'?'col-12':'col-md-4' ?>">
                <div class="form-group">
                    <label for="payment<?=$field?>">
                        <?=paymentEscape(['Min'=>'Minimum Amount (INR)','Max'=>'Maximum Amount (INR, optional)','Sort'=>'Display Order','Desc'=>'Description'][$field] ?? $field)?>
                        <?=in_array($field, $mandatoryFields, true)
                        ? '<span class="text-danger">*</span>'
                        : '' ?>
                    </label>
            <?php 
                if (isset($options[$field])): 
            ?>
                    <select class="form-control" name="payment<?= $field ?>" id="payment<?= $field ?>"><?php foreach ($options[$field] as $value=>$label): ?><option value="<?= paymentEscape($value) ?>"><?= paymentEscape($label) ?></option><?php endforeach; ?>
                    </select>
            <?php elseif ($field==='Desc'): ?>
                <textarea class="form-control" name="paymentDesc" id="paymentDesc" rows="5" maxlength="500"></textarea>
            <?php else: ?>
                <input type="<?=$type?>"
                   class="form-control"
                   name="payment<?=$field?>"
                   id="payment<?=$field?>"
                   placeholder="Enter <?=$field?>" 
                   <?=$field === 'Min'
                    ? 'min="1" max="9999999999.99" step="1"'
                    : ''?>
                   >
            <?php endif; ?>
            </div>
        </div>
    <?php 
        endforeach; 
    ?>
</div><button type="submit" class="btn btn-primary" id="paymentSubmit">Submit</button></form></div></div></div></div>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/jquery-validation/jquery.validate.min.js"></script>
<?php foreach (['datatables/jquery.dataTables.min.js','datatables-bs4/js/dataTables.bootstrap4.min.js','datatables-responsive/js/dataTables.responsive.min.js','datatables-responsive/js/responsive.bootstrap4.min.js','datatables-buttons/js/dataTables.buttons.min.js','datatables-buttons/js/buttons.bootstrap4.min.js','jszip/jszip.min.js','pdfmake/pdfmake.min.js','pdfmake/vfs_fonts.js','datatables-buttons/js/buttons.html5.min.js','datatables-buttons/js/buttons.print.min.js','datatables-buttons/js/buttons.colVis.min.js'] as $script): ?>
<script src="plugins/<?= $script ?>"></script><?php endforeach; ?>
<script>
(function($){
    const form = $('#frmPayment'), modal = $('#paymentModal'), endpoint = 'payment-method-src.php';
    const fields = <?=json_encode($fields)?>;
    let busy = false;
    function error(xhr) { return xhr.responseJSON?.message || 'Request failed'; }
    function reset(action) {
        form[0].reset(); validator.resetForm();
        form.find(':input').prop('disabled',false);
        $('#paymentError').empty(); $('#paymentId').val('');
        $('#paymentAction').val(action); $('#paymentSubmit').toggle(action !== 'view');
    }
    
    $('#createPayment').on('click',function(){ 
        if(busy)return; 
        reset('create'); 
        $('#paymentTitle').text('Create Payment Method'); 
        modal.modal('show'); 
    });

    $(document).on('click','.payment-action',function(){
        if(busy)return;
        const action=$(this).data('action'), id=$(this).data('id');
        if(action==='delete' && !confirm('Delete this payment method?'))return;
        busy=true;
        if(action==='delete') {
            $.post(endpoint,{paymentAction:'delete',paymentId:id,csrf_token:form.find('[name=csrf_token]').val()},null,'json').done(()=>location.reload()).fail(x=>$('#paymentMessage').text(error(x))).always(()=>busy=false);
            return;
        }

        $.getJSON(
            endpoint,{
                action:action,
                id:id
            }).done(r=>{

                reset(action==='edit'?'update':'view'); 
                $('#paymentId').val(id);
                Object.keys(fields).forEach(k => {
                    console.log("fields",r.data);
                    console.log("Value:", r.data[fields[k]]);
                    $('#payment' + k).val(r.data[fields[k]] ?? '');
                });
                $('#paymentTitle').text(action==='edit'?'Edit Payment Method':'View Payment Method');
            
            if(action==='view')form.find('input:not([type=hidden]),select,textarea').prop('disabled',true);
            modal.modal('show');
        }).fail(x=>$('#paymentMessage').text(error(x))).always(()=>busy=false);
    });
    
    $.validator.addMethod('paymentCodeFormat',v=>/^[a-z0-9_]{3,50}$/.test(v),'Use lowercase letters, numbers and underscores');
    
    $.validator.addMethod('paymentMoney',function(v,e){return this.optional(e)||/^[0-9]{1,10}(\.[0-9]{1,2})?$/.test(v);},'Enter a valid amount with up to two decimals');
    
    $.validator.addMethod('paymentRange',function(v,e){return this.optional(e)||Number(v)>=Number($('#paymentMin').val());},'Maximum must be at least the minimum');
    
    const validator=form.validate({
        rules:{
            paymentName:{
                required:true,
                minlength:3,
                maxlength:100
            },
            paymentCode:{
                required:true,
                paymentCodeFormat:true
            },
            paymentProvider:{
                required:true
            },
            paymentMode:{
                required:true
            },
            paymentMin:{
                required:true,
                number: true,
                min: 1,
                paymentMoney:true                
            },
            paymentMax:{
                paymentMoney:true,
                paymentRange:true
            },
            paymentSort:{
                required:true,
                digits:true,
                max:2147483647
            },
            paymentDesc:{
                maxlength:500
            },
            paymentStatus:{
                required:true
            }
        },
        messages: {
            paymentName: {
                required: "Please enter the method name.",
                minlength: "Method name must be at least 3 characters.",
                maxlength: "Method name cannot exceed 100 characters."
            },
            paymentCode: {
                required: "Please enter the code.",
                paymentCodeFormat: "Please enter a valid code."
            },
            paymentProvider: {
                required: "Please select the provider."
            },
            paymentMode: {
                required: "Please select the mode."
            },
            paymentMin: {
                required: "Please enter the minimum amount.",
                number: "Please enter a valid number.",
                min: "Minimum amount must be at least ₹1.",
                paymentMoney: "Please enter a valid amount with up to two decimal places."
            },
            paymentMax: {
                paymentMoney: "Please enter a valid maximum amount.",
                paymentRange: "Maximum amount must be greater than or equal to the minimum amount."
            },
            paymentSort: {
                required: "Please enter the sort order.",
                digits: "Sort order must contain only digits.",
                max: "Sort order cannot exceed 2147483647."
            },
            paymentDesc: {
                maxlength: "Description cannot exceed 500 characters."
            },
            paymentStatus: {
                required: "Please select the status."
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
            if(busy||$('#paymentAction').val()==='view')return false;
            busy=true; $('#paymentSubmit').prop('disabled',true).text('Saving...'); $('#paymentError').empty();
            $.ajax({url:endpoint,type:'POST',data:new FormData(element),processData:false,contentType:false,dataType:'json'}).done(()=>location.reload()).fail(x=>$('#paymentError').text(error(x))).always(()=>{busy=false;$('#paymentSubmit').prop('disabled',false).text('Submit');});
            return false;
        }
    });

    modal.on('hide.bs.modal',function(e){if(busy)e.preventDefault();});
    
    $('#paymentList').DataTable({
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
              filename: "Payment",
              title: "Payment"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Payment",
              title: "Payment"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Payment",
              title: "Payment"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#paymentList_wrapper .col-md-6:eq(0)');

})(jQuery);
</script>

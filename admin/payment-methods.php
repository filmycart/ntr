<?php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['login_id'])) {
        echo 'Login required';
        return;
    }

    // Enforce the application's payment-management permission here if roles are used.
    $_SESSION['payment_csrf'] ??= bin2hex(random_bytes(32));
    function paymentEscape($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    $fields = [
        'Name'     => ['Payment Method Name', 'text', 100],
        'Code'     => ['Payment Code', 'text', 50],
        'Provider' => ['Payment Provider', 'select', 50],
        'Mode'     => ['Payment Mode', 'select', 10],
        'Min'      => ['Minimum Amount (₹)', 'number', 13],
        'Max'      => ['Maximum Amount (₹, optional)', 'number', 13],
        'Sort'     => ['Display Order', 'number', 10],
        'Status'   => ['Status', 'select', 1],
        'Desc'     => ['Description', 'textarea', 500]
    ];

    $mandatoryFields = ['Name','Code','Provider','Mode','Min','Sort','Status'];
    
    $options = [
        'Provider' => [
            'cod'=>'Cash on delivery', 'manual'=>'Manual', 'razorpay'=>'Razorpay', 'cashfree'=>'Cashfree',
            'payu'=>'PayU', 'phonepe'=>'PhonePe', 'stripe'=>'Stripe',
            'paypal'=>'PayPal', 'other'=>'Other'
        ],
        'Mode' => ['online'=>'Online','offline'=>'Offline'],
        'Status' => ['1'=>'Active','2'=>'In-Active']
    ];
    try {
        $data = $conn->query('SELECT * FROM payment_methods ORDER BY sort_order ASC, id DESC');
        if (!$data) {
            throw new RuntimeException('Unable to load payment methods');
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
        echo '<div class="alert alert-danger">Unable to load payment methods. Check the database setup.</div>';
        return;
    }
?>
<!-- DataTables -->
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
                <?php
                $messages = ['1'=>'Payment method created successfully', '2'=>'Payment method updated successfully', '3'=>'Payment method deleted successfully'];
                $msg = $_GET['msg'] ?? '';
                if (is_string($msg) && isset($messages[$msg])):
                ?>
                    <div class="alert alert-<?= $msg === '3' ? 'danger' : 'success' ?> alert-dismissible">
                        <i class="icon fas fa-check-circle"></i><?= paymentEscape($messages[$msg]) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    </div>
                <?php endif; ?>
                <div id="paymentMessage" role="alert" aria-live="polite"></div>
                <div class="text-right mb-3">
                    <button type="button" class="btn btn-info btn-sm" onclick="openPayment('add')">
                        <i class="fas fa-plus"></i> Create
                    </button>
                </div>
                <table id="paymentList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th><th>Name</th><th>Code</th><th>Provider</th><th>Mode</th>
                            <th>Minimum (₹)</th><th>Maximum (₹)</th><th>Display Order</th><th>Status</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $data->fetch_assoc()): ?>
                        <tr class="text-center">
                            <?php foreach (['id','name','code'] as $column): ?>
                                <td><?= paymentEscape($row[$column]) ?></td>
                            <?php endforeach; ?>
                            <td><?= paymentEscape($options['Provider'][$row['provider']] ?? $row['provider']) ?></td>
                            <td><?= paymentEscape($options['Mode'][$row['mode']] ?? $row['mode']) ?></td>
                            <td data-order="<?= paymentEscape($row['min_amount']) ?>"><?= paymentEscape($row['min_amount']) ?></td>
                            <td data-order="<?= paymentEscape($row['max_amount'] ?? '10000000000') ?>"><?= $row['max_amount'] === null ? 'No limit' : paymentEscape($row['max_amount']) ?></td>
                            <td><?= paymentEscape($row['sort_order']) ?></td>
                            <td><span class="badge badge-<?= (int) $row['status'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $row['status'] === 1 ? 'Active' : 'In-Active' ?></span></td>
                            <td class="text-nowrap">
                                <?php foreach (['view'=>'eye','edit'=>'edit','delete'=>'trash-alt'] as $action=>$icon): ?>
                                    <button type="button" class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> payment-action" data-action="<?= $action ?>" data-id="<?= paymentEscape($row['id']) ?>" title="<?= ucfirst($action) ?>" aria-label="<?= ucfirst($action) ?> payment method">
                                        <i class="fas fa-<?= $icon ?>"></i>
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
<div class="modal fade" id="add-payment-modal" tabindex="-1" aria-labelledby="payment-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="payment-modal-title"></h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="paymentError" class="text-danger mb-2" role="alert"></div>
                <form id="frmPayment" method="post">
                    <input type="hidden" name="csrf_token" value="<?= paymentEscape($_SESSION['payment_csrf']) ?>">
                    <input type="hidden" name="paymentId" id="paymentId">
                    <input type="hidden" name="paymentAction" id="paymentAction">
                    <div class="row">
                        <?php foreach ($fields as $field=>[$label,$type,$max]):
                            $required = in_array($field, $mandatoryFields, true);
                        ?>
                            <div class="<?= $field === 'Desc' ? 'col-12' : 'col-md-4 col-12' ?>">
                                <div class="form-group">
                                    <label for="payment<?= $field ?>">
                                        <?= paymentEscape($label) ?><?= $required ? '<span class="text-danger"> *</span>' : '' ?>
                                    </label>
                                    <?php if ($type === 'select'): ?>
                                        <select class="form-control" name="payment<?= $field ?>" id="payment<?= $field ?>" <?= $required ? 'required' : '' ?>>
                                            <?php if ($field !== 'Status'): ?><option value="">Select <?= paymentEscape($label) ?></option><?php endif; ?>
                                            <?php foreach ($options[$field] as $value=>$option): ?>
                                                <option value="<?= paymentEscape($value) ?>" <?= $field === 'Status' && (string) $value === '2' ? 'selected' : '' ?>><?= paymentEscape($option) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($type === 'textarea'): ?>
                                        <textarea class="form-control" name="payment<?= $field ?>" id="payment<?= $field ?>" rows="4" maxlength="<?= $max ?>" placeholder="Enter <?= paymentEscape($label) ?>"></textarea>
                                    <?php else: ?>
                                        <input type="<?= $type ?>" class="form-control" name="payment<?= $field ?>" id="payment<?= $field ?>"
                                               <?= $type === 'text' ? 'maxlength="' . $max . '"' : '' ?>
                                               <?= $required ? 'required' : '' ?>
                                               <?= in_array($field, ['Min','Max'], true) ? 'min="1" max="9999999999.99" step="0.01"' : ($field === 'Sort' ? 'min="0" max="2147483647" step="1"' : '') ?>
                                               placeholder="Enter <?= paymentEscape($label) ?>">
                                        <?php if ($field === 'Code'): ?><small class="text-muted">Lowercase letters, numbers and underscores.</small><?php endif; ?>
                                        <?php if ($field === 'Max'): ?><small class="text-muted">Leave empty for no maximum limit.</small><?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="paymentAudit" class="text-muted mb-3"></div>
                    <button type="submit" id="btnPaymentSubmit" class="btn btn-primary">Submit</button>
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
    const form = $('#frmPayment');
    const modal = $('#add-payment-modal');
    const submit = $('#btnPaymentSubmit');
    const endpoint = 'payment-src.php';
    const redirect = 'admin.php?pg-url=payment-methods&msg=';
    let busy = false;
    const fields = {
        Name: 'name', Code: 'code', Provider: 'provider', Mode: 'mode',
        Min: 'min_amount', Max: 'max_amount', Sort: 'sort_order',
        Desc: 'description', Status: 'status'
    };
    function errorMessage(xhr) {
        return xhr.responseJSON?.message || 'Unable to complete request';
    }
    function message(text) {
        $('#paymentMessage').empty().append($('<div>', {class: 'alert alert-danger'}).text(text || 'Unable to complete request'));
    }
    window.openPayment = function (action, id) {
        if (busy) return;
        busy = true;
        $('#paymentMessage').empty();
        $.getJSON(endpoint, {action, id}).done(r => {
            if (r.status !== 'success' || !r.data || typeof r.data !== 'object' || Array.isArray(r.data)) {
                message(r.message || 'Invalid payment data');
                return;
            }
            const payment = r.data;
            // Always re-enable fields before opening another modal after View.
            form.find(':input').prop('disabled', false);
            form[0].reset();
            validator.resetForm();
            form.find('.is-invalid, .is-valid').removeClass('is-invalid is-valid');
            $('#paymentError,#paymentAudit').empty();
            $('#paymentId').val(payment.id ?? '');
            $('#paymentAction').val(action === 'add' ? 'create' : 'update');
            $('#payment-modal-title').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View') + ' Payment Method' + (payment.name ? ' - ' + payment.name : ''));
            Object.entries(fields).forEach(([key, column]) => {
                $('#payment' + key).val(payment[column] ?? '');
            });
            if (action !== 'add') {
                $('#paymentAudit').text('Created: ' + (payment.created_at || '—') + ' | By: ' + (payment.created_by || '—') + ' | Updated: ' + (payment.updated_at || '—') + ' | By: ' + (payment.updated_by || '—'));
            }
            form.find(':input').prop('disabled', action === 'view');
            submit.toggle(action !== 'view');
            modal.modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    };

    $('#paymentList').on('click', '.payment-action', function () {
        const action = $(this).attr('data-action');
        const id = $(this).attr('data-id');
        if (action !== 'delete') {
            openPayment(action, id);
            return;
        }
        if (busy || !confirm('Delete this payment method? If already used in orders, set it In-Active instead.')) return;
        busy = true;
        $.post(endpoint, {
            paymentAction: 'delete', paymentId: id,
            csrf_token: form.find('[name=csrf_token]').val()
        }, null, 'json').done(r => {
            if (r.status === 'success') location.href = redirect + '3';
            else message(r.message);
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    });

    $('#paymentName').on('input', function () {
        if ($('#paymentAction').val() === 'create' && !$('#paymentCode').data('manual')) {
            $('#paymentCode').val(this.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 50).replace(/_$/, ''));
        }
    });

    $('#paymentCode').on('input', function () { $(this).data('manual', true); });

    modal.on('hidden.bs.modal', function () { $('#paymentCode').removeData('manual'); });

    $.validator.addMethod('paymentCodeFormat', function (v, e) {
        return this.optional(e) || /^[a-z0-9_]{3,50}$/.test(v);
    }, 'Use 3–50 lowercase letters, numbers and underscores.');

    $.validator.addMethod('paymentMoney', function (v, e) {
        return this.optional(e) || /^[0-9]{1,10}(\.[0-9]{1,2})?$/.test(v);
    }, 'Enter a valid amount with up to two decimal places.');

    $.validator.addMethod('paymentRange', function (v, e) {
        return this.optional(e) || Number(v) >= Number($('#paymentMin').val());
    }, 'Maximum amount must be at least the minimum amount.');

    const validator = form.validate({
        rules: {
            paymentName: {required:true, minlength:3, maxlength:100, normalizer:v => v.trim()},
            paymentCode: {required:true, paymentCodeFormat:true},
            paymentProvider: {required:true},
            paymentMode: {required:true},
            paymentMin: {required:true, number:true, min:1, max:9999999999.99, paymentMoney:true},
            paymentMax: {number:true, min:1, max:9999999999.99, paymentMoney:true, paymentRange:true},
            paymentSort: {required:true, digits:true, min:0, max:2147483647},
            paymentStatus: {required:true},
            paymentDesc: {maxlength:500, normalizer:v => v.trim()}
        },
        messages: {
            paymentName: {
                required:'Please enter the method name.', 
                minlength:'Minimum 3 characters required.', 
                maxlength:'Maximum 100 characters allowed.'
            },
            paymentCode: {
                required:'Please enter the code.', 
                paymentCodeFormat:'Use 3–50 lowercase letters, numbers and underscores.'
            },
            paymentProvider: {
                required:'Please select the provider.'
            },
            paymentMode: {
                required:'Please select the mode.'
            },
            paymentMin: {
                required:'Please enter the minimum amount.', 
                number:'Please enter a valid number.', 
                min:'Minimum amount must be at least ₹1.', 
                max:'Maximum allowed amount is ₹9,999,999,999.99.', 
                paymentMoney:'Enter a valid amount with up to two decimal places.'
            },
            paymentMax: {
                number:'Please enter a valid number.', 
                min:'Maximum amount must be at least ₹1.',
                max:'Maximum allowed amount is ₹9,999,999,999.99.', 
                paymentMoney:'Enter a valid amount with up to two decimal places.', 
                paymentRange:'Maximum amount must be at least the minimum amount.'
            },
            paymentSort: {
                required:'Please enter the display order.', 
                digits:'Please enter a whole number.', 
                min:'Display order must be at least 0.',
                max:'Maximum display order is 2147483647.'
            },
            paymentStatus: {
                required:'Please select the status.'
            },
            paymentDesc: {
                maxlength:'Maximum 500 characters allowed.'
            }
        },
        errorElement: 'span',
        errorClass: 'error invalid-feedback',
        errorPlacement: function (error, element) { error.insertAfter(element); },
        highlight: function (element) { $(element).addClass('is-invalid'); },
        unhighlight: function (element) { $(element).removeClass('is-invalid'); },
        submitHandler: function (element) {
            if (busy) return false;
            const action = $('#paymentAction').val();
            $('#paymentError').empty();
            busy = true;
            submit.prop('disabled', true).text('Saving...');
            $.ajax({url:endpoint, type:'POST', data:new FormData(element), processData:false, contentType:false, dataType:'json'}).done(r => {
                if (r.status === 'success') location.href = redirect + (action === 'create' ? '1' : '2');
                else $('#paymentError').text(r.message || 'Unable to save payment method');
            }).fail(xhr => $('#paymentError').text(errorMessage(xhr))).always(() => {
                busy = false;
                submit.prop('disabled', false).text('Submit');
            });
            return false;
        }
    });
    $('#paymentMin').on('change', function () {
        if ($('#paymentMax').val() !== '') validator.element('#paymentMax');
    });
    modal.on('hide.bs.modal', function (e) { if (busy) e.preventDefault(); });

    $('#paymentList').DataTable({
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
              filename: "Payment Method",
              title: "Payment Method"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Payment Method",
              title: "Payment Method"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Payment Method",
              title: "Payment Method"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#paymentList_wrapper .col-md-6:eq(0)');

    /*$(document).ready(function () {
      $('.nav-sidebar').on('click', '.nav-item > a[href="#"]', function (e) {
        e.preventDefault();
        const parent = $(this).parent('.nav-item');
        const submenu = parent.children('.nav-treeview');
        parent.toggleClass('menu-open');
        submenu.stop(true, true).slideToggle(300);
      });
    })(jQuery);*/

})(jQuery);
</script>

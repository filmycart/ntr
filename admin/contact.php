<?php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['login_id'])) {
        echo 'Login required';
        return;
    }

    // Enforce the application's payment-management permission here if roles are used.
    $_SESSION['ecommerce_admin_csrf'] ??= bin2hex(random_bytes(32));
    
    try {
        $data = $conn->query('SELECT * FROM contact ORDER BY id DESC');
        if (!$data) {
            throw new RuntimeException('Unable to load Contact');
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
        echo '<div class="alert alert-danger">Unable to load Contact. Check the database setup.</div>';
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
                <h3 class="card-title">Contact</h3>
            </div>
            <div class="card-body">
                <?php
                  $messages = ['3'=>'Contact deleted successfully'];
                  $msg = $_GET['msg'] ?? '';

                  if (is_string($msg) && isset($messages[$msg])):
                ?>
                    <div class="alert alert-<?= $msg === '3' ? 'danger' : 'success' ?> alert-dismissible">
                        <i class="icon fas fa-check-circle"></i><?=$messages[$msg]?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    </div>
                <?php 
                  endif;
                ?>
                <div id="paymentMessage" role="alert" aria-live="polite"></div>
                <table id="contactList" class="table table-bordered table-hover">
                    <thead>
                        <tr class="text-center">
                            <th>ID</th>
                            <th>Name</th>
                            <th>E-Mail</th>
                            <th>Msg</th>
                            <th>Created On</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                          while ($row = $data->fetch_assoc()): 
                        ?>
                          <tr class="text-center">
                              <td><?= $row['id'] ?? '' ?></td>
                              <td><?= $row['name'] ?? '' ?></td>
                              <td><?= $row['email'] ?? '' ?></td>
                              <td><?= $row['msg'] ?? '' ?></td>
                              <td><?=date("d-m-y h:i A",strtotime($row['time'])) ?? '' ?></td>
                              <td><span class="badge badge-<?= (int) $row['status'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $row['status'] === 1 ? 'Active' : 'In-Active' ?></span></td>
                              <td class="text-nowrap">
                                <?php 
                                    foreach (['delete'=>'trash-alt'] as $action=>$icon):
                                ?>
                                      <button type="button" class="btn btn-sm <?=$action === 'delete' ? 'btn-danger' : 'btn-info' ?> contact-action" data-action="<?= $action ?>" data-id="<?=$row['id']?>" title="<?=ucfirst($action) ?>" aria-label="<?=ucfirst($action) ?> payment method">
                                          <i class="fas fa-<?=$icon?>"></i>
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
<form id="frmContact" method="post">
    <input type="hidden"
           name="csrf_token"
           value="<?= htmlspecialchars(
               $_SESSION['ecommerce_admin_csrf'],
               ENT_QUOTES,
               'UTF-8'
           ) ?>">
    <input type="hidden"
           name="recordId"
           id="contactId">
    <input type="hidden"
           name="recordAction"
           id="contactAction">
</form>          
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
    const form = $('#frmContact');
    const endpoint = 'contact-src.php';
    const redirect = 'admin.php?pg-url=contact&msg=';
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

    $('#contactList').on('click', '.contact-action', function () {
        const button = $(this);
        const action = button.attr('data-action');
        const id = button.attr('data-id');

        if (busy) return;
        if (!id || !/^[1-9]\d*$/.test(id)) {
            message('Invalid Contact ID');
            return;
        }

        if (action !== 'delete') {
            message('Invalid action');
            return;
        }

        if (!confirm('Delete this Contact?')) return;
        busy = true;
        button.prop('disabled', true);

        var postData = {
                recordAction: action,
                recordId: id,
                csrf_token: form.find('[name="csrf_token"]').val()
            };

        $.ajax({
            url: endpoint,
            type: 'POST',
            dataType: 'json',
            data: postData
        }).done(r => {
            if (r.status === 'success') {
                location.href = redirect + '3';
            } else {
                message(r.message);
            }
        }).fail(xhr => {
            message(errorMessage(xhr));
        }).always(() => {
            busy = false;
            button.prop('disabled', false);
        });
    });

    $('#contactList').DataTable({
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
              filename: "Contact Us",
              title: "Contact Us"
          },
          {
              extend: "excelHtml5",
              text: "Excel",
              filename: "Contact Us",
              title: "Contact Us"
          },
          {
              extend: "pdfHtml5",
              text: "PDF",
              filename: "Contact Us",
              title: "Contact Us"
          },
          "print",
          "colvis"
        ]
    }).buttons()
      .container()
      .appendTo('#contactList_wrapper .col-md-6:eq(0)');
})(jQuery);
</script>

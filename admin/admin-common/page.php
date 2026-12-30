<?php
    require_once __DIR__ . '/core.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $pageUrl = ucwords(str_replace('-', ' ', $_GET['pg-url']?:''));

    try {
        if (empty($_SESSION['login_id'])) {
            throw new RuntimeException('Login required', 401);
        }

        if (!isset($conn)) {
            require __DIR__ . '/../connection.php';
        }

        $conn->set_charset('utf8mb4');

        $module = $adminModule;
        $cfg = amModules()[$module];
        $identity = amIdentity($conn);

        amRequire($identity, $module, 'view');

        $_SESSION['ecommerce_admin_csrf'] ??= bin2hex(random_bytes(32));

        $actions = amCan($identity, $module, 'manage') ? amActions($cfg) : [];
        $fields = amFields($module);

        $columns = array_values(array_unique(array_merge(
            ['id'],
            array_intersect($cfg['list'], amVisible($module)),
            in_array('status', amVisible($module), true) ? ['status'] : [],
            $module === 'orders' ? ['grand_total'] : [],
            $module === 'stock_adjustments' ? ['stock_after'] : [],
            ['created_at']
        )));

        $rows = amRows(
            $conn,
            'SELECT ' . implode(',', array_map('amIdent', $columns))
            . ' FROM ' . amTable($module)
            . ' ORDER BY id DESC LIMIT 501'
        );

        $limited = count($rows) > 500;

        if ($limited) {
            array_pop($rows);
        }

        $slug = str_replace('_', '-', $module);
    } catch (Throwable $e) {
        $errorCode = (int)$e->getCode();
        error_log('Ecommerce admin page (' . ($adminModule ?? 'unknown') . '): '
            . get_class($e) . ' ' . $errorCode . ' ' . $e->getMessage());

        if (in_array($errorCode, [401, 403], true)) {
            $message = $e->getMessage();
        } elseif ($errorCode === 1146 && str_contains($e->getMessage(), ".shipments'")) {
            $message = 'The shipments table is missing. Import database/shipments-fix.sql into the application database.';
        } elseif ($errorCode === 1146) {
            $message = 'A required database table is missing. Check the database migrations and server log.';
        } else {
            $message = 'Unable to load this module. Check the server log and database setup.';
        }

        echo '<div class="alert alert-danger">'
            . amEscape($message)
            . '</div>';

        return;
    }

    function amPageLabel($col, $cfg){
        return $cfg['fields'][$col]['label'] ?? ucwords(str_replace('_', ' ', $col));
    }
?>
<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
<section class="content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?=amEscape($cfg['title'])?></h3>
            </div>
            <div class="card-body">
                <?php if (in_array($module, ['orders','shipments'], true) && amCan($identity, 'orders', 'manage')): ?>
                    <p><a class="btn btn-outline-primary btn-sm" href="shiprocket.php">Shiprocket fulfilment</a></p>
                <?php endif; ?>
                <?php if ($module === 'today_offers'): ?>
                    <p>Select a variant and set its offer price and inclusive dates in India time. Each variant can have one offer record.</p>
                <?php endif; ?>
                <div id="amMessage" role="alert"></div>
                <?php 
                    if (isset($_GET['msg']) && in_array($_GET['msg'], ['1', '2'], true)): 
                ?>
                    <div class="alert alert-success">
                        <i class="icon fas fa-check-circle"></i>
                        <?=[
                        '1' => $pageUrl.' created successfully',
                        '2' => $pageUrl.' updated successfully'
                        ][$_GET['msg']]?>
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
                    <div class="alert alert-danger">
                        <i class="icon fas fa-check-circle"></i>
                        <?=[
                        '3' => $pageUrl.' deleted successfully'
                        ][$_GET['msg']]?>
                        <button type="button" class="close"Z data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>                        
                    </div>
                <?php 
                    endif; 
                ?>
                <?php if (!$actions): ?>
                    <p class="text-muted">View-only records. Changes must use an authorized business workflow.</p>
                <?php endif; ?>
                <?php if ($limited): ?>
                    <div class="alert alert-warning">Showing latest 500 records. Search and exports apply only to these records.</div>
                <?php endif; ?>
                <?php if (in_array('create', $actions, true)): ?>
                    <div class="text-right mb-3">
                        <button id="amCreate" type="button" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> Create</button>
                    </div>
                <?php endif; ?>
                <div class="table-responsive">
                    <table id="amList" class="table table-bordered table-hover">
                        <thead>
                            <tr class="text-center">
                                <?php foreach ($columns as $col): ?>
                                    <th><?= amEscape(amPageLabel($col, $cfg)) ?></th>
                                <?php endforeach; ?>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr class="text-center">
                                    <?php foreach ($columns as $col):
                                        $val = $row[$col] ?? '';
                                    ?>
                                        <td>
                                            <?php if ($col === 'status' && ($cfg['fields'][$col]['type'] ?? '') === 'b'): ?><span class="badge badge-<?= $val == 1 ? 'success' : 'secondary' ?>"><?= $val == 1 ? 'Active' : 'In-Active' ?></span><?php else: ?>
                                                <?=amEscape(mb_strimwidth((string) $val, 0, 120, '…')) ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-nowrap">
                                        <?php foreach (['view' => 'eye', 'edit' => 'edit', 'delete' => 'trash-alt'] as $action => $icon):
                                            if ($action === 'edit' && !in_array('update', $actions, true)
                                                || $action === 'delete' && !in_array('delete', $actions, true)) {
                                                continue;
                                            }
                                        ?>
                                            <button type="button"
                                                    class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> am-action"
                                                    data-id="<?= amEscape($row['id']) ?>"
                                                    data-action="<?= $action ?>"
                                                    title="<?= ucfirst($action) ?>"
                                                    aria-label="<?= ucfirst($action) ?>"><i class="fas fa-<?= $icon ?>"></i></button>
                                        <?php endforeach; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
<div class="modal fade" id="amModal" tabindex="-1" role="dialog" aria-labelledby="amTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="amTitle"></h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="amError" class="text-danger mb-2" role="alert"></div>
                <dl id="amDetails" class="row" style="overflow-wrap:anywhere"></dl>
                <form id="amForm" method="post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= amEscape($_SESSION['ecommerce_admin_csrf']) ?>">
                    <input type="hidden" name="recordId">
                    <input type="hidden" name="recordAction">
                    <div class="row">
                        <?php foreach ($fields as $col => $f):
                            $type = $f['type'];
                            $label = $f['label'];
                            $options = $type === 'enum'
                                ? array_combine($f['options'], $f['options'])
                                : ($type === 'b'
                                    ? ['1' => 'Active', '2' => 'In-Active']
                                    : ($type === 'r'
                                        ? array_combine(range(1, 5), range(1, 5))
                                        : null));
                        ?>
                            <div class="<?= in_array($type, ['t', 'j'], true) ? 'col-12' : 'col-md-4' ?>">
                                <div class="form-group">
                                    <label for="am_<?= amEscape($col) ?>"><?= amEscape($label) ?> <?= $f['required'] ? '<span class="text-danger">*</span>' : '' ?></label>

                                    <?php if ($options !== null): ?>
                                        <select class="form-control" id="am_<?= $col ?>" name="<?= $col ?>">
                                            <option value="">Select</option>
                                            <?php foreach ($options as $val => $name): ?>
                                                <option value="<?= amEscape($val) ?>"><?= amEscape(ucfirst(str_replace('_', ' ', (string) $name))) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif (in_array($type, ['t', 'j'], true)): ?>
                                        <textarea class="form-control"
                                                  id="am_<?= $col ?>"
                                                  name="<?= $col ?>"
                                                  rows="4"
                                                  maxlength="65535"></textarea>
                                    <?php else: ?>
                                        <input class="form-control"
                                               id="am_<?= $col ?>"
                                               name="<?= $col ?>"
                                               type="<?= ['email' => 'email', 'date' => 'date', 'dt' => 'datetime-local'][$type] ?? 'text' ?>"
                                               <?= isset($f['max']) ? 'maxlength="' . (int) $f['max'] . '"' : '' ?>
                                               <?= in_array($type, ['i', 'q', 'm', 'p'], true)
                                                   ? 'inputmode="' . (in_array($type, ['m', 'p'], true) ? 'decimal' : 'numeric') . '"'
                                                   : '' ?>
                                               <?= $type === 'dt' ? 'step="1"' : '' ?>
                                               <?= $module === 'today_offers' && $col === 'variant_id' ? 'list="amVariantOptions"' : '' ?>>
                                        <?php if ($module === 'today_offers' && $col === 'variant_id'): ?>
                                            <datalist id="amVariantOptions">
                                                <?php foreach (amRows($conn,'SELECT v.id,v.sku,p.name FROM product_variants v JOIN product p ON p.id=v.product_id ORDER BY p.name,v.id') as $variant): ?>
                                                    <option value="<?= amEscape($variant['id']) ?>"><?= amEscape($variant['name'].' · '.$variant['sku']) ?></option>
                                                <?php endforeach; ?>
                                            </datalist>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if (isset($f['ref'])): ?>
                                        <small class="text-muted">Enter existing <?= amEscape($f['ref']) ?> ID.</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button class="btn btn-primary" id="amSubmit" type="submit">Submit</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Load the same local AdminLTE plugin assets as the reference page. If the parent already loads them, remove duplicates and keep jQuery before this script. -->
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/jquery-validation/jquery.validate.min.js"></script>
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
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

        const cfg = <?= json_encode(
            [
                'slug' => $slug,
                'title' => $cfg['title'],
                'mode' => $cfg['mode'],
                'fields' => $fields,
                'labels' => array_map(fn($f) => $f['label'], $cfg['fields']),
                'actions' => $actions,
                'export' => !in_array(
                    $cfg['group'],
                    ['Security', 'Logs', 'Customers', 'Settings', 'Orders', 'Payments', 'Cart', 'Returns'],
                    true
                )
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        ) ?>;

        const form = $('#amForm'),
              modal = $('#amModal'),
              endpoint = cfg.slug + '-src.php';

        let busy = false;

        const error = x => x.responseJSON?.message || 'Unable to complete request';

        const message = t => $('#amMessage').empty().append(
            $('<div>', {class: 'alert alert-danger'}).text(t)
        );

        const refresh = action => location.href = 'admin.php?pg-url='
            + encodeURIComponent(cfg.slug)
            + '&msg=' + ({create: 1, update: 2, delete: 3}[action]);

        function detail(row) {
            const el = $('#amDetails').empty();

            Object.entries(row).forEach(([k, v]) => {
                el.append(
                    $('<dt>', {class: 'col-sm-4'}).text(cfg.labels[k] || k.replace(/_/g, ' ')),
                    $('<dd>', {class: 'col-sm-8', css: {whiteSpace: 'pre-wrap'}}).text(v ?? '—')
                );
            });
        }

        function open(action, id) {
            if (busy) return;

            busy = true;

            $.getJSON(endpoint, {action, id})
                .done(r => {
                    if (r.status !== 'success') {
                        message(r.message);
                        return;
                    }

                    const row = r.data || {};

                    form[0].reset();
                    validator.resetForm();
                    form.find('.is-invalid').removeClass('is-invalid');
                    $('#amError').empty();

                    $('#amTitle').text(
                        ({add: 'Create', edit: 'Edit', view: 'View'}[action]) + ' ' + cfg.title
                    );

                    $('#amDetails').empty().toggle(
                        action === 'view' || (action === 'edit' && cfg.mode !== 'crud')
                    );

                    form.toggle(action !== 'view');

                    if (action === 'view' || (action === 'edit' && cfg.mode !== 'crud')) {
                        detail(row);
                    }

                    form.find('[name=recordId]').val(row.id || '');
                    form.find('[name=recordAction]').val(action === 'add' ? 'create' : 'update');

                    Object.entries(cfg.fields).forEach(([k, f]) => {
                        let v = row[k] ?? '';

                        if (action === 'add' && f.type === 'b') v = '1';
                        if (f.type === 'dt') v = String(v).replace(' ', 'T');

                        $('#am_' + k).val(v);
                    });

                    if (cfg.mode === 'order') {
                        const next = {
                            pending: 'confirmed',
                            confirmed: 'processing',
                            processing: 'shipped',
                            shipped: 'delivered'
                        }[row.status];

                        $('#am_status').val(next || '');
                    }

                    modal.modal('show');
                })
                .fail(x => message(error(x)))
                .always(() => busy = false);
        }

        $('#amCreate').on('click', () => open('add'));

        $('#amList').on('click', '.am-action', function () {
            const action = $(this).attr('data-action'),
                  id = $(this).attr('data-id');

            if (action !== 'delete') {
                open(action, id);
                return;
            }

            if (busy || !confirm('Are you sure you want to delete this record?')) return;

            busy = true;

            $.post(endpoint, {
                recordAction: 'delete',
                recordId: id,
                csrf_token: form.find('[name=csrf_token]').val()
            }, null, 'json')
                .done(r => r.status === 'success' ? refresh('delete') : message(r.message))
                .fail(x => message(error(x)))
                .always(() => busy = false);
        });

        $.validator.addMethod('amFormat', function (v, e, type) {
            if (this.optional(e)) return true;

            switch (type) {
                case 'i':
                    return /^[1-9][0-9]{0,18}$/.test(v);

                case 'q':
                    return /^\d{1,10}$/.test(v) && Number(v) <= 4294967295;

                case 'm':
                case 'p':
                    return /^\d{1,10}(\.\d{1,2})?$/.test(v) && (type !== 'p' || Number(v) <= 100);

                case 'j':
                    try {
                        JSON.parse(v);
                        return true;
                    } catch (e) {
                        return false;
                    }

                default:
                    return true;
            }
        }, 'Enter a valid value.');

        const rules = {}, messages = {};

        Object.entries(cfg.fields).forEach(([k, f]) => {
            rules[k] = {
                required: f.required,
                normalizer: v => v.trim()
            };

            messages[k] = {
                required: 'Please enter ' + f.label.toLowerCase()
            };

            if (f.max) rules[k].maxlength = f.max;
            if (f.type === 'email') rules[k].email = true;
            if (['i', 'q', 'm', 'p', 'j'].includes(f.type)) rules[k].amFormat = f.type;
        });

        const validator = form.validate({
            rules,
            messages,
            errorElement: 'span',
            errorClass: 'error invalid-feedback',
            errorPlacement: (err, el) => err.insertAfter(el),
            highlight: el => $(el).addClass('is-invalid'),
            unhighlight: el => $(el).removeClass('is-invalid'),

            submitHandler: function (el) {
                if (busy) return false;

                busy = true;

                $('#amError').empty();
                $('#amSubmit').prop('disabled', true).text('Saving...');

                const action = form.find('[name=recordAction]').val();

                $.ajax({
                    url: endpoint,
                    type: 'POST',
                    data: new FormData(el),
                    processData: false,
                    contentType: false,
                    dataType: 'json'
                })
                    .done(r => r.status === 'success' ? refresh(action) : $('#amError').text(r.message))
                    .fail(x => $('#amError').text(error(x)))
                    .always(() => {
                        busy = false;
                        $('#amSubmit').prop('disabled', false).text('Submit');
                    });

                return false;
            }
        });

        modal.on('hide.bs.modal', e => {
            if (busy) e.preventDefault();
        });

        const exportOptions = {
            columns: ':not(:last-child)',
            format: {
                body: (data, row, col, node) => {
                    const v = $(node).text();
                    return /^[\s]*[=+\-@]/.test(v) ? "'" + v : v;
                }
            }
        };

        const fileName = cfg.slug + '-' + new Date().toISOString().slice(0, 10);

        const dt = $('#amList').DataTable({
            order: [[0, 'desc']],
            responsive: true,
            autoWidth: false,

            columnDefs: [{
                targets: -1,
                orderable: false,
                searchable: false
            }],

            buttons: cfg.export
                ? ['copy', 'csvHtml5', 'excelHtml5', 'pdfHtml5', 'print']
                    .map(extend => ({
                        extend,
                        title: cfg.title,
                        filename: fileName,
                        exportOptions
                    }))
                    .concat('colvis')
                : ['colvis']
        });

        dt.buttons().container().appendTo(
            '#amList_wrapper .col-md-6:eq(0)'
        );
    })(jQuery);
</script>

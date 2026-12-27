<?php
    require_once __DIR__ . '/security-common.php';
    require_once __DIR__ . '/connection.php';

    $conn->set_charset('utf8mb4');

    if (!securityCan($conn, 'security.manage')) {
        http_response_code(403);
        echo '<div class="alert alert-danger">Super Admin access required.</div>';
        return;
    }

    $_SESSION['security_csrf'] ??= bin2hex(random_bytes(32));

    $cfg = securityConfig($securityModule);
    $rows = securityList($conn, $securityModule);
    $p = $cfg['prefix'];
    $e = 'securityEscape';
    $hasStatus = $securityModule !== 'permissions';

    $map = match ($securityModule) {
        'admin-users' => [
            'Name' => 'display_name',
            'Email' => 'email'
        ],
        'roles' => [
            'Name' => 'name',
            'Code' => 'code',
            'Desc' => 'description'
        ],
        'permissions' => [
            'Code' => 'code',
            'Desc' => 'description'
        ]
    };
?>
    <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
    <section class="content">
        <div class="container-fluid">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><?=$e($cfg['title']) ?></h3>
                </div>
                <div class="card-body">
                    <?php if (in_array($_GET['msg'] ?? '', ['1', '2'], true)): ?>
                        <div class="alert alert-success alert-dismissible">
                            <i class="icon fas fa-check-circle"></i>
                            <?=$e($cfg['singular'] . ' ' . [
                                '1' => 'created',
                                '2' => 'updated'
                            ][$_GET['msg']] . ' successfully') ?>
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                        </div>
                    <?php endif; ?>
                    <?php if (in_array($_GET['msg'] ?? '', ['3'], true)): ?>
                        <div class="alert alert-danger alert-dismissible">
                            <i class="icon fas fa-check-circle"></i>
                            <?=$e($cfg['singular'] . ' ' . [
                                '3' => $securityModule === 'admin-users' ? 'deactivated' : 'deleted'
                            ][$_GET['msg']] . ' successfully') ?>
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                        </div>
                    <?php endif; ?>
                    <div id="<?= $p ?>Message" role="alert"></div>
                    <div class="text-right mb-3">
                        <button type="button" class="btn btn-info btn-sm" id="<?=$p?>Create">
                            <i class="fas fa-plus"></i> Create
                        </button>
                    </div>
                    <table id="<?= $p ?>List" class="table table-bordered table-hover">
                        <thead>
                            <tr class="text-center">
                                <?php foreach ($cfg['columns'] as $label): ?>
                                    <th><?= $e($label) ?></th>
                                <?php endforeach; ?>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr class="text-center">
                                    <?php foreach ($cfg['columns'] as $col => $label): ?>
                                        <td>
                                            <?php if ($col === 'status'): ?>
                                                <span class="badge badge-<?= (int)$row[$col] === 1 ? 'success' : 'secondary' ?>">
                                                    <?= (int)$row[$col] === 1 ? 'Active' : 'In-Active' ?>
                                                </span>
                                            <?php else: ?>
                                                <?= $e($row[$col] ?? '—') ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-nowrap">
                                        <?php
                                        $protected = ($securityModule === 'roles' && $row['code'] === 'super_admin')
                                            || ($securityModule === 'admin-users' && (string)$row['login_id'] === (string)$_SESSION['login_id']);
                                        ?>
                                        <?php
                                        foreach (['view' => 'eye', 'edit' => 'edit', 'delete' => 'trash-alt'] as $action => $icon):
                                            if ($protected && $action !== 'view') continue;
                                        ?>
                                            <button type="button"
                                                    class="btn btn-sm <?= $action === 'delete' ? 'btn-danger' : 'btn-info' ?> <?= $p ?>-action"
                                                    data-action="<?= $action ?>"
                                                    data-id="<?= $e($row['id']) ?>"
                                                    title="<?= $action === 'delete' && $securityModule === 'admin-users' ? 'Deactivate' : ucfirst($action) ?>">
                                                <i class="fas fa-<?= $icon ?>"></i>
                                            </button>
                                        <?php endforeach; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div class="modal fade" id="<?= $p ?>Modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="<?= $p ?>Title"></h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body">
                    <div id="<?= $p ?>Error" class="text-danger mb-2" role="alert"></div>

                    <form id="frm<?= ucfirst($p) ?>" method="post" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['security_csrf']) ?>">
                        <input type="hidden" name="<?= $p ?>Id" id="<?= $p ?>Id">
                        <input type="hidden" name="<?= $p ?>Action" id="<?= $p ?>Action">

                        <div class="row">
                            <?php
                            foreach ($cfg['fields'] as $key => [$label, $type, $max]):
                                $required = $key !== 'Password' && ($key !== 'Desc' || $securityModule === 'permissions');
                            ?>
                                <div class="<?= $type === 'textarea' ? 'col-12' : 'col-md-6' ?>">
                                    <div class="form-group <?= $key === 'Password' ? 'password-field' : '' ?>">
                                        <label for="<?= $p . $key ?>">
                                            <?= $e($label) ?><?= $required ? '<span class="text-danger">*</span>' : '' ?>
                                        </label>

                                        <?php if ($type === 'textarea'): ?>
                                            <textarea class="form-control"
                                                      name="<?= $p . $key ?>"
                                                      id="<?= $p . $key ?>"
                                                      rows="3"
                                                      maxlength="<?= $max ?>"></textarea>
                                        <?php else: ?>
                                            <input type="<?= $type ?>"
                                                   class="form-control"
                                                   name="<?= $p . $key ?>"
                                                   id="<?= $p . $key ?>"
                                                   maxlength="<?= $max ?>"
                                                   <?= $key === 'Password' ? 'autocomplete="new-password"' : '' ?>>
                                        <?php endif; ?>

                                        <?php if ($key === 'Password'): ?>
                                            <small class="text-muted">12–72 bytes. Leave blank during edit to retain the password.</small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <?php if ($hasStatus): ?>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="d-block">Status<span class="text-danger">*</span></label>
                                        <label class="mr-3">
                                            <input type="radio" name="<?= $p ?>Status" value="1" checked> Active
                                        </label>
                                        <label>
                                            <input type="radio" name="<?= $p ?>Status" value="2"> In-Active
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($cfg['selection']): ?>
                                <div class="col-12">
                                    <div class="form-group">
                                        <label><?= $e($cfg['selection']) ?><?= $securityModule === 'admin-users' ? '<span class="text-danger">*</span>' : '' ?></label>
                                        <div id="<?= $p ?>Options"
                                             class="border rounded p-3"
                                             style="max-height:260px;overflow:auto"></div>
                                        <div id="<?= $p ?>SelectionError"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div id="<?= $p ?>Audit" class="text-muted mb-3"></div>
                        <button type="submit" id="<?= $p ?>Submit" class="btn btn-primary">Submit</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php // Same plugin paths as the uploaded products.php. Remove duplicate imports if your layout already loads them. ?>
    <script src="plugins/jquery/jquery.min.js"></script>
    <script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="plugins/jquery-validation/jquery.validate.min.js"></script>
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

            const cfg = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                module = <?= json_encode($securityModule) ?>,
                fields = <?= json_encode($map) ?>,
                p = cfg.prefix;

            const el = s => $('#' + p + s),
                form = $('#frm' + p.charAt(0).toUpperCase() + p.slice(1)),
                list = el('List');

            let busy = false;

            const failure = x => x.responseJSON?.message || 'Unable to complete request';
            const message = t => el('Message').empty().append($('<div>', {class: 'alert alert-danger'}).text(t));
            const redirect = n => location.href = 'admin.php?pg-url=' + encodeURIComponent(module) + '&msg=' + n;

            function openRecord(action, id) {
                if (busy) return;
                busy = true;

                $.getJSON(cfg.endpoint, {action, id})
                    .done(r => {
                        if (r.status !== 'success') {
                            message(r.message);
                            return;
                        }

                        form[0].reset();
                        form.find(':input').prop('disabled', false);
                        validator.resetForm();
                        form.find('.is-invalid').removeClass('is-invalid');
                        el('Error').empty();
                        el('Audit').empty();
                        el('SelectionError').empty();

                        const d = r.data,
                            record = d.record || {},
                            selected = (d.selected || []).map(String);

                        el('Id').val(record.id || '');
                        el('Action').val(action === 'add' ? 'create' : 'update');
                        el('Title').text(({add: 'Create', edit: 'Edit', view: 'View'})[action] + ' ' + cfg.singular);

                        Object.entries(fields).forEach(([k, v]) => el(k).val(record[v] ?? ''));
                        el('Password').val('');
                        form.find('.password-field').toggle(action !== 'view');

                        form.find('[name="' + p + 'Status"]')
                            .filter(function () {
                                return this.value === String(record.status ?? 1);
                            })
                            .prop('checked', true);

                        const options = el('Options').empty();

                        (d.options || []).forEach(o => {
                            const key = p + 'Option' + o.id,
                                checked = selected.includes(String(o.id)),
                                inactive = Number(o.status) === 2;

                            const input = $('<input>', {
                                type: 'checkbox',
                                class: 'custom-control-input',
                                name: p + 'Selection[]',
                                id: key,
                                value: o.id
                            }).prop('checked', checked).prop('disabled', inactive && !checked);

                            options.append(
                                $('<div>', {class: 'custom-control custom-checkbox'}).append(
                                    input,
                                    $('<label>', {class: 'custom-control-label', for: key})
                                        .text(o.name + (o.description ? ' — ' + o.description : '') + (inactive ? ' (Inactive)' : ''))
                                )
                            );
                        });

                        if (cfg.selection && !d.options.length) options.text('No options available');
                        if (record.id) el('Audit').text('Created: ' + (record.created_at || '—') + ' | Updated: ' + (record.updated_at || '—'));
                        if (action === 'view') form.find(':input').prop('disabled', true);

                        el('Submit').toggle(action !== 'view');
                        el('Modal').modal('show');
                    })
                    .fail(x => message(failure(x)))
                    .always(() => busy = false);
            }

            el('Create').on('click', () => openRecord('add'));

            list.on('click', '.' + p + '-action', function () {
                const action = $(this).attr('data-action'),
                    id = $(this).attr('data-id');

                if (action !== 'delete') {
                    openRecord(action, id);
                    return;
                }

                if (busy || !confirm(module === 'admin-users' ? 'Deactivate this account?' : 'Delete this record?')) return;
                busy = true;

                $.post(cfg.endpoint, {
                    [p + 'Action']: 'delete',
                    [p + 'Id']: id,
                    csrf_token: form.find('[name=csrf_token]').val()
                }, null, 'json')
                    .done(r => r.status === 'success' ? redirect(3) : message(r.message))
                    .fail(x => message(failure(x)))
                    .always(() => busy = false);
            });

            $.validator.addMethod(
                'securityRoleCode',
                v => /^[a-z][a-z0-9_]*$/.test(v) && v !== 'super_admin',
                'Use lowercase letters, numbers and underscores.'
            );

            $.validator.addMethod(
                'securityPermissionCode',
                v => /^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/.test(v) && !v.startsWith('security.'),
                'Use a code such as products.view.'
            );

            $.validator.addMethod(
                'securityPasswordBytes',
                function (v, e) {
                    return this.optional(e) || (new TextEncoder().encode(v).length >= 12 && new TextEncoder().encode(v).length <= 72);
                },
                'Password must contain 12–72 bytes.'
            );

            const rules = {}, messages = {};

            if (module === 'admin-users') {
                rules[p + 'Name'] = {
                    required: true,
                    minlength: 3,
                    maxlength: 100
                };
                rules[p + 'Email'] = {
                    required: true,
                    email: true,
                    maxlength: 100
                };
                rules[p + 'Password'] = {
                    required: () => el('Action').val() === 'create',
                    securityPasswordBytes: true
                };
                rules[p + 'Selection[]'] = {
                    required: true
                };

                messages[p + 'Name'] = {
                    required: 'Please enter the display name.'
                };
                messages[p + 'Email'] = {
                    required: 'Please enter an email address.',
                    email: 'Please enter a valid email address.'
                };
                messages[p + 'Selection[]'] = {
                    required: 'Please select at least one role.'
                };
                messages[p + 'Password'] = {
                    required: 'Please enter a password.'
                };
            } else if (module === 'roles') {
                rules[p + 'Name'] = {
                    required: true,
                    minlength: 3,
                    maxlength: 100
                };
                rules[p + 'Code'] = {
                    required: true,
                    minlength: 3,
                    maxlength: 100,
                    securityRoleCode: true
                };
                rules[p + 'Desc'] = {
                    maxlength: 500
                };
            } else {
                rules[p + 'Code'] = {
                    required: true,
                    minlength: 3,
                    maxlength: 150,
                    securityPermissionCode: true
                };
                rules[p + 'Desc'] = {
                    required: true,
                    minlength: 3,
                    maxlength: 255
                };
            }

            if (module !== 'permissions') rules[p + 'Status'] = {required: true};

            const validator = form.validate({
                rules,
                messages,
                errorElement: 'span',
                errorClass: 'error invalid-feedback',
                errorPlacement: (error, element) => {
                    if (element.attr('name') === p + 'Selection[]')
                        error.addClass('d-block').appendTo(el('SelectionError'));
                    else if (element.is(':radio'))
                        error.addClass('d-block').appendTo(element.closest('.form-group'));
                    else error.insertAfter(element);
                },
                highlight: e => $(e).addClass('is-invalid'),
                unhighlight: e => $(e).removeClass('is-invalid'),
                submitHandler: function (element) {
                    if (busy) return false;
                    busy = true;

                    el('Error').empty();
                    el('Submit').prop('disabled', true).text('Saving...');
                    const action = el('Action').val();

                    $.ajax({
                        url: cfg.endpoint,
                        type: 'POST',
                        data: new FormData(element),
                        processData: false,
                        contentType: false,
                        dataType: 'json'
                    })
                        .done(r => r.status === 'success' ? redirect(action === 'create' ? 1 : 2) : el('Error').text(r.message))
                        .fail(x => el('Error').text(failure(x)))
                        .always(() => {
                            busy = false;
                            el('Submit').prop('disabled', false).text('Submit');
                        });

                    return false;
                }
            });

            el('Modal')
                .on('hide.bs.modal', e => {
                    if (busy) e.preventDefault();
                })
                .on('hidden.bs.modal', () => el('Password').val(''));

            list.DataTable({
                order: [[0, 'desc']],
                responsive: true,
                autoWidth: false,

                columnDefs: [{
                    targets: -1,
                    orderable: false,
                    searchable: false
                }],
                buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'].map(b =>
                    b === 'colvis' ? b : {
                        extend: b,
                        filename: p + '',
                        title: p.charAt(0).toUpperCase() + p.slice(1) + '',
                        exportOptions: {
                            columns: ':not(:last-child)'
                        }
                    }
                )

            }).buttons().container().appendTo(
                '#'+p+'List_wrapper .col-md-6:eq(0)'
            );
        })(jQuery);
    </script>

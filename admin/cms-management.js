(function ($) {
    'use strict';
    const config = window.cmsManagement;
    const form = $('#frmCms'), modal = $('#cmsModal');
    let busy = false, options = {}, current = {}, imageUrl = null;
    let bannerToken = '', bannerImage = '';
    const pageBanner = config.table === 'pages';
    function errorMessage(xhr) { return xhr.responseJSON?.message || 'Unable to complete request'; }
    function message(text) { $('#cmsMessage').empty().append($('<div>', {class:'alert alert-danger'}).text(text)); }
    function redirect(msg) { location.href = 'admin.php?pg-url=' + encodeURIComponent(config.route) + '&msg=' + msg; }
    function selectOptions(key, rows, label, selected, placeholder) {
        const select = $('#cms_' + key).empty().append($('<option>', {value:'',text:placeholder}));
        (rows || []).forEach(row => select.append($('<option>', {
            value:String(row.id), text:label(row) + (Number(row.status) === 1 ? '' : ' (In-Active)')
        })));
        select.val(String(selected ?? ''));
        if (select.val() === null) select.val('');
    }
    function renderParents(selected) {
        const menu = String($('#cms_menu_id').val() || '');
        const parents = options.parents || [];
        // Exclude the current item and all its descendants from the parent dropdown.
        const excluded = new Set(current.id ? [String(current.id)] : []);
        let changed;
        do {
            changed = false;
            parents.forEach(row => {
                if (excluded.has(String(row.parent_id)) && !excluded.has(String(row.id))) {
                    excluded.add(String(row.id)); changed = true;
                }
            });
        } while (changed);
        selectOptions('parent_id', parents.filter(row => String(row.menu_id) === menu && !excluded.has(String(row.id))),
            row => row.label + ' (#' + row.id + ')', selected, 'None (top-level)');
    }
    function releaseImage() { if (imageUrl) URL.revokeObjectURL(imageUrl); imageUrl = null; }
    function previewImage() {
        if (!$('#cms_image').length) return;
        releaseImage();
        const box = $('#cmsImagePreview').empty();
        const file = $('#cms_image')[0].files[0];
        const filename = (pageBanner && bannerImage) || current.image || '';
        if (file) { imageUrl = URL.createObjectURL(file); }
        const existing = /^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,249}\.(jpg|jpeg|png|webp)$/i.test(filename);
        const remove = $('#cmsRemoveImage').is(':checked');
        $('#cmsRemoveWrap').toggle(!pageBanner && Boolean(filename) && !file && $('#cmsAction').val() !== 'view');
        const folder = pageBanner ? 'pages' : 'page-sections';
        const src = imageUrl || (!remove && existing ? 'image/' + folder + '/' + encodeURIComponent(filename) : '');
        if (src) {
            const img = $('<img>', {src,alt:pageBanner ? 'Page banner' : 'Section image',class:'img-thumbnail'}).css({width:'240px',height:'150px',objectFit:'contain'});
            img.on('error', () => box.empty().text('Image file unavailable'));
            box.append(img);
        } else box.text(remove ? 'Image will be removed after saving' : 'No image available');
    }
    function openRecord(action, id) {
        if (busy) return;
        busy = true;
        $.getJSON(config.endpoint, {action,id}).done(response => {
            if (response.status !== 'success') { message(response.message); return; }
            form.find(':input').prop('disabled',false);
            form[0].reset(); validator.resetForm(); form.find('.is-invalid').removeClass('is-invalid');
            $('#cmsError,#cmsAudit').empty();
            current = response.data.record || {};
            options = response.data.options || {};
            $('#cmsId').val(current.id || '');
            $('#cmsAction').val(action === 'add' ? 'create' : action === 'view' ? 'view' : 'update');
            $('#cmsModalTitle').text((action === 'add' ? 'Create' : action === 'edit' ? 'Edit' : 'View') + ' ' + config.title + (current[config.source] ? ' - ' + current[config.source] : ''));
            Object.entries(config.fields).forEach(([key,field]) => {
                const type = field[1];
                if (['image','menu','parent','page','status'].includes(type)) return;
                $('#cms_' + key).val(current[key] ?? (type === 'number' ? '0' : key === 'section_type' ? 'content' : ''));
            });
            form.find('[name=status]').filter(function () { return this.value === String(current.status ?? 2); }).prop('checked',true);
            if (config.fields.menu_id) {
                selectOptions('menu_id',options.menus,row => row.name,current.menu_id,'Select Menu');
                renderParents(current.parent_id);
            }
            if (config.fields.page_id) selectOptions('page_id',options.pages,row => row.title + ' (' + row.slug + ')',current.page_id,config.table === 'menu_items' ? 'None (custom URL or heading)' : 'Select Page');
            previewImage();
            if (current.id) $('#cmsAudit').text('Created: ' + (current.created_at || '—') + ' | Updated: ' + (current.updated_at || '—'));
            if (action === 'view') form.find(':input').prop('disabled',true);
            $('#cmsSubmit').toggle(action !== 'view');
            modal.modal('show');
        }).fail(xhr => message(errorMessage(xhr))).always(() => busy = false);
    }
    $('#cmsCreate').on('click',() => openRecord('add'));
    $('#cmsList').on('click','.cms-action',function () {
        const action = $(this).attr('data-action'), id = $(this).attr('data-id');
        if (!['delete','clone'].includes(action)) { openRecord(action,id); return; }
        let prompt = action === 'clone' ? 'Clone this ' + config.title.toLowerCase() + '? The new record will be inactive.' : 'Delete this ' + config.title.toLowerCase() + '?';
        if (config.table === 'pages') prompt = action === 'clone' ? 'Clone this page and all its sections and images? The new page will be inactive.' : 'Delete this page and ALL of its sections? Linked menu items will block deletion.';
        if (config.table === 'menus' && action === 'clone') prompt = 'Clone this menu and its complete item hierarchy? The new menu will be inactive.';
        if (config.table === 'menu_items' && action === 'clone') prompt = 'Clone this menu item only (without children)? The copy will be inactive.';
        if (busy || !confirm(prompt)) return;
        busy = true;
        const button = $(this).prop('disabled',true);
        $.post(config.endpoint,{cmsAction:action,cmsId:id,csrf_token:form.find('[name=csrf_token]').val()},null,'json')
            .done(r => r.status === 'success' ? redirect(action === 'clone' ? 4 : 3) : message(r.message))
            .fail(xhr => message(errorMessage(xhr))).always(() => {busy=false;button.prop('disabled',false);});
    });
    $('#cms_menu_id').on('change',() => renderParents(''));
    if (config.unique) $('#cms_' + config.source).on('input',function () {
        if ($('#cmsAction').val() !== 'create') return;
        const max = config.fields[config.unique][2];
        $('#cms_' + config.unique).val(this.value.toLowerCase().trim().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,max).replace(/-$/,''));
    });
    function discardBanner(token) {
        if (!token) return;
        // Best effort. Expired uploads are also cleaned up on the next upload.
        $.post(config.endpoint, {
            cmsAction:'discard_image', bannerToken:token,
            csrf_token:form.find('[name=csrf_token]').val()
        }, null, 'json');
    }
    function uploadBanner(input) {
        const file = input.files[0];
        if (!file || busy) return;
        const status = $('#cmsUploadStatus');
        $('#cmsError').empty();
        if (file.size > 22097152 || (file.type && !['image/jpeg','image/png','image/webp'].includes(file.type))) {
            input.value = '';
            status.removeClass('text-success').addClass('text-danger').text('Use a JPG, PNG or WEBP image up to 22 MB.');
            previewImage();
            return;
        }
        const data = new FormData();
        data.append('cmsAction','upload_image');
        data.append('csrf_token',form.find('[name=csrf_token]').val());
        data.append('image',file);
        busy = true;
        $(input).prop('disabled',true);
        $('#cmsSubmit').prop('disabled',true);
        status.removeClass('text-danger text-success').text('Uploading banner...');
        $.ajax({url:config.endpoint,type:'POST',data,processData:false,contentType:false,dataType:'json'})
            .done(r => {
                if (r.status !== 'success' || !r.data?.token || !r.data?.image) {
                    status.addClass('text-danger').text(r.message || 'Upload failed.');
                    return;
                }
                const previous = bannerToken;
                bannerToken = r.data.token;
                bannerImage = r.data.image;
                $('#cmsBannerToken').val(bannerToken);
                if (previous) discardBanner(previous);
                status.addClass('text-success').text('Banner uploaded. Save the page to apply it.');
            })
            .fail(xhr => status.addClass('text-danger').text(errorMessage(xhr)))
            .always(() => {
                input.value = '';
                $(input).prop('disabled',false);
                $('#cmsSubmit').prop('disabled',false);
                busy = false;
                previewImage();
            });
    }
    $('#cms_image').on('change',function () {
        if (pageBanner) { uploadBanner(this); return; }
        if (this.files.length) $('#cmsRemoveImage').prop('checked',false);
        previewImage();
    });
    $('#cmsRemoveImage').on('change',previewImage);
    $.validator.addMethod('cmsSlug',v => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v),'Use lowercase letters, numbers and hyphens');
    $.validator.addMethod('cmsCode',v => /^[a-z0-9]+(?:[-_][a-z0-9]+)*$/.test(v),'Use lowercase letters, numbers, hyphens or underscores');
    $.validator.addMethod('cmsCss',function(v,e) {return this.optional(e) || /^[a-zA-Z0-9_-]+(?: +[a-zA-Z0-9_-]+)*$/.test(v);},'Enter space-separated CSS class names');
    $.validator.addMethod('cmsLink',function(v,e) {
        return this.optional(e) || (!/[\x00-\x20\x7f\\]/.test(v) && !v.startsWith('//') && (!/^[^/?#]*:/.test(v) || /^(https?:\/\/|mailto:|tel:)/i.test(v)));
    },'Enter a safe relative URL or HTTP(S), mailto or tel link');
    const rules = {};
    Object.entries(config.fields).forEach(([key,field]) => {
        const [,type,max,required] = field;
        if (type === 'image') return;
        const rule = {required};
        if (max) rule.maxlength = max;
        if (type === 'number') Object.assign(rule,{digits:true,min:0,max:4294967295});
        if (type === 'slug') rule.cmsSlug = true;
        if (type === 'code') rule.cmsCode = true;
        if (type === 'css') rule.cmsCss = true;
        if (type === 'url') rule.cmsLink = true;
        if (!['status','menu','parent','page'].includes(type)) rule.normalizer = value => $.trim(value);
        rules[key] = rule;
    });
    const validator = form.validate({
        rules,errorElement:'span',errorClass:'error invalid-feedback',
        errorPlacement:(error,element) => element.attr('name') === 'status' ? error.appendTo(element.closest('.form-group')).addClass('d-block') : error.insertAfter(element),
        highlight:element => $(element).addClass('is-invalid'),unhighlight:element => $(element).removeClass('is-invalid'),
        submitHandler:function (element) {
            if (busy || $('#cmsAction').val() === 'view') return false;
            $('#cmsError').empty();
            if (config.table === 'menu_items' && $('#cms_page_id').val() && $.trim($('#cms_url').val())) { $('#cmsError').text('Choose either a linked page or a custom URL, not both');return false; }
            const file = $('#cms_image')[0]?.files[0];
            if (file && (file.size > 22097152 || (file.type && !['image/jpeg','image/png','image/webp'].includes(file.type)))) {$('#cmsError').text('Use a JPG, PNG or WEBP image up to 22 MB');return false;}
            busy = true; $('#cmsSubmit').prop('disabled',true).text('Saving...');
            const action = $('#cmsAction').val();
            const data = new FormData(element);
            if (pageBanner) data.delete('image');
            $.ajax({url:config.endpoint,type:'POST',data,processData:false,contentType:false,dataType:'json'})
                .done(r => r.status === 'success' ? redirect(action === 'create' ? 1 : 2) : $('#cmsError').text(r.message))
                .fail(xhr => $('#cmsError').text(errorMessage(xhr))).always(() => {busy=false;$('#cmsSubmit').prop('disabled',false).text('Submit');});
            return false;
        }
    });
    modal.on('hide.bs.modal',e => {if (busy) e.preventDefault();}).on('hidden.bs.modal',() => {
        releaseImage();
        if (pageBanner) {
            discardBanner(bannerToken);
            bannerToken = ''; bannerImage = '';
            $('#cmsBannerToken').val('');
            $('#cmsUploadStatus').removeClass('text-danger text-success').empty();
        }
    });
    const exportOptions = {columns:':not(:last-child)'};
    $('#cmsList').DataTable({order:[[0,'desc']],responsive:true,autoWidth:false,columnDefs:[{targets:-1,orderable:false}],buttons:[
        {extend:'copy',exportOptions},{extend:'csvHtml5',text:'CSV',filename:config.plural,title:config.plural,exportOptions},
        {extend:'excelHtml5',text:'Excel',filename:config.plural,title:config.plural,exportOptions},
        {extend:'pdfHtml5',text:'PDF',filename:config.plural,title:config.plural,exportOptions},{extend:'print',exportOptions},'colvis'
    ]}).buttons().container().appendTo('#cmsList_wrapper .col-md-6:eq(0)');
})(jQuery);

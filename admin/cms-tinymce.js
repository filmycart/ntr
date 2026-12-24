/* Shared TinyMCE adapter for the four CMS views. Requires TinyMCE 8 assets. */
(function () {
    'use strict';
    if (window.CmsTinyMCE) return;

    const rootSelector = '[data-cms-tinymce]';
    const selector = 'textarea:not([data-no-tinymce])';
    const pending = new WeakSet();
    const managed = new Map();
    const settings = window.CMS_TINYMCE_CONFIG || {};
    let sequence = 0;
    let scheduled = false;
    let ready = false;

    function eligible(field) {
        return field instanceof HTMLTextAreaElement &&
            field.matches(selector) && !!field.closest(rootSelector);
    }

    function fields(scope = document) {
        return Array.from(scope.querySelectorAll(selector)).filter(eligible);
    }

    function editorFor(field) {
        const editor = managed.get(field);
        return editor && editor.initialized ? editor : null;
    }

    function mode(field, editor) {
        const desired = field.readOnly || field.matches(':disabled') ? 'readonly' : 'design';
        if (editor.mode.get() !== desired) editor.mode.set(desired);
    }

    // Read values written by existing Add/Edit/View code, without replacing
    // the original textarea names or request payload structure.
    function refresh(field) {
        const editor = editorFor(field);
        if (!editor) return;
        if (field.value !== editor.getContent()) {
            editor.setContent(field.value);
            editor.save();
        }
        mode(field, editor);
    }

    function sync(scope = document) {
        fields(scope).forEach(function (field) {
            const editor = editorFor(field);
            if (editor) editor.save();
        });
    }

    function init(field) {
        if (!ready || !eligible(field) || pending.has(field) || managed.has(field) ||
            !field.getClientRects().length) return;
        if (field.id && window.tinymce.get(field.id)) return;
        if (!field.id) {
            let id;
            do { id = 'cms-richtext-' + (++sequence); }
            while (document.getElementById(id));
            field.id = id;
        }
        pending.add(field);
        window.tinymce.init({
            target: field,
            license_key: settings.licenseKey || 'gpl',
            height: 300,
            menubar: false,
            promotion: false,
            branding: false,
            plugins: 'lists link table code fullscreen searchreplace wordcount',
            toolbar: 'undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link table | removeformat | code fullscreen',
            convert_urls: false,
            content_style: 'body { font-family: Arial, sans-serif; font-size: 14px; }',
            readonly: field.readOnly || field.matches(':disabled'),
            setup: function (editor) {
                editor.on('init', function () {
                    managed.set(field, editor);
                    mode(field, editor);
                    editor.save();
                });
                // Keep the real textarea current for jQuery serialize/FormData.
                editor.on('input change undo redo SetContent ExecCommand blur', function () {
                    if (editor.initialized) editor.save();
                });
                editor.on('remove', function () { managed.delete(field); });
            }
        }).catch(function (error) {
            console.error('CMS TinyMCE initialization failed:', error);
        }).finally(function () { pending.delete(field); });
    }

    function scan(scope = document) {
        managed.forEach(function (editor, field) {
            if (!field.isConnected || !eligible(field)) editor.remove();
        });
        fields(scope).forEach(function (field) {
            const editor = editorFor(field);
            if (editor) mode(field, editor);
            else init(field);
        });
    }

    function scheduleScan() {
        if (!ready || scheduled) return;
        scheduled = true;
        requestAnimationFrame(function () { scheduled = false; scan(); });
    }

    function installJQueryHooks() {
        const $ = window.jQuery;
        if (!$) return;
        // Preserve other valHooks and only bridge writes to CMS textareas.
        // Existing AJAX edit code using $(textarea).val(html) stays compatible.
        const hook = $.valHooks.textarea || {};
        const previousSet = hook.set;
        $.valHooks.textarea = Object.assign({}, hook, {
            set: function (field, value, name) {
                const previous = previousSet && previousSet.call(this, field, value, name);
                if (!eligible(field)) return previous;
                if (previous === undefined) field.value = value == null ? '' : String(value);
                refresh(field);
                return previous === undefined ? field.value : previous;
            }
        });
        $(document).on('shown.bs.modal.cmsTinyMCE', function (event) {
            fields(event.target).forEach(refresh);
            scan(event.target);
        });
    }

    // TinyMCE dialogs live outside the Bootstrap modal DOM tree.
    document.addEventListener('focusin', function (event) {
        if (event.target.closest && event.target.closest('.tox-tinymce-aux, .tox-dialog, .moxman-window, .tam-assetmanager-root')) {
            event.stopImmediatePropagation();
        }
    });
    document.addEventListener('submit', function (event) {
        if (event.target.closest(rootSelector)) sync(event.target);
    }, true);
    document.addEventListener('reset', function (event) {
        if (event.target.closest(rootSelector)) {
            setTimeout(function () { fields(event.target).forEach(refresh); }, 0);
        }
    }, true);
    document.addEventListener('change', function (event) {
        if (eligible(event.target)) refresh(event.target);
    });

    window.CmsTinyMCE = {
        sync: sync,
        refresh: function (scope = document) { fields(scope).forEach(refresh); scan(scope); },
        set: function (field, html) {
            if (typeof field === 'string') field = document.querySelector(field);
            if (!eligible(field)) return;
            field.value = html == null ? '' : String(html);
            refresh(field);
        }
    };

    function start() {
        if (!window.tinymce) return;
        ready = true;
        installJQueryHooks();
        scan();
        const observer = new MutationObserver(function (records) {
            if (records.some(function (record) {
                if (record.type === 'attributes') return eligible(record.target) || record.target.matches('fieldset');
                return Array.from(record.addedNodes).concat(Array.from(record.removedNodes)).some(function (node) {
                    return node.nodeType === 1 && (node.matches('textarea, [data-cms-tinymce]') || node.querySelector('textarea, [data-cms-tinymce]'));
                });
            })) scheduleScan();
        });
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['readonly', 'disabled'] });
    }

    function load() {
        if (window.tinymce) { start(); return; }
        const script = document.createElement('script');
        script.src = settings.src || 'plugins/tinymce/tinymce.min.js';
        script.onload = start;
        script.onerror = function () {
            console.error('TinyMCE not found at ' + script.src + '. Install the complete TinyMCE package or configure CMS_TINYMCE_CONFIG.src. Textareas remain available.');
        };
        document.head.appendChild(script);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load, { once: true });
    else load();
}());

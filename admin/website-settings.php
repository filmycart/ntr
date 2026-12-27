<?php
if(session_status()===PHP_SESSION_NONE) session_start();
if(empty($_SESSION['login_id'])) { echo 'Login required'; return; }
require_once('website-config.php');
try {
    require_once('website-settings-auth.php');
    wcRequireAdmin($conn,'view');
    $conn->set_charset('utf8mb4');
    $settings=wcLoad($conn);
    $_SESSION['website_settings_csrf'] ??= bin2hex(random_bytes(32));
} catch(Throwable $e) {
    error_log('Website settings: '.$e->getMessage());
    echo '<div class="alert alert-danger">Unable to load website settings or access denied.</div>';
    return;
}
?>
<section class="content">
  <div class="container-fluid">
    <div class="row mb-2"><div class="col-12"><h4>Website Configuration</h4><p class="text-muted">Manage global website, branding and SEO defaults.</p></div></div>
    <div class="row">
      <?php foreach(wcSchema() as $group=>$section): ?>
      <div class="col-12 col-lg-6 d-flex">
        <form class="card card-outline card-primary wc-form w-100" method="post" enctype="multipart/form-data" action="website-settings-src.php">
          <input type="hidden" name="csrf_token" value="<?=wcEscape($_SESSION['website_settings_csrf'])?>">
          <input type="hidden" name="setting_group" value="<?=wcEscape($group)?>">
          <div class="card-header d-flex align-items-center">
            <h3 class="card-title"><i class="<?=wcEscape($section['icon'])?> mr-2"></i><?=wcEscape($section['title'])?></h3>
            <?php if(isset($section['switch'])): $key=$section['switch']; ?>
            <div class="custom-control custom-switch ml-auto">
              <input type="checkbox" class="custom-control-input wc-switch" id="wc-<?=wcEscape($key)?>" data-key="<?=wcEscape($key)?>" <?=$settings[$key]==='1'?'checked':''?>>
              <label class="custom-control-label" for="wc-<?=wcEscape($key)?>" title="<?=wcEscape($section['fields'][$key][0])?>"><span class="sr-only"><?=wcEscape($section['fields'][$key][0])?></span></label>
              <input type="hidden" name="settings[<?=wcEscape($key)?>]" value="<?=$settings[$key]==='1'?'1':'0'?>">
            </div>
            <?php endif; ?>
          </div>
          <div class="card-body">
          <?php if($group==='seo'): ?><p class="text-muted small">The switch controls global indexing. Disabling it outputs noindex on pages using the frontend helper.</p><?php endif; ?>
          <?php if($group==='social_meta'): ?><p class="text-muted small">The switch enables or disables social sharing metadata.</p><?php endif; ?>
          <?php if($group==='analytics'): ?><p class="text-muted small">Enter IDs only. GA/GTM tracking scripts must be integrated separately with consent controls.</p><?php endif; ?>
          <?php foreach($section['fields'] as $key=>$field):
            [$label,$type,$max,$default,$required]=$field;
            if($type==='switch') continue;
            $id='wc-'.$key; $name='settings['.$key.']'; $value=$settings[$key];
            $htmlType=match($type){'url'=>'url','email'=>'email','phone'=>'tel',default=>'text'};
          ?>
          <div class="form-group row">
            <label class="col-sm-4 col-form-label" for="<?=wcEscape($id)?>"><?=wcEscape($label)?><?=$required?' *':''?></label>
            <div class="col-sm-8">
            <?php if($type==='image_upload'): ?>
              <?php $isLogo = wcIsBrandingLogo($key); $hasImage = wcAssetUrl((string)$value); ?>
              <div class="wc-image-field" data-key="<?=wcEscape($key)?>" data-image-type="<?=$isLogo?'logo':'favicon'?>">
                <img class="wc-image-preview img-thumbnail mb-2"
                     <?php if($hasImage): ?>src="<?=wcEscape($value)?>"<?php endif; ?>
                     alt="<?=wcEscape($label)?> preview"
                     style="max-width: <?= $isLogo ? '180px' : '48px' ?>; max-height: 90px; object-fit: contain;"
                     <?=$hasImage?'':'hidden'?>>
                <div class="custom-file">
                  <input type="file" class="custom-file-input wc-image-upload"
                         id="<?=wcEscape($id)?>" name="<?=wcEscape($key)?>"
                         accept="<?=$isLogo?'.png,.jpg,.jpeg,.webp':'.png,.ico'?>"
                         data-max-bytes="<?=$isLogo?2097152:524288?>">
                  <label class="custom-file-label text-truncate" for="<?=wcEscape($id)?>">Choose file</label>
                </div>
                <small class="form-text text-muted">
                  <?=$isLogo?'PNG, JPG or WebP. Max 2 MB.':'PNG or ICO. Max 512 KB. Recommended: 32 × 32 px.'?>
                  Select a file and click Save to upload.
                </small>
              </div>
            <?php elseif($type==='fa_class'): ?>
              <?php $validIcon = wcValidFaClass((string)$value) && wcLength((string)$value) <= $max; ?>
              <div class="input-group wc-fa-field">
                <div class="input-group-prepend">
                  <span class="input-group-text" style="min-width: 42px; justify-content: center;">
                    <i class="wc-fa-preview<?=$validIcon?' '.wcEscape($value):''?>" aria-hidden="true" <?=$validIcon?'':'hidden'?>></i>
                  </span>
                </div>
                <input class="form-control wc-fa-class" type="text"
                       id="<?=wcEscape($id)?>" name="<?=wcEscape($name)?>"
                       maxlength="<?=$max?>" value="<?=wcEscape($value)?>"
                       placeholder="<?=wcEscape($default)?>" <?=$required?'required':''?>>
              </div>
              <small class="form-text text-muted">Example: <?=wcEscape($default)?>. Use classes supported by your Font Awesome version.</small>
            <?php elseif($type==='textarea'): ?>
              <textarea class="form-control" id="<?=wcEscape($id)?>" name="<?=wcEscape($name)?>" maxlength="<?=$max?>" rows="3" <?=$required?'required':''?>><?=wcEscape($value)?></textarea>
            <?php elseif($type==='card'): ?>
              <select class="form-control" id="<?=wcEscape($id)?>" name="<?=wcEscape($name)?>" required>
                <?php foreach(['summary'=>'Summary','summary_large_image'=>'Summary with Large Image'] as $v=>$labelOption): ?>
                <option value="<?=wcEscape($v)?>" <?=$v===$value?'selected':''?>><?=wcEscape($labelOption)?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input class="form-control" type="<?=$htmlType?>" id="<?=wcEscape($id)?>" name="<?=wcEscape($name)?>" maxlength="<?=$max?>" value="<?=wcEscape($value)?>" <?=$required?'required':''?>>
            <?php endif; ?>
            <?php if($key==='meta_title'||$key==='meta_description'): ?><small class="text-muted">Page-specific SEO can override this default.</small><?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
          <div class="wc-feedback" role="status" aria-live="polite"></div>
          </div>
          <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Save</button></div>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<script>
(function initWebsiteSettings() {
    function init() {
        document.querySelectorAll('.wc-form').forEach(function(form) {
            if (form.dataset.ready) return;
            form.dataset.ready = '1';
            form.querySelectorAll('.wc-switch').forEach(function(toggle) {
                toggle.addEventListener('change', function() {
                    form.elements.namedItem('settings[' + toggle.dataset.key + ']').value = toggle.checked ? '1' : '0';
                });
            });
            form.querySelectorAll('.wc-fa-field').forEach(function(field) {
                const input = field.querySelector('.wc-fa-class');
                const preview = field.querySelector('.wc-fa-preview');
                const allowed = /^(?:fa|fab|fas|far|fal|fad|fat|fa-brands|fa-solid|fa-regular|fa-light|fa-thin|fa-duotone) fa-[a-z0-9]+(?:-[a-z0-9]+)*$/;

                function updateIcon() {
                    const value = input.value.trim();
                    const valid = value.length <= input.maxLength && allowed.test(value);
                    input.setCustomValidity(value === '' || valid ? '' :
                        'Enter a Font Awesome style and icon class, e.g. fab fa-facebook-f.');
                    preview.className = 'wc-fa-preview' + (valid ? ' ' + value : '');
                    preview.hidden = !valid;
                }

                input.addEventListener('input', updateIcon);
                updateIcon();
            });
            const imageFields = Array.from(form.querySelectorAll('.wc-image-field')).map(function(field) {
                const input = field.querySelector('.wc-image-upload');
                const preview = field.querySelector('.wc-image-preview');
                const label = field.querySelector('.custom-file-label');
                let savedUrl = preview.getAttribute('src') || '';
                let objectUrl = '';

                function showPreview(url) {
                    if (url) preview.setAttribute('src', url);
                    else preview.removeAttribute('src');
                    preview.hidden = !url;
                }
                function clearObjectUrl() {
                    if (objectUrl) URL.revokeObjectURL(objectUrl);
                    objectUrl = '';
                }
                input.addEventListener('change', function() {
                    clearObjectUrl();
                    input.setCustomValidity('');
                    const file = input.files[0];
                    label.textContent = file ? file.name : 'Choose file';
                    if (!file) { showPreview(savedUrl); return; }
                    const allowed = field.dataset.imageType === 'logo'
                        ? /\.(png|jpe?g|webp)$/i : /\.(png|ico)$/i;
                    if (!allowed.test(file.name) || file.size > Number(input.dataset.maxBytes) || file.size === 0) {
                        input.setCustomValidity('Select a supported image within the file size limit.');
                        showPreview(savedUrl);
                        input.reportValidity();
                        return;
                    }
                    objectUrl = URL.createObjectURL(file);
                    showPreview(objectUrl);
                });
                return {
                    input: input,
                    key: field.dataset.key,
                    saved: function(url) {
                        savedUrl = url;
                        clearObjectUrl();
                        input.value = '';
                        input.setCustomValidity('');
                        label.textContent = 'Choose file';
                        showPreview(savedUrl);
                    }
                };
            });
            form.addEventListener('submit', async function(e) {
                e.preventDefault();
                if (!form.reportValidity()) return;
                const btn = form.querySelector('button[type=submit]');
                const feedback = form.querySelector('.wc-feedback');
                if (btn.disabled) return;
                const payload = new FormData(form);
                btn.disabled = true;
                imageFields.forEach(function(field) { field.input.disabled = true; });
                feedback.className = 'wc-feedback text-muted';
                feedback.textContent = 'Saving…';
                try {
                    const response = await fetch(form.action, {method:'POST',body:payload,credentials:'same-origin',headers:{'Accept':'application/json'}});
                    const result = await response.json();
                    const ok = response.ok && result.status === 'success';
                    feedback.className = 'wc-feedback alert ' + (ok ? 'alert-success' : 'alert-danger');
                    feedback.textContent = result.message || (ok ? 'Saved.' : 'Unable to save.');
                    if (ok && result.data) {
                        imageFields.forEach(function(field) {
                            if (Object.prototype.hasOwnProperty.call(result.data, field.key)) {
                                field.saved(result.data[field.key]);
                            }
                        });
                    }
                } catch (error) {
                    feedback.className = 'wc-feedback alert alert-danger';
                    feedback.textContent = 'Request failed. Please reload or try again.';
                } finally {
                    btn.disabled = false;
                    imageFields.forEach(function(field) { field.input.disabled = false; });
                }
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>

(function () {
  'use strict';
  var dialog = document.getElementById('nt-location-dialog');
  var pinInput = document.getElementById('nt-pin');
  var label = document.querySelector('[data-nt-pin-label]');
  var pin = '';
  try { pin = localStorage.getItem('nt_delivery_pin') || ''; } catch (_) {}
  if (!/^[1-9][0-9]{5}$/.test(pin)) pin = '';
  if (label && pin) label.textContent = 'PIN ' + pin;
  if (dialog && pinInput) {
    document.querySelectorAll('[data-nt-location]').forEach(function (button) {
      button.addEventListener('click', function () {
        pinInput.value = pin;
        if (dialog.showModal) dialog.showModal();
        else { dialog.setAttribute('open', ''); pinInput.focus(); }
      });
    });
    function close() { if (dialog.close) dialog.close(); else dialog.removeAttribute('open'); }
    dialog.querySelector('[data-nt-close]').addEventListener('click', close);
    dialog.addEventListener('click', function (event) { if (event.target === dialog) close(); });
    document.getElementById('nt-location-form').addEventListener('submit', function (event) {
      event.preventDefault();
      if (!/^[1-9][0-9]{5}$/.test(pinInput.value)) return;
      pin = pinInput.value;
      try { localStorage.setItem('nt_delivery_pin', pin); } catch (_) {}
      if (label) label.textContent = 'PIN ' + pin;
      close();
    });
  }
  var checkoutPin = document.querySelector('form input[name="postal_code"]');
  if (checkoutPin && !checkoutPin.value && pin) checkoutPin.value = pin;
  document.querySelectorAll('.nt-category-menu').forEach(function (menu) {
    document.addEventListener('click', function (event) { if (!menu.contains(event.target)) menu.open = false; });
    menu.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); }
    });
  });
  document.querySelectorAll('[data-nt-carousel]').forEach(function (root) {
    var slides = Array.from(root.querySelectorAll('.nt-hero-slide'));
    if (slides.length < 2) return;
    var dots = root.querySelector('[data-nt-dots]');
    var pause = root.querySelector('[data-nt-pause]');
    var motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    var paused = motion.matches, hover = false, focus = false, index = 0, timer, startX;
    var buttons = slides.map(function (_, i) {
      var button = document.createElement('button');
      button.type = 'button';
      button.setAttribute('aria-label', 'Promotion ' + (i + 1));
      button.addEventListener('click', function () { show(i); });
      dots.appendChild(button);
      return button;
    });
    function schedule() {
      clearTimeout(timer);
      if (!paused && !hover && !focus && !document.hidden) timer = setTimeout(function () { show(index + 1); }, 6000);
    }
    function show(i) {
      index = (i + slides.length) % slides.length;
      slides.forEach(function (slide, n) { slide.hidden = n !== index; });
      buttons.forEach(function (button, n) {
        if (n === index) button.setAttribute('aria-current', 'true');
        else button.removeAttribute('aria-current');
      });
      pause.textContent = paused ? '▶' : 'Ⅱ';
      pause.setAttribute('aria-label', paused ? 'Play promotions' : 'Pause promotions');
      schedule();
    }
    root.querySelector('[data-nt-prev]').addEventListener('click', function () { show(index - 1); });
    root.querySelector('[data-nt-next]').addEventListener('click', function () { show(index + 1); });
    pause.addEventListener('click', function () { paused = !paused; show(index); });
    root.addEventListener('mouseenter', function () { hover = true; schedule(); });
    root.addEventListener('mouseleave', function () { hover = false; schedule(); });
    root.addEventListener('focusin', function () { focus = true; schedule(); });
    root.addEventListener('focusout', function (event) { focus = root.contains(event.relatedTarget); schedule(); });
    root.addEventListener('touchstart', function (event) { startX = event.changedTouches[0].screenX; }, { passive: true });
    root.addEventListener('touchend', function (event) {
      var delta = event.changedTouches[0].screenX - startX;
      if (Math.abs(delta) > 45) show(index + (delta < 0 ? 1 : -1));
    }, { passive: true });
    document.addEventListener('visibilitychange', schedule);
    motion.addEventListener('change', function () { if (motion.matches) paused = true; show(index); });
    show(0);
  });
})();

(function () {
  'use strict';
  var mainImage = document.getElementById('nt-main-image');
  document.querySelectorAll('[data-nt-image]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!mainImage) return;
      mainImage.src = button.getAttribute('data-nt-image');
      document.querySelectorAll('[data-nt-image]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === button)); });
    });
  });
  document.querySelectorAll('[data-nt-variant-form]').forEach(function (form) {
    var variant = form.querySelector('[data-nt-variant]');
    var qty = form.querySelector('[data-nt-quantity]');
    function update() {
      var selected = variant.options[variant.selectedIndex];
      var stock = selected ? Number(selected.getAttribute('data-stock')) : 0;
      qty.max = String(stock > 0 ? Math.min(stock, 9999) : 9999);
      if (Number(qty.value) > Number(qty.max)) qty.value = qty.max;
    }
    variant.addEventListener('change', update);
    update();
  });
})();

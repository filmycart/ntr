(function () {
    'use strict';

    var menu = document.getElementById('storefront-mobile-nav');
    var toggle = document.querySelector('.btn-show-menu-mobile');
    var mobile = window.matchMedia('(max-width: 991px)');

    function closeMenu(restoreFocus) {
        if (!menu || !toggle) return;
        menu.hidden = true;
        toggle.classList.remove('is-active');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Open menu');
        menu.querySelectorAll('details[open]').forEach(function (item) { item.open = false; });
        if (restoreFocus && mobile.matches) toggle.focus();
    }

    if (menu && toggle) {
        toggle.addEventListener('click', function () {
            if (!menu.hidden) {
                closeMenu(false);
                return;
            }
            menu.hidden = false;
            toggle.classList.add('is-active');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-label', 'Close menu');
        });
        document.addEventListener('click', function (event) {
            if (!menu.hidden && !menu.contains(event.target) && !toggle.contains(event.target)) closeMenu(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !menu.hidden) closeMenu(true);
        });
        window.addEventListener('resize', function () {
            if (!mobile.matches) closeMenu(false);
        });
    }

    // Desktop CMS submenus also support clicking and keyboard activation.
    document.querySelectorAll('.menu-desktop .menu-toggle').forEach(function (button) {
        var submenu = button.nextElementSibling;
        if (!submenu) return;
        function setOpen(open) {
            submenu.classList.toggle('show', open);
            button.setAttribute('aria-expanded', String(open));
        }
        button.addEventListener('click', function () { setOpen(!submenu.classList.contains('show')); });
        document.addEventListener('click', function (event) {
            if (!button.parentElement.contains(event.target)) setOpen(false);
        });
        button.parentElement.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && submenu.classList.contains('show')) {
                setOpen(false);
                button.focus();
                event.stopPropagation();
            }
        });
    });

    var search = document.querySelector('.modal-search-header');
    var lastSearchTrigger = null;
    document.querySelectorAll('.js-show-modal-search').forEach(function (button) {
        button.addEventListener('click', function () {
            lastSearchTrigger = button;
            closeMenu(false);
            if (search) {
                search.classList.add('show-modal-search');
                var input = search.querySelector('input');
                if (input) input.focus();
            }
        });
    });
    function closeSearch() {
        if (!search) return;
        search.classList.remove('show-modal-search');
        if (lastSearchTrigger) lastSearchTrigger.focus();
    }
    if (search) {
        search.querySelectorAll('.js-hide-modal-search').forEach(function (button) {
            button.addEventListener('click', closeSearch);
        });
        search.addEventListener('click', function (event) {
            if (event.target === search || event.target.closest('.btn-hide-modal-search')) closeSearch();
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            if (search && search.classList.contains('show-modal-search')) closeSearch();
            var cart = document.querySelector('.js-panel-cart.show-header-cart');
            if (cart) cart.classList.remove('show-header-cart');
        }
    });
    document.querySelectorAll('.js-show-cart').forEach(function (button) {
        button.addEventListener('click', function () { closeMenu(false); });
    });
})();

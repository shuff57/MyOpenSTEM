// The header Menu is a <details>; also close it on a click elsewhere or on Escape, as people expect of a menu.
(function () {
    var menu = document.querySelector('details.stem-menu');
    if (!menu) {
        return;
    }
    document.addEventListener('click', function (event) {
        if (menu.open && !menu.contains(event.target)) {
            menu.open = false;
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
})();

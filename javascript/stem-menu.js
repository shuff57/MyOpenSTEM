// The header Menu and a class page's "Class tools" are <details>; also close them on a click elsewhere or on
// Escape, as people expect of a menu.
(function () {
    var menus = Array.from(document.querySelectorAll('details.stem-menu, details.stem-class-tools'));
    // While a dialog opened from the Menu is up, leave the Menu open so closing the dialog returns focus into it.
    function dialogUp() {
        return document.querySelector('dialog[open]') !== null;
    }
    document.addEventListener('click', function (event) {
        menus.forEach(function (menu) {
            if (menu.open && !menu.contains(event.target) && !dialogUp() && !event.target.closest('dialog')) {
                menu.open = false;
            }
        });
    });
    document.addEventListener('keydown', function (event) {
        menus.forEach(function (menu) {
            if (event.key === 'Escape' && menu.open && !dialogUp()) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });
})();

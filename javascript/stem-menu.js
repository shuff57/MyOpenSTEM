// The header Menu is a <details>; also close it on a click elsewhere or on Escape, as people expect of a menu.
(function () {
    var menu = document.querySelector('details.stem-menu');
    if (!menu) {
        return;
    }
    // While a dialog opened from the Menu is up, leave the Menu open so closing the dialog returns focus into it.
    function dialogUp() {
        return document.querySelector('dialog[open]') !== null;
    }
    document.addEventListener('click', function (event) {
        if (menu.open && !menu.contains(event.target) && !dialogUp() && !event.target.closest('dialog')) {
            menu.open = false;
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && menu.open && !dialogUp()) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
})();

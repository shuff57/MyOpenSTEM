// The header Menu and a page's own menus ("Class tools", "Add", "More") are <details>; also close them on a click
// elsewhere or on Escape, as people expect of a menu.
(function () {
    // looked up each time: a folder opened later on the page brings an "Add" menu of its own
    function openMenus() {
        return Array.from(document.querySelectorAll('details.stem-menu-button:not(.stem-onboarding)[open]'));
    }
    // While a dialog opened from the Menu is up, leave the Menu open so closing the dialog returns focus into it.
    function dialogUp() {
        return document.querySelector('dialog[open]') !== null;
    }
    document.addEventListener('click', function (event) {
        openMenus().forEach(function (menu) {
            if (!menu.contains(event.target) && !dialogUp() && !event.target.closest('dialog')) {
                menu.open = false;
            }
        });
    });
    document.addEventListener('keydown', function (event) {
        openMenus().forEach(function (menu) {
            if (event.key === 'Escape' && !dialogUp()) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });
})();

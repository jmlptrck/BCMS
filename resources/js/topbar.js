const navigation = document.querySelector('#topbar-navigation');
const activeLink = navigation?.querySelector('[aria-current]');
const accountMenus = document.querySelectorAll('#app-topbar .account-switch-menu, #app-topbar .settings-menu:not([data-notification-menu])');

if (activeLink) {
    function revealActiveLink() {
        const rail = navigation.getBoundingClientRect();
        const tab = activeLink.getBoundingClientRect();

        if (tab.right > rail.right) {
            navigation.scrollLeft += tab.right - rail.right + 4;
        } else if (tab.left < rail.left) {
            navigation.scrollLeft += tab.left - rail.left - 4;
        }
    }

    revealActiveLink();
    document.fonts.ready.then(revealActiveLink);
    window.addEventListener('resize', revealActiveLink);
}

accountMenus.forEach((menu) => {
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) {
            menu.open = false;
        }
    });

    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            event.preventDefault();
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
});

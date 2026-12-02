const menu = document.querySelector('.admin-menu-toggle');

if (menu) {
    const sidebar = document.getElementById(menu.getAttribute('aria-controls'));

    menu.addEventListener('click', () => {
        menu.setAttribute('aria-expanded', String(menu.getAttribute('aria-expanded') !== 'true'));
    });

    sidebar.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
            menu.setAttribute('aria-expanded', 'false');
            menu.focus();
        }
    });
}

// Menu button on small screens (public and panel). The menu names its own "open" class in data-open-class.
const button = document.querySelector('[data-nav-toggle]');
const menu = document.querySelector('[data-nav-menu]');

if (button && menu) {
    const isOpen = () => button.getAttribute('aria-expanded') === 'true';
    const setOpen = (open) => {
        menu.classList.toggle(menu.dataset.openClass, open);
        button.setAttribute('aria-expanded', String(open));
    };

    button.addEventListener('click', () => setOpen(!isOpen()));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            setOpen(false);
            button.focus();
        }
    });
}

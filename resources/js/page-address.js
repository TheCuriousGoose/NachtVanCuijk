const title = document.querySelector('[data-address-title]');
const address = document.querySelector('[data-address]');

const slug = (text) => text
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+/, '')
    .slice(0, 76)
    .replace(/-+$/, '');

if (title && address) {
    let own = address.value !== '' && address.value !== slug(title.value);

    address.addEventListener('input', () => {
        own = address.value !== '';
    });
    title.addEventListener('input', () => {
        if (!own) {
            address.value = slug(title.value);
        }
    });
}

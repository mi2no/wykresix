(() => {
    document.querySelectorAll('[data-category-card]').forEach((card) => {
        const view = card.querySelector('[data-category-view]');
        const form = card.querySelector('[data-category-edit]');
        card.querySelector('[data-edit-category]')?.addEventListener('click', () => { view.hidden = true; form.hidden = false; form.querySelector('input[name="name"]').focus(); });
        card.querySelector('[data-cancel-edit]')?.addEventListener('click', () => { form.hidden = true; view.hidden = false; });
    });
    const form = document.querySelector('#category-create-form');
    const toggle = document.querySelector('[data-toggle-create]');
    toggle?.addEventListener('click', () => { form.hidden = !form.hidden; toggle.setAttribute('aria-expanded', String(!form.hidden)); if (!form.hidden) form.querySelector('input[name="name"]').focus(); });
    document.querySelector('[data-cancel-create]')?.addEventListener('click', () => { form.hidden = true; toggle.setAttribute('aria-expanded', 'false'); });
})();

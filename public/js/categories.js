(() => {
    document.querySelectorAll('[data-category-card]').forEach((card) => {
        const view = card.querySelector('[data-category-view]');
        const form = card.querySelector('[data-category-edit]');
        card.querySelector('[data-edit-category]')?.addEventListener('click', () => { view.hidden = true; form.hidden = false; form.querySelector('input[name="name"]').focus(); });
        card.querySelector('[data-cancel-edit]')?.addEventListener('click', () => { form.hidden = true; view.hidden = false; });
    });
})();

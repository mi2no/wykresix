(() => {
    const toggle = (id, editing) => {
        const view = document.querySelector(`[data-measurement-view="${id}"]`);
        const edit = document.querySelector(`[data-measurement-edit="${id}"]`);
        if (!view || !edit) return;
        view.hidden = editing;
        edit.hidden = !editing;
        if (editing) edit.querySelector('input[name="value"]')?.focus();
    };

    document.querySelectorAll('[data-edit-measurement]').forEach((button) => {
        button.addEventListener('click', () => toggle(button.dataset.editMeasurement, true));
    });
    document.querySelectorAll('[data-cancel-measurement]').forEach((button) => {
        button.addEventListener('click', () => toggle(button.dataset.cancelMeasurement, false));
    });
})();

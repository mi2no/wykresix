(() => {
    const key = 'wykresix_cookie_consent_v2';
    const panel = document.querySelector('[data-cookie-panel]');
    if (!panel) return;
    const optional = [...panel.querySelectorAll('[data-consent]')];
    const read = () => { try { return JSON.parse(localStorage.getItem(key)); } catch (_) { return null; } };
    const save = (choices) => { try { localStorage.setItem(key, JSON.stringify({ necessary: true, ...choices, savedAt: new Date().toISOString() })); } catch (_) {} panel.hidden = true; };
    const current = read();
    if (!current) panel.hidden = false;
    optional.forEach((input) => { input.checked = Boolean(current?.[input.dataset.consent]); });
    panel.querySelector('[data-cookie-action="accept"]').addEventListener('click', () => save({ preferences: true, analytics: true, marketing: true }));
    panel.querySelector('[data-cookie-action="reject"]').addEventListener('click', () => save({ preferences: false, analytics: false, marketing: false }));
    panel.querySelector('[data-cookie-action="selected"]').addEventListener('click', () => save(Object.fromEntries(optional.map((input) => [input.dataset.consent, input.checked]))));
    document.querySelector('[data-cookie-settings]')?.addEventListener('click', () => { panel.hidden = false; });
})();

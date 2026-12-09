/*
 * Small behaviour for every page. In a file (not onclick="…") because the
 * Content-Security-Policy blocks inline event handlers.
 */
document.addEventListener('click', (event) => {
    // × on the status toast
    const close = event.target.closest('[data-toast-close]');
    if (close) close.closest('.toast').remove();

    // "Deelbare link": copy the link to the clipboard; the link itself opens it in a new tab
    const share = event.target.closest('[data-copy-link]');
    if (share && navigator.clipboard) navigator.clipboard.writeText(share.href).catch(() => {});
});

document.addEventListener('change', (event) => {
    // Checkboxes that save straight away (attendance on the registrations overview)
    const input = event.target.closest('[data-autosubmit]');
    if (input) input.form.requestSubmit();
});

// Long explanations under a field ([data-info]) sit behind an (i) button next to the label, so the
// form stays compact. Without JavaScript they are simply shown. A hidden hint still describes
// its field for screen readers (aria-describedby).
document.querySelectorAll('[data-info]').forEach((hint, index) => {
    const label = hint.closest('.field')?.querySelector(':scope > label, :scope > .label');
    if (! label) return;

    hint.id ||= 'info-' + index;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'info-toggle';
    button.dataset.infoToggle = '';
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', hint.id);
    button.setAttribute('aria-label', 'Meer uitleg');
    button.title = 'Meer uitleg';
    button.textContent = 'i';
    // Label and (i) in one row: the button stays next to the text, also when the label wraps.
    const row = document.createElement('div');
    row.className = 'label-row';
    label.before(row);
    row.append(label, button);
    hint.hidden = true;
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-info-toggle]');
    if (! button) return;
    const hint = document.getElementById(button.getAttribute('aria-controls'));
    const open = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', String(open));
    if (hint) hint.hidden = ! open;
});

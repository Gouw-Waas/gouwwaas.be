/*
 * Small behaviour for every page. In a file (not onclick="…") because the
 * Content-Security-Policy blocks inline event handlers.
 */
document.addEventListener('click', (event) => {
    // × on the status toast
    const close = event.target.closest('[data-toast-close]');
    if (close) close.closest('.toast').remove();

    // "Kopiëren" next to a link to share (data-copy = selector of the field to copy)
    const copy = event.target.closest('[data-copy]');
    if (copy) {
        const field = document.querySelector(copy.dataset.copy);
        const done = () => {
            const label = copy.textContent;
            copy.textContent = copy.dataset.copiedLabel || label;
            setTimeout(() => { copy.textContent = label; }, 2000);
        };
        if (navigator.clipboard) {
            navigator.clipboard.writeText(field.value).then(done, () => field.select());
        } else {
            field.select();
        }
    }
});

document.addEventListener('focusin', (event) => {
    // Read-only link fields: select everything, ready to copy by hand
    if (event.target.matches('[data-select-on-focus]')) event.target.select();
});

document.addEventListener('change', (event) => {
    // Checkboxes that save straight away (attendance on the registrations overview)
    const input = event.target.closest('[data-autosubmit]');
    if (input) input.form.requestSubmit();
});

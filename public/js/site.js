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

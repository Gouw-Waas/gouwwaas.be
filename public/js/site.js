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

// Long explanations of a field ([data-info]) open in a small balloon above an (i) next to the
// label: on hover, on keyboard focus or by tapping. The balloon floats over the page, so the form
// layout never moves. Without JavaScript the explanation is simply shown under the field. The
// explanation keeps its id, so it still describes the field for screen readers (aria-describedby).
document.querySelectorAll('[data-info]').forEach((hint, index) => {
    const label = hint.closest('.field')?.querySelector(':scope > label, :scope > .label');
    if (! label) return;

    const id = hint.id || 'info-' + index;
    const info = document.createElement('span');
    info.className = 'info';
    info.innerHTML = '<button type="button" class="info-toggle" aria-expanded="false" aria-label="Meer uitleg">i</button>'
        + '<span class="info-pop" role="tooltip" hidden></span>';
    const pop = info.querySelector('.info-pop');
    pop.id = id;
    pop.innerHTML = hint.innerHTML;
    info.querySelector('button').setAttribute('aria-controls', id);
    hint.remove();

    // Label and (i) in one block: the (i) follows the last word, also when the label wraps.
    const row = document.createElement('div');
    row.className = 'label-row';
    label.before(row);
    row.append(label, info);
});

const setInfo = (info, open) => {
    const button = info.querySelector('.info-toggle');
    const pop = info.querySelector('.info-pop');
    button.setAttribute('aria-expanded', String(open));
    pop.hidden = ! open;
    if (open) {
        // Open towards the side with room, so the balloon stays on screen.
        info.classList.toggle('info-left', button.getBoundingClientRect().left > window.innerWidth / 2);
    }
};

const closeInfos = (except) => document.querySelectorAll('.info-toggle[aria-expanded="true"]').forEach((button) => {
    if (button.closest('.info') !== except) setInfo(button.closest('.info'), false);
});

document.addEventListener('click', (event) => {
    const info = event.target.closest('.info');
    closeInfos(info);
    if (info && event.target.closest('.info-toggle')) {
        // A mouse already opened it by hovering: a click keeps it open. A tap or Enter toggles.
        const open = event.pointerType === 'mouse' || info.querySelector('.info-toggle').getAttribute('aria-expanded') !== 'true';
        setInfo(info, open);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeInfos(null);
});

// Hover (mouse) and focus (keyboard) show the balloon too; leaving closes it again.
for (const [type, open] of [['pointerover', true], ['pointerout', false], ['focusin', true], ['focusout', false]]) {
    document.addEventListener(type, (event) => {
        if (type.startsWith('pointer') && event.pointerType !== 'mouse') return;
        // Focus only counts from the keyboard: a tap focuses the button too, and toggles by itself.
        if (type === 'focusin' && ! event.target.matches(':focus-visible')) return;
        const info = event.target.closest?.('.info');
        if (! info || (event.relatedTarget && info.contains(event.relatedTarget))) return;
        if (open) closeInfos(info);
        setInfo(info, open);
    });
}

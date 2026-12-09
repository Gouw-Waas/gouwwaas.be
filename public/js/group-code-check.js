/*
 * Organisatie → Gebruikers & teams, the account form: warns when the group number is not one of
 * the codes the website knows (the organisation, a district or a group: the datalist). Only a
 * warning: a team for a group outside the gouw is allowed.
 */
(() => {
    const input = document.querySelector('[data-group-code]');
    const warning = document.querySelector('[data-group-code-warning]');
    const list = input && document.getElementById(input.getAttribute('list'));

    if (! input || ! warning || ! list) {
        return;
    }

    const known = new Set(Array.from(list.options, (option) => option.value.toUpperCase()));

    const update = () => {
        const code = input.value.trim().toUpperCase();
        warning.hidden = code.length !== 6 || known.has(code);
    };

    input.addEventListener('input', update);
    update();
})();

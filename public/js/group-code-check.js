/*
 * Organisatie → Gebruikers & teams, the account form, the group number field:
 * - Suggests the codes the website knows (the organisation, a district or a group: the datalist)
 *   in a list below the field, at most 10, matching the typed text in the code or the name.
 *   Arrow keys move through the list, Enter picks, Escape closes. Without JavaScript the
 *   browser's own datalist does this.
 * - Warns when the group number is not one of those codes. Only a warning: a team for a group
 *   outside the gouw is allowed.
 */
(() => {
    const MAX_SUGGESTIONS = 10;

    const input = document.querySelector('[data-group-code]');
    const warning = document.querySelector('[data-group-code-warning]');
    const datalist = input && document.getElementById(input.getAttribute('list'));

    if (! input || ! warning || ! datalist) {
        return;
    }

    const options = Array.from(datalist.options, (option) => ({
        code: option.value.toUpperCase(),
        label: option.textContent.trim(),
    }));
    const known = new Set(options.map((option) => option.code));

    const update = () => {
        const code = input.value.trim().toUpperCase();
        warning.hidden = code.length !== 6 || known.has(code);
    };

    // Our own list replaces the browser's datalist popup.
    input.removeAttribute('list');

    const wrapper = document.createElement('div');
    wrapper.className = 'suggest';
    input.before(wrapper);
    wrapper.append(input);

    const list = document.createElement('ul');
    list.className = 'suggest-list';
    list.id = 'group-code-suggestions';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    wrapper.append(list);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    let shown = [];
    let active = -1;

    const close = () => {
        list.hidden = true;
        active = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    };

    const highlight = (index) => {
        active = index;
        list.querySelectorAll('[role="option"]').forEach((item, i) => {
            item.setAttribute('aria-selected', i === active ? 'true' : 'false');
            if (i === active) {
                input.setAttribute('aria-activedescendant', item.id);
                item.scrollIntoView({ block: 'nearest' });
            }
        });
    };

    const pick = (option) => {
        input.value = option.code;
        close();
        update();
    };

    const open = () => {
        const typed = input.value.trim().toLowerCase();
        shown = options
            .filter((option) => typed === '' || option.code.toLowerCase().includes(typed) || option.label.toLowerCase().includes(typed))
            .slice(0, MAX_SUGGESTIONS);

        // Nothing to suggest, or the field already holds exactly the one match.
        if (shown.length === 0 || (shown.length === 1 && shown[0].code === input.value.trim().toUpperCase())) {
            close();
            return;
        }

        list.replaceChildren(...shown.map((option, i) => {
            const item = document.createElement('li');
            item.id = `group-code-suggestion-${i}`;
            item.className = 'suggest-option';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');

            const label = document.createElement('span');
            label.textContent = option.label;
            const code = document.createElement('span');
            code.className = 'suggest-code';
            code.textContent = option.code;
            item.append(label, code);

            // mousedown, not click: picking happens before the field loses focus and closes the list.
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                pick(option);
            });

            return item;
        }));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
        input.removeAttribute('aria-activedescendant');
    };

    input.addEventListener('input', () => {
        update();
        open();
    });
    input.addEventListener('focus', open);
    input.addEventListener('blur', close);

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) {
                open();
            }
            if (shown.length > 0 && ! list.hidden) {
                const step = event.key === 'ArrowDown' ? 1 : -1;
                highlight((active + step + shown.length) % shown.length);
            }
        } else if (event.key === 'Enter' && ! list.hidden && active >= 0) {
            event.preventDefault();
            pick(shown[active]);
        } else if (event.key === 'Escape' && ! list.hidden) {
            event.preventDefault();
            close();
        }
    });

    update();
})();

/*
 * Chip input for text fields with [data-chip-input] (the function names of a team).
 *
 * Without JavaScript the field is a plain text input with names separated by commas. With it,
 * the field becomes a hidden input and every name is a chip with a remove button:
 * - Enter or a comma turns what was typed into a chip; a name may contain spaces
 *   ("Vrijwillig groepsadministrator"). A name that differs only in case or spacing from an
 *   existing chip is not added twice.
 * - Backspace in the empty text box removes the last chip.
 * - Whatever is still typed when leaving the box or submitting the form becomes a chip too.
 * The hidden input always holds the names, one per line, which is what the server reads.
 */
(() => {
    const tidy = (name) => name.replace(/\s+/g, ' ').trim();
    const key = (name) => tidy(name).toLowerCase();

    document.querySelectorAll('input[data-chip-input]').forEach((source) => {
        const unique = [];
        const add = (text) => {
            for (const name of text.split(/[\r\n,]+/).map(tidy).filter(Boolean)) {
                if (! unique.some((existing) => key(existing) === key(name))) {
                    unique.push(name);
                }
            }
        };
        add(source.value);

        const wrapper = document.createElement('div');
        wrapper.className = 'chip-input';
        if (source.getAttribute('aria-invalid') === 'true') {
            wrapper.classList.add('is-invalid');
        }

        const list = document.createElement('ul');
        list.className = 'chip-list';
        list.setAttribute('aria-live', 'polite');

        // The visible text box takes over the field's id, so its <label for> keeps working.
        const typing = document.createElement('input');
        typing.type = 'text';
        typing.id = source.id;
        typing.autocomplete = 'off';
        typing.spellcheck = false;
        typing.className = 'chip-typing';
        for (const attribute of ['aria-describedby', 'aria-invalid']) {
            if (source.hasAttribute(attribute)) {
                typing.setAttribute(attribute, source.getAttribute(attribute));
            }
        }

        source.removeAttribute('id');
        source.type = 'hidden';
        source.after(wrapper);
        wrapper.append(list, typing);

        const sync = () => {
            source.value = unique.join('\n');
        };

        const render = () => {
            list.replaceChildren(...unique.map((name) => {
                const chip = document.createElement('li');
                chip.className = 'chip';

                const label = document.createElement('span');
                label.textContent = name;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'chip-remove';
                remove.setAttribute('aria-label', `${name} verwijderen`);
                remove.textContent = '×';
                remove.addEventListener('click', () => {
                    unique.splice(unique.indexOf(name), 1);
                    render();
                    typing.focus();
                });

                chip.append(label, remove);

                return chip;
            }));
            sync();
        };

        const commit = () => {
            add(typing.value);
            typing.value = '';
            render();
        };

        typing.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                commit();
            } else if (event.key === 'Backspace' && typing.value === '' && unique.length > 0) {
                unique.pop();
                render();
            }
        });

        // Pasting "Groepsleiding, Districtscommissaris" (or one per line) gives two chips.
        typing.addEventListener('input', () => {
            if (/[\r\n,]/.test(typing.value)) {
                commit();
            }
        });

        typing.addEventListener('blur', commit);
        source.form?.addEventListener('submit', commit);

        // Clicking anywhere in the box (not on a remove button) puts the cursor in the text box.
        wrapper.addEventListener('click', (event) => {
            if (! event.target.closest('button')) {
                typing.focus();
            }
        });

        render();
    });
})();

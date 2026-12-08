/*
 * Chip input for text fields with [data-chip-input] (the function codes of a team).
 *
 * Without JavaScript the field is a plain text input with codes separated by spaces. With it,
 * the field becomes a hidden input and every code is a chip with a remove button:
 * - Enter, a space or a comma turns what was typed into a chip (in capitals, no duplicates).
 * - Backspace in the empty text box removes the last chip.
 * - Whatever is still typed when leaving the box or submitting the form becomes a chip too.
 * The hidden input always holds the codes, one per line, which is what the server reads.
 */
(() => {
    document.querySelectorAll('input[data-chip-input]').forEach((source) => {
        const codes = source.value.split(/[\s,]+/).filter(Boolean).map((code) => code.toUpperCase());
        const unique = [...new Set(codes)];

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
            list.replaceChildren(...unique.map((code) => {
                const chip = document.createElement('li');
                chip.className = 'chip';

                const label = document.createElement('span');
                label.textContent = code;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'chip-remove';
                remove.setAttribute('aria-label', `${code} verwijderen`);
                remove.textContent = '×';
                remove.addEventListener('click', () => {
                    unique.splice(unique.indexOf(code), 1);
                    render();
                    typing.focus();
                });

                chip.append(label, remove);

                return chip;
            }));
            sync();
        };

        const commit = () => {
            for (const code of typing.value.split(/[\s,]+/).filter(Boolean)) {
                const upper = code.toUpperCase();
                if (! unique.includes(upper)) {
                    unique.push(upper);
                }
            }
            typing.value = '';
            render();
        };

        typing.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ',' || event.key === ' ') {
                event.preventDefault();
                commit();
            } else if (event.key === 'Backspace' && typing.value === '' && unique.length > 0) {
                unique.pop();
                render();
            }
        });

        // Pasting "GRL DC VGA" gives three chips.
        typing.addEventListener('input', () => {
            if (/[\s,]/.test(typing.value)) {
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

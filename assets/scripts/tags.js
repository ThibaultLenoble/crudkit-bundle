/*
 * Tags for a select with several choices (multiple, not expanded): <select multiple data-core-tags>.
 *
 * The select stays the value sent with the form. In front of it: the chosen items as tags, each
 * with a button that removes it, then a text field that searches the other items (ARIA combobox,
 * the same list as autocomplete.js). Backspace in the empty field removes the last tag. Without
 * this script the select works on its own.
 *
 * With data-source (the autocomplete endpoint of an association), the items are searched on
 * the server, which answers the identifier and label of at most 20 of them; the select
 * holds only the chosen ones.
 */
let counter = 0;

// Lowercase without accents: "leger" finds "Léger"
const normalise = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

const enhance = (select) => {
    const id = select.id || `core-tags-${++counter}`;
    const listId = `${id}-list`;
    const required = select.required;

    // The frame holds the tags and the search field; the list opens under it
    const wrapper = document.createElement('div');
    wrapper.className = 'c-combo';
    const frame = document.createElement('div');
    frame.className = 'c-tags c-input';
    const chips = document.createElement('ul');
    chips.className = 'c-tags__chips';
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'c-tags__input';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.placeholder = select.dataset.placeholder || '';
    input.disabled = select.disabled;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', listId);
    if (select.getAttribute('aria-describedby')) {
        input.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    }
    const list = document.createElement('ul');
    list.className = 'c-combo__list';
    list.id = listId;
    list.setAttribute('role', 'listbox');
    list.hidden = true;

    // The label of the field now names the text field
    select.parentNode.insertBefore(wrapper, select);
    frame.append(chips, input);
    wrapper.append(frame, list, select);
    select.id = `${id}-value`;
    input.id = id;
    select.classList.add('c-combo__value');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.required = false;

    const options = () => [...select.options].filter((option) => option.value !== '' && !option.disabled);

    let items = [];
    let active = -1;
    let controller = null;
    let timer = null;

    const changed = () => select.dispatchEvent(new Event('change', { bubbles: true }));

    const renderChips = () => {
        chips.replaceChildren();
        for (const option of select.selectedOptions) {
            const label = option.textContent.trim();
            const chip = document.createElement('li');
            chip.className = 'c-tag';
            const text = document.createElement('span');
            text.className = 'c-tag__label';
            text.textContent = label;
            chip.append(text);
            if (!select.disabled) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'c-tag__remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', (select.dataset.remove || '%label%').replace('%label%', label));
                remove.addEventListener('click', () => {
                    option.selected = false;
                    renderChips();
                    changed();
                    input.focus();
                });
                chip.append(remove);
            }
            chips.append(chip);
        }
        // The browser checks "required" on the text field, which stays empty
        input.required = required && select.selectedOptions.length === 0;
    };

    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };

    const highlight = (index) => {
        const shown = list.querySelectorAll('[role="option"]');
        shown.forEach((option, i) => option.classList.toggle('is-active', i === index));
        active = index;
        if (index >= 0 && shown[index]) {
            input.setAttribute('aria-activedescendant', shown[index].id);
            shown[index].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    };

    // The items not chosen yet whose label holds every word typed, accents aside
    const local = (query) => {
        const words = normalise(query).split(/\s+/).filter((word) => word !== '');
        return options()
            .filter((option) => !option.selected && words.every((word) => normalise(option.textContent).includes(word)))
            .slice(0, 50)
            .map((option) => ({ id: option.value, label: option.textContent.trim() }));
    };

    const render = (found) => {
        const chosen = new Set([...select.selectedOptions].map((option) => option.value));
        items = found.filter((item) => !chosen.has(item.id));
        list.replaceChildren();
        if (items.length === 0) {
            const none = document.createElement('li');
            none.className = 'c-combo__empty';
            none.textContent = select.dataset.empty || '…';
            list.append(none);
        }
        items.forEach((item, i) => {
            const option = document.createElement('li');
            option.id = `${listId}-${i}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'c-combo__option';
            option.textContent = item.label;
            list.append(option);
        });
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        highlight(items.length > 0 ? 0 : -1);
    };

    const search = (query) => {
        if (!select.dataset.source) {
            render(local(query));
            return;
        }
        clearTimeout(timer);
        timer = setTimeout(async () => {
            controller?.abort();
            controller = new AbortController();
            try {
                const url = new URL(select.dataset.source, window.location.href);
                url.searchParams.set('q', query);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) {
                    throw new Error(`Search refused (${response.status})`);
                }
                const data = await response.json();
                if (document.activeElement === input) {
                    render(Array.isArray(data.items) ? data.items.map((item) => ({ id: String(item.id), label: String(item.label) })) : []);
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    // The items of the select stay available
                    render(local(query));
                }
            }
        }, 150);
    };

    // Adds the item and keeps the list open for the next one
    const choose = (item) => {
        let option = [...select.options].find((o) => o.value === item.id);
        if (!option) {
            option = new Option(item.label, item.id);
            select.append(option);
        }
        option.selected = true;
        input.value = '';
        renderChips();
        changed();
        search('');
    };

    input.addEventListener('focus', () => search(input.value.trim()));
    input.addEventListener('input', () => search(input.value.trim()));
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) {
                search(input.value.trim());
                return;
            }
            const step = event.key === 'ArrowDown' ? 1 : -1;
            highlight(Math.max(0, Math.min(items.length - 1, active + step)));
        } else if (event.key === 'Enter' && !list.hidden && active >= 0) {
            // Chooses instead of sending the form
            event.preventDefault();
            choose(items[active]);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();
        } else if (event.key === 'Backspace' && input.value === '' && select.selectedOptions.length > 0) {
            const last = select.selectedOptions[select.selectedOptions.length - 1];
            last.selected = false;
            renderChips();
            changed();
            search('');
        }
    });
    input.addEventListener('blur', () => {
        clearTimeout(timer);
        input.value = '';
        close();
    });
    // A click in the frame, beside the tags, goes to the text field
    frame.addEventListener('click', (event) => {
        if (event.target === frame || event.target === chips) {
            input.focus();
        }
    });
    // Keeps the focus in the field while an option is clicked
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');
        if (option) {
            choose(items[[...list.querySelectorAll('[role="option"]')].indexOf(option)]);
        }
    });
    // Reset of the form: back to the choices of the select
    select.form?.addEventListener('reset', () => setTimeout(renderChips));

    renderChips();
};

for (const select of document.querySelectorAll('select[multiple][data-core-tags]')) {
    enhance(select);
}

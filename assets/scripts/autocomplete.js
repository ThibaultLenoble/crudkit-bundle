/*
 * Search as one types, for the select of an association (filter of a list, form field):
 * <select data-core-autocomplete="/admin/autocomplete/product/category" [data-complete]>.
 *
 * The select stays the value sent with the form; a text field with a list of suggestions
 * (ARIA combobox) is put in front of it. With data-complete every item is already in the
 * select and the search stays in the page, otherwise the endpoint is asked (identifier and
 * label of at most 20 items). Without this script the select works on its own.
 */
let counter = 0;

// Lowercase without accents: "leger" finds "Léger"
const normalise = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

const enhance = (select) => {
    const id = select.id || `core-combo-${++counter}`;
    const listId = `${id}-list`;
    const empty = select.querySelector('option[value=""]');

    const wrapper = document.createElement('div');
    wrapper.className = 'c-combo';
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'c-combo__input';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', listId);
    input.placeholder = empty ? empty.textContent.trim() : '';
    if (select.required) {
        input.required = true;
    }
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
    wrapper.append(input, list, select);
    select.id = `${id}-value`;
    input.id = id;
    select.classList.add('c-combo__value');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.required = false;

    const selectedLabel = () => {
        const option = select.selectedOptions[0];
        return option && option.value !== '' ? option.textContent.trim() : '';
    };
    input.value = selectedLabel();

    let items = [];
    let active = -1;
    let controller = null;
    let timer = null;

    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };

    const highlight = (index) => {
        const options = list.querySelectorAll('[role="option"]');
        options.forEach((option, i) => option.classList.toggle('is-active', i === index));
        active = index;
        if (index >= 0 && options[index]) {
            input.setAttribute('aria-activedescendant', options[index].id);
            options[index].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    };

    const render = (found) => {
        items = found;
        list.replaceChildren();
        if (found.length === 0) {
            const none = document.createElement('li');
            none.className = 'c-combo__empty';
            none.textContent = select.dataset.empty || '…';
            list.append(none);
        }
        found.forEach((item, i) => {
            const option = document.createElement('li');
            option.id = `${listId}-${i}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', String(item.id === select.value));
            option.className = 'c-combo__option';
            option.textContent = item.label;
            list.append(option);
        });
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        highlight(found.length > 0 ? 0 : -1);
    };

    const choose = (item) => {
        let option = [...select.options].find((o) => o.value === item.id);
        if (!option) {
            option = new Option(item.label, item.id);
            select.append(option);
        }
        select.value = item.id;
        input.value = item.label;
        close();
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const local = (query) => {
        const words = normalise(query).split(/\s+/).filter((word) => word !== '');
        return [...select.options]
            .filter((o) => o.value !== '' && words.every((word) => normalise(o.textContent).includes(word)))
            .slice(0, 20)
            .map((o) => ({ id: o.value, label: o.textContent.trim() }));
    };

    const search = (query) => {
        if ('complete' in select.dataset) {
            render(local(query));
            return;
        }
        clearTimeout(timer);
        timer = setTimeout(async () => {
            controller?.abort();
            controller = new AbortController();
            try {
                const url = new URL(select.dataset.coreAutocomplete, window.location.href);
                url.searchParams.set('q', query);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) {
                    throw new Error(`Autocomplete refused (${response.status})`);
                }
                const data = await response.json();
                if (document.activeElement === input) {
                    render(Array.isArray(data.items) ? data.items : []);
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    // The items of the select stay available
                    render(local(query));
                }
            }
        }, 150);
    };

    input.addEventListener('focus', () => {
        input.select();
        search('');
    });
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
            input.value = selectedLabel();
            close();
        }
    });
    input.addEventListener('blur', () => {
        clearTimeout(timer);
        if (input.value.trim() === '') {
            if (select.value !== '') {
                select.value = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } else {
            input.value = selectedLabel();
        }
        close();
    });
    // Keeps the focus in the field while an option is clicked
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');
        if (option) {
            choose(items[[...list.querySelectorAll('[role="option"]')].indexOf(option)]);
        }
    });
    // Reset of the form: back to the value of the select
    select.form?.addEventListener('reset', () => setTimeout(() => { input.value = selectedLabel(); }));
};

for (const select of document.querySelectorAll('select[data-core-autocomplete]')) {
    enhance(select);
}

/*
 * Small enhancements, the pages working without them.
 *
 * Theme without a page reload: the theme form is sent in the background and the page is
 * updated in place. Without this script the same form posts and redirects back. The server
 * checks the CSRF token either way.
 */
const send = async (form, body) => {
    const response = await fetch(form.action, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!response.ok) {
        throw new Error(`Display preference refused (${response.status})`);
    }
};

const theme = (form, value) => {
    const root = document.documentElement;
    if (value === 'auto') {
        root.removeAttribute('data-theme');
    } else {
        root.dataset.theme = value;
    }
    document.querySelector('meta[name="color-scheme"]')?.setAttribute('content', value === 'auto' ? 'light dark' : value);
    for (const button of form.querySelectorAll('button[name="theme"]')) {
        button.setAttribute('aria-pressed', String(button.value === value));
    }
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    const submitter = event.submitter;
    if (form.matches('.c-theme') && submitter?.name === 'theme') {
        event.preventDefault();
        const body = new FormData(form, submitter);
        const previous = form.querySelector('button[aria-pressed="true"]')?.value ?? 'auto';
        theme(form, submitter.value);
        send(form, body).catch(() => theme(form, previous));
    }
});

// Modals: invoker buttons (command / commandfor) for the browsers that lack them, and a click
// on the backdrop closes (closedby="any" where unsupported)
if (!('commandForElement' in HTMLButtonElement.prototype)) {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('button[commandfor]');
        const dialog = button && document.getElementById(button.getAttribute('commandfor'));
        if (!(dialog instanceof HTMLDialogElement)) {
            return;
        }
        if (button.getAttribute('command') === 'show-modal') {
            dialog.showModal();
        } else if (button.getAttribute('command') === 'close') {
            dialog.close();
        }
    });
}
if (!('closedBy' in HTMLDialogElement.prototype)) {
    document.addEventListener('click', (event) => {
        if (event.target instanceof HTMLDialogElement && event.target.matches('.c-modal[closedby="any"]')) {
            event.target.close();
        }
    });
}

// Filters of a list: the empty fields stay out of the URL (the server ignores them anyway)
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-core-filters]')) {
        return;
    }
    for (const field of form.elements) {
        if ((field instanceof HTMLInputElement || field instanceof HTMLSelectElement) && field.type !== 'checkbox' && field.value === '') {
            field.disabled = true;
        }
    }
});

// Back from the browser history: fields disabled on submit are usable again
window.addEventListener('pageshow', () => {
    for (const field of document.querySelectorAll('[data-core-filters] :disabled')) {
        field.disabled = false;
    }
});

// A form sent as soon as its value changes (number of items per page): its button is not needed
for (const form of document.querySelectorAll('form[data-core-autosubmit]')) {
    form.querySelector('button[type="submit"]')?.remove();
    form.addEventListener('change', () => form.requestSubmit());
}

/*
 * Bulk actions of a list: a box in the header checks every row, the number of rows checked is
 * shown, and Apply waits for one. Without this script the boxes are checked one by one.
 */
for (const form of document.querySelectorAll('form[data-core-bulk]')) {
    const boxes = [...document.querySelectorAll(`input[type="checkbox"][name="ids[]"][form="${form.id}"]`)];
    const all = document.querySelector(`input[data-core-bulk-all="${form.id}"]`);
    const count = form.querySelector('[data-core-bulk-count]');
    const submit = form.querySelector('button[type="submit"]');
    const update = () => {
        const checked = boxes.filter((box) => box.checked).length;
        count.textContent = String(checked);
        count.hidden = 0 === checked;
        submit.disabled = 0 === checked;
        if (all) {
            all.checked = checked > 0 && checked === boxes.length;
            all.indeterminate = checked > 0 && checked < boxes.length;
        }
    };
    if (all) {
        all.hidden = false;
        all.addEventListener('change', () => {
            for (const box of boxes) {
                box.checked = all.checked;
            }
            update();
        });
    }
    for (const box of boxes) {
        box.addEventListener('change', update);
    }
    update();
}

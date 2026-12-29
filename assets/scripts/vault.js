/*
 * Vault (crud_kit.vault): opens the sealed values of the page, seals the fields before a form is
 * sent, and runs the page of the vault. The encryption itself is in vault/crypto.js.
 *
 * Once unlocked, the keys stay in this browser (IndexedDB) as keys no script can export, for half
 * an hour after the last page, and until the logout: a page without a logged-in user drops them.
 */
const TTL = 30 * 60 * 1000;
const MIN_PASSPHRASE = 14;

const root = document.querySelector('[data-core-vault]');

const store = async (mode, run) => {
    const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open('core-vault', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('session');
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    try {
        return await new Promise((resolve, reject) => {
            const request = run(db.transaction('session', mode).objectStore('session'));
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    } finally {
        db.close();
    }
};

const forget = () => store('readwrite', (sessions) => sessions.delete('current'));
const remember = (session) => store('readwrite', (sessions) => sessions.put({ session, until: Date.now() + TTL }, 'current'));

const recall = async (user) => {
    const saved = await store('readonly', (sessions) => sessions.get('current'));
    if (!saved || saved.until < Date.now() || saved.session.user !== user) {
        await forget();
        return null;
    }
    await remember(saved.session);
    return saved.session;
};

const run = async () => {
    const { user, url, token } = root.dataset;
    const messages = JSON.parse(root.dataset.messages);
    const vault = await import(root.dataset.crypto);
    const dialog = document.getElementById('core-vault-dialog');
    let session = await recall(user);
    let known;
    const granted = new Map();

    class Refusal extends Error {}

    const call = async (path, body) => {
        const response = await fetch(`${url}/${path}`, {
            method: body ? 'POST' : 'GET',
            body: body && JSON.stringify(body),
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
        });
        if (!response.ok) {
            const problem = await response.json().catch(() => ({}));
            throw new Refusal(problem.violations?.[0]?.message ?? messages.failed);
        }
        return response.status === 204 ? null : response.json();
    };

    const state = () => (known ??= call('state'));

    const keysOf = (owner) => {
        if (!granted.has(owner)) {
            granted.set(owner, (async () => {
                const own = owner === user;
                const { keys } = own ? (await state()).vault : await call(`keys/${owner}`);
                return new Map(await Promise.all(keys.map(async (key) => [key.id, await (own ? vault.unwrapOwn : vault.unwrapGranted)(session, key)])));
            })());
        }
        return granted.get(owner);
    };

    const open = async (value) => {
        const sealed = vault.parse(value);
        return vault.unseal(value, (await keysOf(sealed.owner)).get(sealed.key));
    };

    /** A permission that ended closes the access, but its key is known: change it before anything is sealed or shared */
    const closeEnded = async () => {
        for (const id of (await state()).ended) {
            await call(`readers/${id}/remove`, await vault.rotate(session, (await state()).readers));
            known = undefined;
            granted.delete(user);
        }
    };

    const showError = (element, error) => {
        element.textContent = error instanceof Refusal ? error.message : messages.failed;
        element.hidden = false;
    };

    /** Renewed or started over in another browser: the keys kept here open nothing any more */
    const stillMine = async () => {
        const { vault: mine } = await state();
        const current = mine?.keys.find((key) => key.id === mine.current_key);
        return current !== undefined && vault.unwrapOwn(session, current).then(() => true, () => false);
    };

    /* Values and fields of the page */
    const reveal = async () => {
        const values = [...document.querySelectorAll('[data-core-sealed]:not([data-open])')];
        const fields = [...document.querySelectorAll('[data-core-sealed-field]')];
        const something = values.length > 0 || fields.length > 0;
        if (session && something && !await stillMine()) {
            await forget();
            session = null;
        }
        root.hidden = session !== null || !something;
        if (!session) {
            return;
        }
        for (const button of document.querySelectorAll('[data-core-vault-code]')) {
            button.textContent = session.code;
        }
        for (const button of document.querySelectorAll('main [data-core-vault-open]')) {
            button.hidden = true;
        }
        for (const button of document.querySelectorAll('[data-core-vault-lock]')) {
            button.hidden = false;
        }
        await Promise.all(values.map(async (element) => {
            try {
                element.textContent = await open(element.dataset.coreSealed);
                element.dataset.open = '';
            } catch {
                element.title = messages.denied;
            }
        }));
        await Promise.all(fields.map(async (field) => {
            const input = field.querySelector('[data-core-sealed-input]');
            const { value } = field.querySelector('[data-core-sealed-value]');
            try {
                input.value = value ? await open(value) : '';
                input.placeholder = '';
                field.dataset.original = input.value;
                input.readOnly = input.hasAttribute('data-readonly');
                input.disabled = false;
            } catch {
                input.placeholder = messages.denied;
            }
        }));
    };

    /* What is typed is sealed before the form leaves; the visible inputs have no name */
    const sealed = new WeakSet();
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (sealed.delete(form)) {
            return;
        }
        const fields = [...form.querySelectorAll('[data-core-sealed-field]')].filter((field) => {
            const input = field.querySelector('[data-core-sealed-input]');
            return !input.disabled && !input.readOnly && input.value !== field.dataset.original;
        });
        if (fields.length === 0) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        const { submitter } = event;
        try {
            await closeEnded();
            const current = (await state()).vault.current_key;
            const raw = (await keysOf(user)).get(current);
            for (const field of fields) {
                const text = field.querySelector('[data-core-sealed-input]').value;
                field.querySelector('[data-core-sealed-value]').value = text === '' ? '' : await vault.seal(user, current, raw, text);
                field.dataset.original = text;
            }
            sealed.add(form);
            form.requestSubmit(submitter ?? undefined);
        } catch (error) {
            root.hidden = false;
            showError(root.querySelector('span'), error);
        }
    }, true);

    /* Unlock and lock */
    document.addEventListener('click', async (event) => {
        if (event.target.closest('[data-core-vault-open]')) {
            if ((await state()).vault === null) {
                window.location.assign(url);
                return;
            }
            dialog.showModal();
        }
        if (event.target.closest('[data-core-vault-lock]')) {
            await forget();
            window.location.reload();
        }
    });

    dialog.querySelector('form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const input = document.getElementById('core-vault-passphrase');
        const error = dialog.querySelector('[data-core-vault-error]');
        error.hidden = true;
        try {
            const { vault: mine } = await state();
            const secrets = await vault.openSecrets(mine.private_key, vault.normalizePassphrase(input.value), user).catch(() => {
                throw new Refusal(messages.wrong);
            });
            session = await vault.openSession(secrets, user);
            await remember(session);
            dialog.close();
            await reveal();
        } catch (failure) {
            showError(error, failure);
        }
        input.value = '';
    });

    /* Page of the vault */
    const page = document.querySelector('[data-core-vault-page]');
    if (page) {
        const pageError = document.querySelector('[data-core-vault-page-error]');
        const value = (id) => document.getElementById(id)?.value ?? '';

        const guard = (action) => async (event) => {
            event.preventDefault();
            pageError.hidden = true;
            const button = event.submitter ?? event.currentTarget;
            button.disabled = true;
            try {
                await action(event);
            } catch (error) {
                showError(pageError, error);
                pageError.scrollIntoView({ block: 'center' });
            }
            button.disabled = false;
        };

        const newPassphrase = (prefix = 'vault') => {
            const passphrase = value(`${prefix}-new`);
            if (passphrase.length < MIN_PASSPHRASE) {
                throw new Refusal(messages.short);
            }
            if (passphrase !== value(`${prefix}-repeat`)) {
                throw new Refusal(messages.differ);
            }
            return passphrase;
        };

        /** Nothing is saved until the person says the code is kept. */
        const showRecovery = (code) => new Promise((resolve) => {
            const panel = document.querySelector('[data-core-vault-recovery]');
            panel.querySelector('[data-core-vault-recovery-code]').textContent = code;
            page.hidden = true;
            panel.hidden = false;
            panel.querySelector('[data-core-vault-recovery-saved]').addEventListener('click', resolve, { once: true });
        });

        const unlocked = () => {
            if (!session) {
                dialog.showModal();
                throw new Refusal(messages.locked_field);
            }
        };

        const openWith = async (current) => {
            const { vault: mine } = await state();
            return vault.openSecrets(mine.private_key, vault.normalizePassphrase(current), user)
                .catch(() => vault.openSecrets(mine.recovery_key, vault.normalizeCode(current), user))
                .catch(() => {
                    throw new Refusal(messages.wrong);
                });
        };

        /** Only this page seals meanwhile: the others learn the new key when they load */
        const resealAll = async () => {
            const progress = page.querySelector('[data-core-vault-progress]');
            progress.hidden = false;
            page.querySelector('[data-core-vault-unfinished]').hidden = true;
            known = undefined;
            granted.delete(user);
            const left = await vault.reseal(user, (await state()).vault.current_key, await keysOf(user), (body) => call('reseal', body), (done) => {
                progress.textContent = `${messages.renewing} ${done}`;
            });
            progress.hidden = true;
            if (left > 0) {
                throw new Refusal(messages.left.replace('%count%', left));
            }
            window.location.reload();
        };

        const actions = {
            create: async () => {
                const created = await vault.createVault(user, newPassphrase());
                await showRecovery(created.recoveryCode);
                await call('create', created.payload);
                await remember(created.session);
                window.location.reload();
            },
            passphrase: async () => {
                const passphrase = newPassphrase();
                const secrets = await openWith(value('vault-current'));
                const recovery = await vault.createRecovery(secrets, user);
                await showRecovery(recovery.code);
                await call('passphrase', { private_key: await vault.lockWithPassphrase(secrets, passphrase, user), recovery_key: recovery.blob });
                await remember(await vault.openSession(secrets, user));
                window.location.reload();
            },
            renew: async () => {
                const passphrase = newPassphrase('vault-renew');
                const former = await vault.openSession(await openWith(value('vault-renew-current')), user);
                const renewed = await vault.renewVault(former, passphrase, (await state()).vault.keys);
                await showRecovery(renewed.recoveryCode);
                await call('renew', renewed.payload);
                session = renewed.session;
                await remember(session);
                document.querySelector('[data-core-vault-recovery]').hidden = true;
                page.hidden = false;
                await resealAll();
            },
            allow: async () => {
                unlocked();
                await closeEnded();
                const code = value('vault-code');
                const reader = await call('readers/look-up', { code });
                const permission = await vault.grant(session, reader, code, (await state()).vault.keys).catch(() => {
                    throw new Refusal(messages.mismatch);
                });
                await call('readers', { code, ...permission, until: value('vault-until') || null });
                window.location.reload();
            },
        };

        for (const form of page.querySelectorAll('[data-core-vault-form]')) {
            form.addEventListener('submit', guard(actions[form.dataset.coreVaultForm]));
        }
        for (const button of page.querySelectorAll('[data-core-vault-remove]')) {
            button.addEventListener('click', guard(async () => {
                unlocked();
                if (!window.confirm(messages.confirm_remove)) {
                    return;
                }
                const id = button.dataset.coreVaultRemove;
                const remaining = (await state()).readers.filter((reader) => reader.id !== id);
                const change = await vault.rotate(session, remaining).catch(() => {
                    throw new Refusal(messages.mismatch);
                });
                await call(`readers/${id}/remove`, change);
                window.location.reload();
            }));
        }
        /* Former keys left by a removal, or by a renewal that was cut */
        page.querySelector('[data-core-vault-finish]')?.addEventListener('click', guard(async () => {
            unlocked();
            await resealAll();
        }));
        if (page.querySelector('[data-core-vault-unfinished]')) {
            page.querySelector('[data-core-vault-unfinished]').hidden = (await state()).vault.keys.length < 2;
        }
        page.querySelector('[data-core-vault-reset]')?.addEventListener('click', guard(async () => {
            if (window.confirm(messages.confirm_reset)) {
                await call('reset', { confirm: true });
                await forget();
                window.location.reload();
            }
        }));
    }

    await reveal();
};

await (root ? run() : forget());

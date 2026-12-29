/*
 * End-to-end encryption of the vault (crud_kit.vault), with WebCrypto only. No DOM and no request
 * here: a front end of your own can import this file as it is. Format in docs/vault.md.
 *
 * Bytes travel as base64url. Every encryption is bound to what it is for (additional data), so a
 * server cannot pass one piece off as another.
 */
const ITERATIONS = 600000;
const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const RSA = { name: 'RSA-OAEP', modulusLength: 4096, publicExponent: new Uint8Array([1, 0, 1]), hash: 'SHA-256' };
const VALUE = /^s1\.([0-9a-f-]{36})\.([0-9a-f-]{36})\.([\w-]{16})\.([\w-]{22,})$/;

const utf8 = (text) => new TextEncoder().encode(text);
const random = (length) => crypto.getRandomValues(new Uint8Array(length));

const encode = (bytes) => {
    let binary = '';
    for (const byte of new Uint8Array(bytes)) {
        binary += String.fromCharCode(byte);
    }
    return btoa(binary).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
};

const decode = (text) => Uint8Array.from(atob(text.replaceAll('-', '+').replaceAll('_', '/')), (char) => char.charCodeAt(0));

const base32 = (bytes) => {
    let bits = '';
    for (const byte of bytes) {
        bits += byte.toString(2).padStart(8, '0');
    }
    return (bits.match(/.{5}/g) ?? []).map((five) => ALPHABET[parseInt(five, 2)]).join('');
};

const group = (code) => (code.match(/.{1,5}/g) ?? []).join('-');

const aesKey = (raw, usages = ['encrypt', 'decrypt']) => crypto.subtle.importKey('raw', raw, 'AES-GCM', false, usages);

const encrypt = async (key, bytes, context) => {
    const iv = random(12);
    const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: utf8(`crud-kit-vault/1/${context}`) }, key, bytes);
    return { iv: encode(iv), data: encode(data) };
};

const decrypt = async (key, { iv, data }, context) => new Uint8Array(
    await crypto.subtle.decrypt({ name: 'AES-GCM', iv: decode(iv), additionalData: utf8(`crud-kit-vault/1/${context}`) }, key, decode(data)),
);

const pair = ({ iv, data }) => `${iv}.${data}`;
const unpair = (text) => {
    const [iv, data] = text.split('.');
    return { iv, data };
};

const derive = async (secret, salt, iterations) => crypto.subtle.deriveKey(
    { name: 'PBKDF2', hash: 'SHA-256', salt, iterations },
    await crypto.subtle.importKey('raw', utf8(secret), 'PBKDF2', false, ['deriveKey']),
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt', 'decrypt'],
);

/** The secrets of a person, wrapped by a passphrase or a recovery code. */
const lock = async (secrets, secret, user) => {
    const salt = random(16);
    return { salt: encode(salt), iterations: ITERATIONS, ...await encrypt(await derive(secret, salt, ITERATIONS), secrets, `secrets/${user}`) };
};

export const normalizePassphrase = (passphrase) => passphrase.normalize('NFKC');

/** Codes are typed by people: case, spaces and dashes do not matter. */
export const normalizeCode = (code) => code.toUpperCase().replace(/[^A-Z2-7]/g, '');

/** Fingerprint of a public key (125 bits): what a person gives to be allowed to read. */
export const codeOf = async (publicKey) => group(base32(new Uint8Array(await crypto.subtle.digest('SHA-256', decode(publicKey)))).slice(0, 25));

/** Bytes of the secrets. Throws when the passphrase or the recovery code is wrong. */
export const openSecrets = async (blob, secret, user) => decrypt(await derive(secret, decode(blob.salt), blob.iterations), blob, `secrets/${user}`);

/** Usable keys, which the browser can store but no script can export. */
export const openSession = async (secrets, user) => {
    const { privateKey, selfKey, code } = JSON.parse(new TextDecoder().decode(secrets));
    return {
        user,
        code,
        privateKey: await crypto.subtle.importKey('pkcs8', decode(privateKey), RSA, false, ['decrypt']),
        selfKey: await aesKey(decode(selfKey)),
    };
};

export const createRecovery = async (secrets, user) => {
    const code = base32(random(20));
    return { code: group(code), blob: await lock(secrets, code, user) };
};

export const lockWithPassphrase = (secrets, passphrase, user) => lock(secrets, normalizePassphrase(passphrase), user);

const wrapOwn = async (session, id, raw) => ({ id, wrapped: pair(await encrypt(session.selfKey, raw, `key/${session.user}/${id}`)) });

const newKey = async (session) => {
    const raw = random(32);
    return { raw, key: await wrapOwn(session, crypto.randomUUID(), raw) };
};

/** A new vault: what to send to the server, and the recovery code to show once. */
export const createVault = async (user, passphrase) => {
    const keys = await crypto.subtle.generateKey(RSA, true, ['encrypt', 'decrypt']);
    const publicKey = encode(await crypto.subtle.exportKey('spki', keys.publicKey));
    const secrets = utf8(JSON.stringify({
        privateKey: encode(await crypto.subtle.exportKey('pkcs8', keys.privateKey)),
        selfKey: encode(random(32)),
        code: await codeOf(publicKey),
    }));
    const session = await openSession(secrets, user);
    const recovery = await createRecovery(secrets, user);
    return {
        session,
        recoveryCode: recovery.code,
        payload: {
            public_key: publicKey,
            private_key: await lockWithPassphrase(secrets, passphrase, user),
            recovery_key: recovery.blob,
            key: (await newKey(session)).key,
        },
    };
};

/** One of my own keys: wrapped by a key the server never sees, so it cannot make one up. */
export const unwrapOwn = (session, { id, wrapped }) => decrypt(session.selfKey, unpair(wrapped), `key/${session.user}/${id}`);

/**
 * Everything new, for a vault whose secrets may be known. The former keys come along, wrapped by
 * the new secrets, for the time it takes to seal every value again (reseal()).
 */
export const renewVault = async (session, passphrase, ownKeys) => {
    const { session: renewed, recoveryCode, payload } = await createVault(session.user, passphrase);
    const keys = await Promise.all(ownKeys.map(async (key) => wrapOwn(renewed, key.id, await unwrapOwn(session, key))));
    return { session: renewed, recoveryCode, payload: { ...payload, keys } };
};

/** The key of someone who allowed me to read. */
export const unwrapGranted = async (session, { wrapped }) => new Uint8Array(await crypto.subtle.decrypt({ name: 'RSA-OAEP' }, session.privateKey, decode(wrapped)));

const wrapFor = async (publicKey, code, raws) => {
    // The server sent this key: it must be the one of the person who gave the code
    if (normalizeCode(await codeOf(publicKey)) !== normalizeCode(code)) {
        throw new Error('The public key does not match the code.');
    }
    const key = await crypto.subtle.importKey('spki', decode(publicKey), RSA, false, ['encrypt']);
    return Promise.all(raws.map(async ({ id, raw }) => ({ id, wrapped: encode(await crypto.subtle.encrypt({ name: 'RSA-OAEP' }, key, raw)) })));
};

/** Lets someone read: my keys, wrapped by theirs, and a proof that I chose this code. */
export const grant = async (session, reader, code, ownKeys) => ({
    keys: await wrapFor(reader.public_key, code, await Promise.all(ownKeys.map(async (key) => ({ id: key.id, raw: await unwrapOwn(session, key) })))),
    proof: pair(await encrypt(session.selfKey, utf8(normalizeCode(code)), `reader/${session.user}/${reader.id}`)),
});

/** A new key for what comes next, for me and the people who may still read. */
export const rotate = async (session, readers) => {
    const { raw, key } = await newKey(session);
    return {
        key,
        readers: await Promise.all(readers.map(async (reader) => {
            const code = new TextDecoder().decode(await decrypt(session.selfKey, unpair(reader.proof), `reader/${session.user}/${reader.id}`));
            const [{ wrapped }] = await wrapFor(reader.public_key, code, [{ id: key.id, raw }]);
            return { id: reader.id, wrapped };
        })),
    };
};

export const parse = (value) => {
    const match = VALUE.exec(value);
    return match ? { owner: match[1], key: match[2], iv: match[3], data: match[4] } : null;
};

export const seal = async (owner, id, raw, text) => {
    const { iv, data } = await encrypt(await aesKey(raw, ['encrypt']), utf8(text), `value/${owner}/${id}`);
    return `s1.${owner}.${id}.${iv}.${data}`;
};

export const unseal = async (value, raw) => {
    const sealed = parse(value);
    if (!sealed) {
        throw new Error('Not a sealed value.');
    }
    return new TextDecoder().decode(await decrypt(await aesKey(raw, ['decrypt']), sealed, `value/${sealed.owner}/${sealed.key}`));
};

/**
 * Seals again, with the current key, every value still under a former one. "send" passes a body
 * to the reseal call of the server and gives its answer. Can be cut and started again. Returns
 * how many values could not be opened: they stay as they are, and so do their keys.
 */
export const reseal = async (owner, current, raws, send, onProgress = () => {}) => {
    let done = 0;
    let answer = await send({ values: [], after: null });
    while (answer.values.length > 0) {
        const values = [];
        for (const { id, value } of answer.values) {
            const { key, iv } = parse(value) ?? {};
            const text = raws.has(key) ? await unseal(value, raws.get(key)).catch(() => null) : null;
            if (text !== null) {
                values.push({ id, from: `s1.${owner}.${key}.${iv}.`, to: await seal(owner, current, raws.get(current), text) });
            }
        }
        done += values.length;
        onProgress(done);
        answer = await send({ values, after: answer.after });
    }
    return answer.left;
};

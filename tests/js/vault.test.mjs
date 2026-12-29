/* Encryption of the vault: `just test-js` (Node, no dependency). */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { before, test } from 'node:test';

// The assets are ES modules without a package.json to say so
const source = await readFile(new URL('../../assets/scripts/vault/crypto.js', import.meta.url), 'utf8');
const vault = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const ADA = '0190a000-0000-7000-8000-000000000001';
const BOB = '0190a000-0000-7000-8000-000000000002';
const EVE = '0190a000-0000-7000-8000-000000000003';
const PASSPHRASE = 'seven quiet lanterns drift';

let ada;
let bob;
let eve;

before(async () => {
    [ada, bob, eve] = await Promise.all([[ADA, PASSPHRASE], [BOB, 'bob passphrase here'], [EVE, 'eve passphrase here']].map(([user, passphrase]) => vault.createVault(user, passphrase)));
});

const reader = (id, person) => ({ id, public_key: person.payload.public_key });

test('the passphrase and the recovery code open the vault, nothing else does', async () => {
    const { private_key: blob, recovery_key: recovery, key } = ada.payload;
    const session = await vault.openSession(await vault.openSecrets(blob, PASSPHRASE, ADA), ADA);
    assert.deepEqual(await vault.unwrapOwn(session, key), await vault.unwrapOwn(ada.session, key));
    await vault.openSecrets(recovery, vault.normalizeCode(ada.recoveryCode.toLowerCase()), ADA);

    await assert.rejects(vault.openSecrets(blob, 'wrong', ADA));
    await assert.rejects(vault.openSecrets(blob, PASSPHRASE, BOB));
    assert.ok(blob.iterations >= 600000);
});

test('nothing sent to the server holds a secret', async () => {
    const sent = JSON.stringify(ada.payload);
    const raw = Buffer.from(await vault.unwrapOwn(ada.session, ada.payload.key)).toString('base64url');
    for (const secret of [PASSPHRASE, vault.normalizeCode(ada.recoveryCode), ada.recoveryCode, raw]) {
        assert.ok(!sent.includes(secret));
    }
    await assert.rejects(crypto.subtle.exportKey('pkcs8', ada.session.privateKey));
    await assert.rejects(crypto.subtle.exportKey('raw', ada.session.selfKey));
});

test('a sealed value opens with its key and only as it was sealed', async () => {
    const { key } = ada.payload;
    const raw = await vault.unwrapOwn(ada.session, key);
    const text = 'Rendez-vous chez le médecin 🩺\nà 9 h';
    const value = await vault.seal(ADA, key.id, raw, text);

    assert.equal(await vault.unseal(value, raw), text);
    assert.notEqual(await vault.seal(ADA, key.id, raw, text), value);
    assert.ok(!value.includes('médecin'));
    // Given to someone else, or altered
    await assert.rejects(vault.unseal(value.replace(ADA, BOB), raw));
    await assert.rejects(vault.unseal(value.slice(0, -4) + (value.endsWith('AAAA') ? 'BBBB' : 'AAAA'), raw));
    await assert.rejects(vault.unseal('in clear', raw));
});

test('a person allowed by their code reads, another one does not', async () => {
    const { key } = ada.payload;
    const value = await vault.seal(ADA, key.id, await vault.unwrapOwn(ada.session, key), 'secret');
    const { keys } = await vault.grant(ada.session, reader(BOB, bob), bob.session.code.toLowerCase(), [key]);

    assert.equal(await vault.unseal(value, await vault.unwrapGranted(bob.session, keys[0])), 'secret');
    await assert.rejects(vault.unwrapGranted(eve.session, keys[0]));
});

test('a server cannot swap the public key of the person allowed', async () => {
    await assert.rejects(vault.grant(ada.session, reader(BOB, eve), bob.session.code, [ada.payload.key]), /does not match/);

    const { proof } = await vault.grant(ada.session, reader(BOB, bob), bob.session.code, [ada.payload.key]);
    await assert.rejects(vault.rotate(ada.session, [{ ...reader(BOB, eve), proof }]), /does not match/);
    await assert.rejects(vault.rotate(ada.session, [{ ...reader(EVE, eve), proof }]));
});

test('a server cannot make up a key of mine', async () => {
    await assert.rejects(vault.unwrapOwn(ada.session, eve.payload.key));
    await assert.rejects(vault.unwrapOwn(ada.session, { ...ada.payload.key, id: eve.payload.key.id }));
});

test('after a removal, the new key goes to those who remain', async () => {
    const { proof } = await vault.grant(ada.session, reader(BOB, bob), bob.session.code, [ada.payload.key]);
    const { key, readers } = await vault.rotate(ada.session, [{ ...reader(BOB, bob), proof }]);
    const raw = await vault.unwrapOwn(ada.session, key);

    assert.notEqual(key.id, ada.payload.key.id);
    assert.notDeepEqual(raw, await vault.unwrapOwn(ada.session, ada.payload.key));
    assert.deepEqual(await vault.unwrapGranted(bob.session, readers[0]), raw);
});

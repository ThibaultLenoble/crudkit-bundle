# Vault: end-to-end encryption

With `crud_kit.vault`, a value is encrypted in the browser of the person who types it. Only they can read it, and the people they allow. The server, the database, its backups and whoever hosts them hold nothing that opens it.

| | [Encryption](encryption.md) | Vault |
|---|---|---|
| Who holds the key | The server | Each person |
| Someone who steals the database reads | Nothing | Nothing |
| Whoever runs the server reads | Everything | Nothing |
| Search, sort, filter, exports, e-mails with the value | Search by exact address | None |
| Password or passphrase lost | Nothing is lost | Lost, unless the recovery code was kept |

Use both: the vault for what people write, the encryption for their address, which the server needs to send e-mails.

## Turn it on

```yaml
crud_kit:
    vault: true
```

A `#[Sealed]` property cannot be in `bulkEdit()`. Generate a migration: `core_vault`, `core_vault_reader` and `core_vault_key` are new (they exist, empty, when the option is off).

Mark the property, and use `SealedType` in its form:

```php
#[Sealed]
#[ORM\Column(type: Types::TEXT, nullable: true)]
private ?string $note = null;
```

```php
$builder->add('note', SealedType::class, ['required' => false, 'multiline' => true]);
```

The column holds text (about a third longer than what is typed, plus 120 characters). A resource that searches, sorts or filters it fails the build, and the activity log says that it changed, without its value. An existing column in clear cannot be converted by the server: each person has to save their own values again.

In your own templates, include `@CrudKit/vault/_sealed.html.twig` with `value` to show one. A layout of your own needs `@CrudKit/layout/_vault.html.twig` in its content and `@CrudKit/layout/_vault_dialog.html.twig` after it.

## What people do

1. On **My account > My vault**, they choose a passphrase, different from their password, and keep the recovery code shown once.
2. They unlock the vault once; it stays open in that browser for 30 minutes after the last page, and closes at logout.
3. To let someone read, they ask for that person's **reader code** and type it, with an end date if they want one.

The reader code is the fingerprint of the public key of the reader. The browser of the owner checks it against the key the server sends, so a server cannot put its own key in place of the reader's. This only holds if the code comes from the person directly, not through the application.

A reader reads everything the owner sealed, changes none of it, and cannot pass the access on. Nobody can give an access but the owner: not an administrator, and not someone using their account through an impersonation, where the vault is closed.

Removing a reader closes their access at once and changes the key for what is written next. When an end date passes, the server closes the access, and the browser of the owner changes the key before it seals anything new.

If the keys may be known to someone, **Renew my vault** changes all of them. The browser makes a new pair, new keys, a new passphrase and a new recovery code, then opens every value and seals it again. The accesses given and received end: the reader code is a new one. The former keys stay, wrapped by the new secrets, until no value needs them: if the page is closed in the middle, nothing is lost and the page of the vault offers to go on. After an intrusion, the server comes first: see [After an intrusion](incident.md).

What is not saved yet is not renewed: save on the other devices before. The server finds the values through the `#[Sealed]` columns of the entities. A sealed value kept elsewhere, in a JSON column or a file, no longer opens after a renewal.

The vault decides who can *read a value*. Which items someone can *list* is another matter: with [`#[Owner]`](extending.md#items-that-belong-to-someone) on the entity, each person only has their items, and those of the people who let them read. Without it, whoever may list the resource sees every item, sealed values apart.

## What it does not protect from

- **Whoever controls the pages.** The code that encrypts comes from the server. Someone who can change it can capture a passphrase as it is typed. The vault protects from reading the database, not from a host who sets out to trap its users. If the client must not have to trust you, let them host the application, or ship the front end separately (a mobile application, for example).
- **What was already read.** A former reader may have kept values, or the old key: with a copy of the database, that key still opens what was sealed before their removal. The page of the vault offers to encrypt these values again, for the copies made later.
- **A forged text.** The vault keeps values secret, it does not prove who wrote them: a hostile server can show a reader a text the owner never wrote. The owner themselves would notice, their own keys are authenticated.
- **What is not sealed.** Titles, dates, relations, who wrote what and who allowed whom stay visible to the server.
- **Losing both secrets.** Without the passphrase and the recovery code, nobody can recover the data. *Start over* makes a new, empty vault.
- **A weak passphrase.** Someone with the database can try passphrases offline. The browser asks for 14 characters or more; the server cannot check.
- **An open session.** The keys stay in the browser while the vault is unlocked. No script can export them, but one running in the page could use them: keep the strict CSP.

## Without the back-office

With `api.auth`, the same calls are under `/account/vault`, with the token of a login (a personal token is refused).

| Call | Body |
|---|---|
| `GET /account/vault/state` | |
| `POST /account/vault/create` | `public_key`, `private_key`, `recovery_key`, `key: {id, wrapped}` |
| `POST /account/vault/passphrase` | `private_key`, `recovery_key` (optional) |
| `POST /account/vault/renew` | that of `create`, and `keys: [{id, wrapped}]`: the former ones |
| `POST /account/vault/reseal` | `values: [{id, from, to}]`, `after` → `values: [{id, value}]`, `after`, `left` |
| `POST /account/vault/readers/look-up` | `code` → `id`, `public_key` |
| `POST /account/vault/readers` | `code`, `keys: [{id, wrapped}]`, `proof`, `until` (`2027-01-31`, or `null`) |
| `POST /account/vault/readers/{id}/remove` | `key: {id, wrapped}`, `readers: [{id, wrapped}]` |
| `GET /account/vault/keys/{id}` | |
| `POST /account/vault/reset` | `confirm: true` |

Use `assets/scripts/vault/crypto.js` in your front end: an ES module without dependency that makes and reads all of these. `assets/scripts/vault.js` shows how to call it. Two rules are yours to keep: check the code against the public key before sharing (`grant()` does), and remove the people listed in `ended` with a new key (`rotate()`) before sealing anything.

For a renewal, `renewVault()` makes the body of `renew`, and `reseal()` does the rest with the calls you give it. Show the recovery code, and wait until the person says it is kept, before you send `renew`. More than one key in the state means that values may still need `reseal()`.

On a large table, the reseal call reads the start of every value. An index helps, on PostgreSQL: `CREATE INDEX ON note (substring(content FROM 1 FOR 40))`. On 100,000 notes, a call goes from 920 ms to 8 ms.

WebCrypto only exists on HTTPS pages, and on `localhost`.

## Format

- One RSA-OAEP 4096 key pair per person, and AES-256-GCM keys for their data. A key is wrapped once for its owner and once for each reader.
- The private key is wrapped by the passphrase and by the recovery code, each through PBKDF2-SHA-256 with 600,000 iterations.
- A sealed value is `s1.<owner>.<key>.<iv>.<data>`. The owner and the key are authenticated: a value moved to someone else no longer opens.
- The server refuses a value in clear, one sealed by someone else, one sealed with a former key, and any change of a value by anyone but its author.

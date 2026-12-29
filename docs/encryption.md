# Encryption

`crud_kit.encryption` is for applications whose data must stay unreadable to whoever gets a copy of the database, and to those who maintain the application without access to its production server.

It relies on `#[Encrypted]`, from the KeyManagement component of Symfony. That component is **experimental**: a minor version of Symfony may change it.

## What it protects

| Who | Can read the data |
|---|---|
| Someone with the database or a backup | No |
| Someone with the code and the database, without the master key | No |
| Someone with access to the running server or to the master key | **Yes** |
| A user of the back-office | What their rights allow, as before |

So whoever hosts the application can always read it. To keep a customer's data out of your own reach, the customer hosts the application and the key, and you have no access to that server.

With the option on:

- the address and the two-factor secret of the users are encrypted in the database;
- the activity log names people by id, without IP nor label, and never holds an encrypted value;
- the sessions and rate limiters hold neither address nor name.

Not covered, and up to you:

- the columns of your application without `#[Encrypted]`: they stay readable, and the activity log keeps their old and new values (`#[Sensitive]` leaves these out);
- the logs of the web server (IP addresses), and the e-mails, in the queue if they are sent by Messenger, then at your mail provider;
- links between items: an order still points to the id of a user. Only the key says who that is.

## Set it up

```bash
composer require symfony/key-management symfony/doctrine-dbal-key-management symfony/doctrine-orm-key-management symfony/filesystem
```

Create a master key **outside the application** and its backups. Losing it loses the data for good, so keep a copy somewhere else:

```bash
head -c 32 /dev/urandom > /etc/my-app/keys/app
chown www-data /etc/my-app/keys/app && chmod 400 /etc/my-app/keys/app
```

```yaml
# config/packages/key_management.yaml
key_management:
    clients: '%env(KEY_MANAGEMENT_DSN)%'        # sodium+dir:///etc/my-app/keys

# config/packages/crud_kit.yaml
crud_kit:
    encryption:
        key: app                                 # name of the master key
        index_key: '%env(CRUD_KIT_INDEX_KEY)%'
```

Declare `CRUD_KIT_INDEX_KEY=` empty, then give it the value printed by this command. It finds a user by address, and only changes along with the master key. It is useless without the master key, but keep a backup:

```bash
php bin/console core:encryption:index-key
```

With a remote key service (AWS KMS, Vault…), configure `key_management.store` too. Without it, each value read is a call to that service.

## Your own columns

```php
#[Encrypted(key: 'app')]
#[ORM\Column(nullable: true)]
private ?string $firstName = null;
```

The database can neither search, sort nor filter such a column. A resource that tries fails the build. The list of users keeps an exact search: the whole address.

To find a user, use `UserLookup::byEmail()`. `findOneBy(['email' => …])` finds nothing.

## An application that already has data

1. Back up the database.
2. Generate the migration. On PostgreSQL, tell it how to convert each encrypted column, or it fails:
   ```sql
   ALTER TABLE app_user ALTER email TYPE BYTEA USING convert_to(email, 'UTF8');
   ALTER TABLE app_user ALTER totp_secret TYPE BYTEA USING convert_to(totp_secret, 'UTF8');
   ```
3. Stop the application, run the migration, then encrypt the values. Until that is done, no user can log in:
   ```bash
   php bin/console core:encryption:encrypt-existing
   ```
   It covers the users and your own `#[Encrypted]` text columns, and can be run again.
4. Clean the activity log. The IP addresses, labels and changed values of all its lines are **lost for good**:
   ```bash
   php bin/console core:audit:anonymize
   ```
5. Delete the old backups and sessions: they still hold everything in clear.

## Changing the master key

`core:encryption:rotate-key` reads every value with the former key and encrypts it again with the one now configured. The steps are in [After an intrusion](incident.md#4-change-the-keys-of-the-server).

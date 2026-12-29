# After an intrusion

What to do when someone may have entered the server, copied the database or read the keys. Also useful, in part, when a key leaked or a device was lost: see [Smaller cases](#smaller-cases).

**The order matters.** New keys made on a server that is still compromised are known to the intruder at once. Clean server first, keys of the server next, vaults of the people last.

## What the intruder may have

| They had | They can read |
|---|---|
| The database or a backup, without the master key | Neither the addresses nor the vaults. The rest in clear: dates, relations, columns without `#[Encrypted]` nor `#[Sealed]` |
| The database and the master key | The addresses, the two-factor secrets and every `#[Encrypted]` value. Not the vaults |
| Control of the server for a while | All of that, plus the passwords typed meanwhile, and **the vaults opened meanwhile** if they changed the JavaScript of the site |

New keys protect what comes next. They do not take back what was already copied: someone who has both the former database and the former keys keeps reading that copy.

## 1. Cut the access

1. Take the application offline: firewall or provider console, rather than a clean shutdown that erases traces.
2. Keep a copy of the disk and of the logs, away from the server, to find out how they came in.
3. Revoke, from another computer, what the server could reach: deployment keys, tokens of the Git host, mail account, storage, backups.
4. Tell nobody to change a password or a passphrase yet: they would type it on the compromised site.

Write down the date and what you know as you go. If personal data of people in the European Union may be affected, the authority (the CNIL in France) has to be notified within 72 hours after you became aware of it, unless there is probably no risk for people. If the risk for them is high, they have to be told too.

## 2. Find the way in, and close it

Without this, the new server falls the same way. Look at the logs of the web server and of SSH, the files changed, the scheduled tasks, the accounts and the vulnerable dependencies (`composer audit`).

## 3. Build a new server

1. A **new** machine, up to date. Never the former one, cleaned.
2. The code from the Git repository, after reading its latest commits, and the dependencies installed again from the lock files. Copy no file from the former server: neither code, nor `vendor/`, nor `var/`, nor built assets.
3. Only the data comes back: a dump of the database. A dump holds what the intruder may have written. Keep the site closed to the public, and check:
   - the accounts, and above all the administrators: `SELECT id, roles, enabled, created_at FROM app_user ORDER BY created_at DESC`;
   - the roles and the permissions (`core_role`, `core_permission`);
   - the activity log since the presumed date.

If you know when they came in, a backup from before that date is safer than a dump of that day.

## 4. Change the keys of the server

Every secret of the former server is known. Make new ones for: `APP_SECRET`, the password of the database, the mail account (`MAILER_DSN`), the backups, and every service the application calls.

With [`crud_kit.encryption`](encryption.md), the master key changes too. The application stays closed meanwhile.

1. Back up the database.
2. Put the former key in a folder of its own, outside the application, and make a new one **with the same name**:

   ```bash
   mkdir -m 700 /root/former-keys && mv /etc/my-app/keys/app /root/former-keys/app
   head -c 32 /dev/urandom > /etc/my-app/keys/app
   chown www-data /etc/my-app/keys/app && chmod 400 /etc/my-app/keys/app
   ```

3. Make a new index key, and put the value printed in `CRUD_KIT_INDEX_KEY` (then clear the cache if your configuration is compiled):

   ```bash
   php bin/console core:encryption:index-key
   ```

4. Encrypt everything again. The former key is given to this command only, and never configured. Run it as a user who can read both folders:

   ```bash
   php bin/console core:encryption:rotate-key 'sodium+dir:///root/former-keys'
   ```

   It covers the addresses, the two-factor secrets and every `#[Encrypted]` column of the application. Cut in the middle, run it again: it goes on where it stopped. It refuses to start while the key configured is still the former one, or while the index key goes with it.

   It ends in error if a value opens with neither key, and names the first ones. The others are done. **Keep the former key** until you know why.

5. Keep a copy of the new master key and of the new index key away from the server. Losing the master key loses the data for good.

With `key_management.store`, the values do not hold their key: use `key-management:rewrap-data-keys`, from Symfony. It wraps the stored keys again and does not encrypt the values again.

## 5. Log everybody out

```bash
php bin/console core:user:close-sessions --forget-credentials
```

Every session, API token and reset link stops working. With `--forget-credentials`, the passwords and the two-factor authentication are forgotten too: each person chooses a new password with "Forgot your password?", from their e-mail, then turns two-factor authentication on again. Use it when the server was controlled, since passwords may have been read as they were typed. Without it, people keep their password.

Create the API tokens of your scripts again.

## 6. Open again, then renew the vaults

Check that e-mails leave, that you can log in, and that the site serves the JavaScript of your repository. Then open, and tell people, in this order:

1. choose a new password, different from the former one, and turn two-factor authentication on again;
2. with [`crud_kit.vault`](vault.md), save and close the application on their other devices, then use **My account > My vault > Renew my vault**;
3. give their accesses again, with the new reader codes;
4. change any password they had written in their vault, if it may have been opened during the intrusion.

Nobody can renew a vault for someone else: the server does not hold what opens it. Someone who does not do it keeps their former keys. They are only at risk if their vault was opened while the server was controlled, but you cannot tell who that is: ask everybody.

Vaults need no renewal when only the database was copied, unless a passphrase is weak: the passphrases can be tried offline, and a renewal protects what is written next.

## 7. Afterwards

- The former backups still open with the former key. Keep both apart, then destroy them once the new server has proved itself and the investigation is over.
- Destroy the former server once its copy is no longer needed.
- Write down what happened, what was affected and what you changed.

## Smaller cases

| What happened | What to do |
|---|---|
| The master key leaked, the server is safe | Step 4, then destroy the former key |
| A backup was stolen, without the key | Nothing for the encrypted values. Consider step 4 anyway |
| Someone lost a device with their vault open | They end their other sessions from their account, change their password and renew their vault |
| A passphrase is known to someone | Renew the vault. Changing the passphrase alone keeps the same keys: whoever opened the vault once may have kept them |
| An API token leaked | Revoke it from the account |

## Rehearse

Do steps 3 to 5 once on a copy, with a restored backup, before you need them. It also proves that your backups, and the copy of your master key, work.

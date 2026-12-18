# Miner Manager

A Laravel 13 app (Breeze, Blade) for managing your crypto miners and their stratum pool settings.

## Task parts

- **Part 1, the app:** setup and features are in the next two sections.
- **Part 2, code review:** see [CODE_REVIEW.md](CODE_REVIEW.md).
- **Part 3, deployment and backups:** [below](#part-3-deployment-and-backups).
- **Part 4, AI workflow:** [below](#part-4-ai-workflow).
- **What I would improve with more time:** at the end of this file.

## Setup

### Requirements

- PHP 8.3+ (`composer.json` requires `^8.3`) with the **GD** extension (used to re-encode avatars)
- Composer
- MySQL (optional; SQLite is the default)
- Node.js 20.19+ or 22.12+ (required by Vite 8) and npm

### Install

```sh
composer install
cp .env.example .env        # on Windows PowerShell: copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

Open http://localhost:8000 and register an account. Sessions and the cache (which holds the rate-limit counters) use the `database` driver, so `migrate` creates their tables too.

`.env.example` uses SQLite (`database/database.sqlite`), so no database setup is needed. On a fresh clone `migrate` asks to create the file; answer yes.

### MySQL (optional, used in production)

Create the database:

```sql
CREATE DATABASE miner_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

In `.env`, replace the `DB_*` block with your values, then run `php artisan migrate`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=miner_manager
DB_USERNAME=root
DB_PASSWORD=
```

Note: `lockForUpdate()` has no effect on SQLite, so the row locking in `updatePool` (see Audit log below) only applies on MySQL.

### Tests

```sh
php artisan test
```

`phpunit.xml` runs the tests against in-memory SQLite (`DB_DATABASE=:memory:`) with array cache and sessions, so you don't need MySQL or a built frontend. The tests live in `tests/Feature` and fake the private disk with `Storage::fake`.

## How it works

- **Miners:** each miner belongs to a user. `MinerPolicy` allows view, update and delete only for the owner. `user_id` is never mass-assignable; `store` sets it from the logged-in user.
- **Pool URL validation:** one shared rule, `App\Rules\StratumPoolUrl`, for adding a miner and changing its pool: `stratum+tcp://` or `stratum+ssl://`, then `host:port` (port 1-65535). No spaces, credentials or paths, and at most 255 characters.
- **Rate limits** (named limiters in `AppServiceProvider`, HTTP 429 when exceeded):
  - pool changes: 10/min per user;
  - avatar uploads: 5/min per user;
  - 2FA confirmation and login challenge: 5/min each, counted separately.
- **Audit log:** `updatePool` locks the miner row (`lockForUpdate`), then saves the change and writes a `pool_audit_logs` row in one transaction. The row holds the user, miner, old and new URL, IP and time. Only real changes are logged. `user_id` and `miner_id` become `NULL` when the user or miner is deleted, so history survives. To query it:
  ```sh
  php artisan tinker --execute="dump(App\Models\PoolAuditLog::where('miner_id', 1)->latest('created_at')->get()->toArray());"
  ```
  or in SQL: `SELECT * FROM pool_audit_logs WHERE miner_id = 1 ORDER BY created_at DESC;`
- **Avatars:**
  - accepted: JPEG or PNG, up to 2 MB and 4000x4000;
  - the real type is detected from the file contents, then GD decodes it and re-encodes it as a new JPEG, which drops any appended code or metadata;
  - stored as `avatars/<uuid>.jpg` on the private disk (`storage/app/private`); the old file is deleted on re-upload and on account deletion;
  - served only to the logged-in owner, as `image/jpeg` with `X-Content-Type-Options: nosniff`.
- **TOTP two-factor authentication** (`pragmarx/google2fa`, inline SVG QR from `bacon/bacon-qr-code`):
  - enabling and confirming require a recent password confirmation; disabling and regenerating recovery codes require the current password;
  - the secret is stored with the `encrypted` cast;
  - at login, a 2FA user gets only a pending session state until a valid code or one of 8 hashed, single-use recovery codes is entered;
  - a used time window can't be replayed, and a +/-1 step drift is allowed;
  - users without 2FA log in as before.

## Part 2: Code review

See [CODE_REVIEW.md](CODE_REVIEW.md) for the list of problems in the two snippets and the fixed versions.

## Part 3: Deployment and backups

### Deploying on a fresh Ubuntu 24.04 server

1. **Access and firewall.** Create a non-root `deploy` user with an SSH key, disable root login and
   password login in `sshd_config`. UFW allows only OpenSSH, 80 and 443 (`ufw default deny incoming`).
   Enable `unattended-upgrades`, and optionally `fail2ban`.
2. **Software.** nginx, PHP 8.3-FPM (`mbstring xml curl mysql gd zip bcmath`), MySQL, Composer, Git.
   Create a database and a dedicated MySQL user with rights on that database only.
3. **App.** Clone to `/var/www/miner-manager` as `deploy`, then
   `composer install --no-dev --optimize-autoloader`. Build the assets (`npm ci && npm run build`).
   Production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, the MySQL credentials.
   Run `php artisan key:generate`, `migrate --force`, then `config:cache route:cache view:cache`.
4. **Permissions.** Code owned by `deploy`, group `www-data`. `.env` is `640`. Only `storage/` and
   `bootstrap/cache/` are writable by `www-data`; nothing else is.
5. **nginx.** `root` is `/var/www/miner-manager/public`. Only `index.php` is passed to PHP-FPM
   (`location = /index.php`), dotfiles are denied, and PHP is never executed from upload paths.
   Avatars are stored on the private disk and served through a controller, not through nginx.
6. **SSL.** `certbot --nginx` issues the certificate and sets up auto-renewal. HTTP redirects to
   HTTPS, HSTS is enabled. If the app sits behind a proxy or load balancer, configure Laravel's trusted
   proxies so the IP written to the audit log is the real client IP.

### Backups that the web server cannot read or delete

The goal: if the web server (the `www-data` user, or the app) is compromised, the attacker can neither
read the backups nor destroy them.

- **Separate identity.** Backups run as a root-owned systemd timer. The script and its credentials live
  in a root-only location (`chmod 600`), outside the app folder and unreadable by `www-data`.
- **What is backed up.** A `mysqldump --single-transaction` (using a read-only DB user), the private
  avatar storage, and the config needed to rebuild (not the code, which is in Git). Secrets from `.env`
  are kept in a password manager.
- **Encrypted and push-only, off the server.** `restic` writes encrypted snapshots to remote storage,
  for example S3 with **Object Lock** (or restic's REST server in `--append-only` mode). The credentials
  on the server can **add** data but cannot delete or overwrite old snapshots.
- **Deletion and pruning** happen from a separate trusted machine with different credentials that never
  touch the web server, so even a root compromise of the web server cannot remove the history.
- **Schedule and checks.** Daily backup, retention such as 7 daily, 4 weekly and 6 monthly. An alert if
  no new snapshot arrives in 26 hours, and a restore test into a scratch server every quarter, because a
  backup that has never been restored is not proven.

## Part 4: AI workflow

**Tools.** I used Claude Code (VS Code extension) to write most of the code, one small prompt at a
time. I also used Claude in the chat app to plan the order of work and to review its output. No other
AI tool was used.

**How I worked.** One feature per prompt ("do only this, then stop and list the files you changed"),
a read of every diff before accepting it, and one Git commit per step. For every security protection I
did a "break it" check: remove the protection, run the tests, and confirm that the matching test fails.
I ran this myself on the rate limit (removing `throttle:pool-change` made the 429 test fail) and had
Claude Code run it for the rest.

**One real example where the AI got something wrong.** Claude Code wrote a test that the session id
changes after a 2FA login (protection against session fixation). The test passed, but it also passed
when the protection was removed. The test client doesn't send the session cookie between requests, so
every request started with a new session id and the "id changed" check was always true. The break-it
check exposed it. Claude Code then fixed the test: it now sends the cookie explicitly and first proves
that a wrong code keeps the same id. It also showed that removing my extra `regenerate()` call breaks
nothing, because `Auth::login()` already regenerates the session.

**A second one.** I asked only for Breeze, a Miner model and a policy, but Claude Code also installed
Laravel Boost and generated extra files. I noticed the unrequested files in its summary and had them
removed. The starter's `CLAUDE.md` and `AGENTS.md` still told agents to install Boost, so I replaced
those blocks with short project notes.

**What I take from it.** AI output looks right and passes its own tests, so every test needs a failing
case, and anything the AI adds beyond the request needs a review. Its "all checks passed" reports are
not proof. The tests in this repo are.

## What I would improve with more time

- An owner-only audit log viewer, and shipping the log to append-only storage.
- Explicit trusted-proxy configuration, and rate limiting by IP as well as by user.
- A GitHub Actions workflow that runs the tests on every push.
- A confirmation email when 2FA recovery codes are regenerated, and a "trusted device" option.
- Virus scanning for uploads (ClamAV).

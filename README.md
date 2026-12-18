## Part 2 (code review):
 see [CODE_REVIEW.md](CODE_REVIEW.md).
 
# Miner Manager

A Laravel 13 app (Breeze, Blade) for managing your crypto miners and their stratum pool settings.

## Setup

### Requirements

- PHP 8.3+ (`composer.json` requires `^8.3`) with the **GD** extension (used to re-encode avatars)
- Composer
- MySQL (optional; SQLite is the default)
- Node.js 20.19+ or 22.12+ (required by Vite 8) and npm

### Install

```sh
composer install
cp .env.example .env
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
- **Pool URL validation:** one shared rule, `App\Rules\StratumPoolUrl`, for adding a miner and changing its pool: `stratum+tcp://` or `stratum+ssl://`, then `host:port` (port 1–65535). No spaces, credentials or paths, and at most 255 characters.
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
  - accepted: JPEG or PNG, up to 2 MB and 4000×4000;
  - the real type is detected from the file contents, then GD decodes it and re-encodes it as a new JPEG, which drops any appended code or metadata;
  - stored as `avatars/<uuid>.jpg` on the private disk (`storage/app/private`); the old file is deleted on re-upload and on account deletion;
  - served only to the logged-in owner, as `image/jpeg` with `X-Content-Type-Options: nosniff`.
- **TOTP two-factor authentication** (`pragmarx/google2fa`, inline SVG QR from `bacon/bacon-qr-code`):
  - enabling and confirming require a recent password confirmation; disabling and regenerating recovery codes require the current password;
  - the secret is stored with the `encrypted` cast;
  - at login, a 2FA user gets only a pending session state until a valid code or one of 8 hashed, single-use recovery codes is entered;
  - a used time window can't be replayed, and a ±1 step drift is allowed;
  - users without 2FA log in as before.

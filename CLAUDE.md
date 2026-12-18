# Project notes

Laravel 13, Breeze (Blade). SQLite by default locally, MySQL in production.

- Never edit `.env`. Ask before installing new packages.
- Run `php artisan test` after changes.
- Security rules: ownership checks go through `MinerPolicy`; uploads are re-encoded and stored on the private disk.

# Garba Pass Check-In

A small, local Navratri gate-desk demo built with PHP, SQLite, HTML and CSS. Issue a pass, enter its code at the gate, and see attendance update. A used code is rejected without counting the guest twice.

## Run it

Requirements: PHP 8.1 or newer with the `pdo_sqlite` extension enabled. No Composer packages or external services. On Windows, run these commands from PowerShell in the extracted project folder. If using XAMPP and PHP is not on your PATH, use `C:\xampp\php\php.exe` in place of `php`.

```sh
php -m
php -S 127.0.0.1:8000 -t public
```

Open **http://127.0.0.1:8000**. SQLite creates a local database in `storage/` on first launch; keep that directory writable. Only `public/` is served.

## Try the demo

1. Enter **GARBA-001**. The first attempt checks in the sample guest.
2. Enter it again. The app displays **Pass already used** and the attendance count stays the same.
3. Create a guest pass, copy the generated code, and check it in.
4. Search by guest name or code and filter the roster by arrival status.

Stop the server and delete the local demo database in `storage/` to return to the six sample passes. This permanently removes any entries you added to that local copy.

## Implementation notes

The schema enforces unique pass codes. The check-in uses one conditional SQLite update, so two requests for the same unused code can record only one admission. Form submissions use CSRF tokens, parameterized SQL, and redirects. Database files are outside the web root and ignored by Git.

This is a **local portfolio demo**, not a production ticketing system. There are no staff accounts, QR scanning, or payments. Do not expose it to the internet or enter real guest information.

## Test

On a fresh local database while the PHP server is running, run:

```sh
python tests/smoke.py http://127.0.0.1:8000
```

The smoke test modifies demo records. Run it against a disposable copy if you want to keep your existing demo data.

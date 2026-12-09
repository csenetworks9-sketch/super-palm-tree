# Event Management System

A PHP + MySQL web app (JSON API + built-in web interface) for running events across branches: create events, register
participants (Sri Lankan NIC numbers are validated and date of birth / gender are derived
automatically), and let branch staff log in with a password plus optional authenticator-app
(TOTP) two-factor login.

* **Admins** see and manage everything: all branches, all events, branches, event deletion.
* **Branch staff** only see and edit events (and their participants) belonging to their own branch.

## Requirements

* PHP 8.2+ with `pdo_mysql` and `openssl` (and `gd` if you want 2FA QR codes)
* MySQL 8 / MariaDB 10.5+
* [Composer](https://getcomposer.org/) (only needed for QR codes on the 2FA screen)

## Setup

```bash
# 1. dependencies (optional but recommended – enables server-side 2FA QR codes)
composer install

# 2. database
mysql -u root -p -e "CREATE DATABASE events CHARACTER SET utf8mb4"
mysql -u root -p events < database/schema.sql

# 3. configuration – use environment variables…
export DB_HOST=127.0.0.1 DB_NAME=events DB_USER=events_user DB_PASS='…'
export APP_KEY="$(php -r 'echo base64_encode(random_bytes(32));')"   # keep this secret and never change it
#    …or copy the values into config/database.local.php and config/app.local.php
#    (each returns an array with the same keys as config/database.php / config/app.php; git ignores them)

# 4. first admin account (asks for the password, hidden)
php bin/create-user.php --email=admin@example.com --name="Site Admin" \
    --role=admin --branch-code=HQ --branch-name="Head Office"

# 5. run it, then open http://localhost:8000 and sign in
php -S localhost:8000 -t public public/index.php
```

On Apache, point the document root at `public/` (best). If the host only lets you use the
repository root, the root `.htaccess` forwards everything to `public/`. On nginx use
`try_files $uri /index.php?$query_string;`.

`APP_KEY` encrypts each user's 2FA secret. Changing it later makes existing 2FA secrets
unreadable, so back it up.

## Web interface

Open the site's root URL (`/`) and sign in. No build step: the interface is one file,
`ui/app.html`, served by `public/index.php`.

* **Events** – filter by status, date and (admins) branch; create, edit, delete (admins).
* **Event page** – details plus the participant list: add, edit, remove / restore, export CSV.
  NIC numbers are validated and age / gender are filled in from the NIC.
* **Branches** – everyone can view; admins can add, edit and delete.
* **Customer lookup** – search a NIC to see every event that person has attended.
* **My account** – set up two-factor authentication (QR code + backup codes), turn it off,
  regenerate backup codes.

It works at a domain root or in a sub-folder, in light and dark mode, and on phones.
The page is sent with a strict Content-Security-Policy and renders all data as text.

## API

All requests and responses are JSON. Responses look like
`{"success": true, "message": "OK", "data": …}` or
`{"success": false, "message": "…", "errors": {…}}`. Authentication is a session cookie, so
call the API with credentials/cookies enabled. Routes work with or without an `/api` prefix.

| Method | Path | Who | Purpose |
|---|---|---|---|
| POST | `/auth/login` | public | `{email, password}` → logged in, or `requires_2fa: true` |
| POST | `/auth/2fa/verify` | pending login | `{code}` – 6-digit app code or a backup code |
| POST | `/auth/logout` | any | end session |
| GET | `/auth/me` | user | current user |
| POST | `/auth/2fa/setup` | user | start 2FA: returns `secret`, `uri`, `qr_url` (an image data URI) |
| POST | `/auth/2fa/confirm` | user | `{code}` → enables 2FA, returns one-time backup codes |
| POST | `/auth/2fa/disable` | user | `{password}` |
| POST | `/auth/2fa/backup-codes` | user | `{code}` → fresh backup codes |
| GET / POST | `/branches` | user / admin | list / create |
| GET / PUT / DELETE | `/branches/{id}` | user / admin / admin | |
| GET | `/events` | user | filters: `status`, `from`, `to` (YYYY-MM-DD), `branch_id` (admin only) |
| POST | `/events` | user | `RME_CODE`, `event_date`, `branch_id` (ignored for staff) + optional fields |
| GET / PUT | `/events/{id}` | user | own branch only (admin: any) |
| DELETE | `/events/{id}` | admin | refused if the event has participants |
| GET | `/events/{id}/participants` | user | `?include_removed=1` to include removed |
| POST | `/events/{id}/participants` | user | `CLIENT_NAME` required; `NIC` optional and validated |
| PUT | `/participants/{id}` | user | edit |
| DELETE | `/participants/{id}` | user | soft-remove |
| POST | `/participants/{id}/restore` | user | undo a removal |
| GET | `/customers/{nic}/events` | user | participation history for a NIC (staff: own branch only) |

## Tests

```bash
php tests/run.php
```

Covers NIC parsing, TOTP (including the RFC 6238 test vector), encryption and routing. These
need no database. The database-backed endpoints have not been run in CI – try them against
a scratch database first.

## Project layout

```
public/index.php    front controller + route table
ui/app.html         the web interface (single file, no build step)
core/               Router, Request, Response, Auth, Database, Model, Crypto, Totp, QrCode
controllers/        Auth, Branch, Event, EventData (participants)
models/             Branch, BranchUser, Event, EventData, NicData
config/             app.php, database.php (env vars or *.local.php override)
database/schema.sql tables
bin/create-user.php create admin/staff accounts from the command line
```

# Device sync and optional MySQL storage

The firmware source you build is `C:\Users\Mad\esphome`. The PHP source is in this
Android Studio project's `server` folder. Its `firmware/cloud_upload` directory
contains a matching uploader copy for distribution.

## What changed

Each device normally sends one `device-sync.php` request containing its fresh
readings, alert inputs, daily history/logs, and any pending settings reports.
The response contains a separate status and result for each operation. A failed
operation does not prevent the other operations from being processed.

The upload and companion handlers run in the same PHP process, without HTTP
requests back to the server. The Android app's existing URLs and response
formats remain available. Commands still require their existing boot nonce,
revision, expiry and device acknowledgement; sync does not grant new controls.

The uploader probes the new endpoint at startup and every five minutes. If it
is unavailable or unrecognized, it uses the existing individual endpoints.
Explicit user actions can produce an additional sync between normal snapshots.
TLS/network work remains on the background task, separate from RS485/CAN.
Batch responses are bounded at 16 KiB. Truncated/invalid responses cannot apply
commands or acknowledge archive transfers. Each batch has a 15-second timeout.

## Deploy sync first

1. Back up the existing public PHP files and private directory.
2. Upload the updated `private/backend.php`, `private/mysql-storage.php`, and
   `private/device-sync.php` outside the website document root, alongside the
   existing private PHP files. Keep configuration, tokens and Firebase signing
   credentials unchanged.
3. Upload the updated public files: `api.php`, `battery-settings.php`,
   `tracer-control.php`, `device-monitor.php`, `history.php`,
   `notification-preferences.php`, `equipment-preferences.php`, `device-test.php`.
   Upload public `device-sync.php` **last**.
4. Keep the usual private-directory path or set `PAWPOWER_PRIVATE_DIR` for the
   new sync route. Other routes retain their existing private-directory setting.
5. Compile and flash the normal module YAML files. No firmware URL/token changes
   are needed. After deployment, an already-running updated module may take up
   to five minutes to discover sync support.

MySQL is **not required** to deploy sync. Without private `database.php`, the
server continues using its existing JSON data files.

## Optional MySQL migration

Requires PHP's `pdo_mysql` extension and a dedicated empty MySQL/MariaDB database
using InnoDB. These are data-storage changes, not a change to the mail service.

The first migration stores each existing JSON state document in an indexed
MySQL row, preserving the existing application schema. This moves live readings,
history, settings, command queues and phone/widget registrations into MySQL;
it does not yet normalize individual minute readings into separate SQL columns.
`config.php` and the Firebase signing-key file remain private files.

1. Back up the private directory. Create an empty PawPower database and a user
   with access to that database in cPanel. Install `private/mysql-schema.sql`,
   `private/migrate-mysql.php` and `private/test-mysql.php` beside the backend.
2. Copy `private/database.php.example` to **`database.pending.php`** in the private
   directory, enter the database details there, and restrict its permissions.
   Never publish or commit that file. The pending filename does not enable MySQL.
3. In the hosting shell, change into the private directory and run:

   ```sh
   php migrate-mysql.php --check
   php migrate-mysql.php --pause
   php migrate-mysql.php --import
   php migrate-mysql.php --verify
   php test-mysql.php
   ```

   `--pause` returns a temporary maintenance response to the app/devices/cron.
   Import refuses a nonempty destination, runs transactionally, compares imported
   records, and never deletes the source JSON files. If a step fails, do not
   activate MySQL; resolve the failure or resume the unchanged JSON backend.
4. After all checks pass, rename `database.pending.php` to **`database.php`** and
   run `php migrate-mysql.php --resume`. A configured database failure returns an
   error rather than silently writing to stale JSON files. Retention cleanup now
   removes expired database rows instead of deleting the preserved JSON backups.
5. Verify both modules, Android readings/history, phone alerts, and a settings
   round trip on the deployed server before considering the migration complete.

For rollback after MySQL has accepted new data, pause storage and run
`php migrate-mysql.php --export`. It makes a private `mysql-export-*` directory
with a consistent current snapshot. Restore those JSON files, disable
`database.php`, and resume. Simply switching back to the original JSON backups
would lose changes made since the migration.

## Validation

`node server/run-sync-tests.mjs` tests device/app token separation, HTTPS,
batch validation, upload/history/alert persistence, Android's legacy read API,
partial failures, command delivery/acknowledgement, and maintenance behavior.
The existing PHP fixture suites also cover settings, notifications, history,
logs, widgets and Tracer controls. `php test-mysql.php` is the separate check
against the real hosting database; no live MySQL migration was performed locally.

# AgroNAT company workspace

A Laravel 13 application with PostgreSQL, Blade views, and a small Vite JavaScript bundle. Appwrite and React are not required at runtime.

## Included

- Shared daily board for Production, Operations, and Sales. Every approved staff account can view all three departments.
- Approved staff and HODs update their own department records. Daily attendance and hourly schedule assignments are restricted to the designated staff accounts. Admin manages access and reports.
- Department staff setup: staff number, name, designation, phone numbers, email, work location, active status, and inclusion in attendance.
- Admin and HODs can view contact details across all company departments. Ordinary staff see basic directory information.
- Individual profiles, profile photos, account requests, Admin approval, department assignment, and personal password changes.
- Department comments from Admin/HODs with unread in-app notifications.
- Private direct messages, group chats, and protected image/document uploads. Only conversation participants can access messages and attachments.
- Separate seven-day Production, Sales and Operations forecasts, staff schedules, island requests/communications/prices, distribution centre inventory and sales, monthly sales charts, autosaving and optimistic locking.
- Phone-friendly cards, touch controls, bottom navigation, and an installable mobile web app (PWA). Private pages and files are not cached offline.
- Desktop tables and mobile cards, light/dark mode, and staff installation guides for iPhone/iPad and Android.

## Local setup

Requires PHP 8.4+ with PostgreSQL/XML/ZIP/mbstring extensions, Composer, Node 22+, and PostgreSQL. The Docker image uses PHP 8.5 and the supplied database uses PostgreSQL 17.

```bash
cp .env.example .env
composer install
php artisan key:generate
npm ci
npm run build
```

Configure private PostgreSQL credentials and the four bootstrap account passwords in `.env`. Start the supplied development database if desired:

```bash
docker compose up -d db
php artisan migrate
php artisan warehouse:accounts
php artisan serve --host=127.0.0.1 --port=8083
```

The database forwards to host port 15440 by default. The full Docker application is available at `http://localhost:8082`:

```bash
docker compose up --build -d app reverb scheduler queue
```

See [DEPLOYMENT.md](DEPLOYMENT.md) for DevOps instructions and company PostgreSQL hosting.

## Accounts and staff import

Bootstrap accounts are `admin`, `production`, `operations`, and `sales`. Department bootstrap accounts are HODs. Provisioning never resets an existing password.

Staff may create a profile through `/register`, but cannot enter the workspace until Admin approves their role and department under **Access**. Registration and profile forms cannot grant their own privileges.

To import the company contact spreadsheet, set `STAFF_INITIAL_PASSWORD` privately and run:

```bash
php artisan warehouse:import-staff '/private/path/staff-contact-list.xlsx' --dry-run
php artisan warehouse:import-staff '/private/path/staff-contact-list.xlsx'
```

The importer preserves actual staff numbers and pads them to at least four digits: staff 2 becomes username `0002`, not a newly assigned sequential number. Unique full names also work at login; the staff number is recommended. Existing accounts/passwords are skipped. Imported users are approved Staff; Admin assigns HOD/Admin roles separately.

Names, designations, phone numbers (including multiple numbers), departments, and work locations are imported. All staff remain in the directory; records whose Work Location is `Warehouse` are initially included in daily attendance. HODs can change that checkbox per staff record. Corporate departments are supported without adding extra columns to the three-department operational board.

Keep source spreadsheets, generated databases, private files and initial passwords out of Git. The owner-authorized StaffSeeder contains the deployment snapshot of staff profiles; passwords and login tokens are excluded.

## Migration from the earlier Appwrite version

The one-time importer reads a private Appwrite environment file and creates missing SQL records. Existing SQL records and the Appwrite source are preserved:

```bash
php artisan warehouse:import-appwrite --source=/private/path/appwrite.env --dry-run
php artisan warehouse:import-appwrite --source=/private/path/appwrite.env
```

The developer machine's previous connection settings are retained in the ignored `.env.appwrite.local`. Existing daily board snapshots have a migration path; no Appwrite server is needed after migration.

## Verification

Tests use an isolated PostgreSQL database, not SQLite. Prepare a separate test database and private `.env.testing` matching your connection:

```bash
createdb agronat_warehouse_test
php artisan test
npm run build
npm test
vendor/bin/pint --dirty --format agent
```

## Archiving

Daily task boards start fresh by date while staff profiles persist. Automatic historical archiving is disabled until its policy is confirmed. Setting `WAREHOUSE_ARCHIVE_AFTER_DAYS=21` marks boards older than 21 days as archived; it never deletes boards, staff, comments, messages, or files. Check a dry run first:

```bash
php artisan warehouse:archive --days=21 --dry-run
```

## Current limits

Messages and in-app alerts update through authenticated Reverb WebSockets, with polling as a fallback. Device Web Push is available after server key configuration, a running queue worker, and device permission. Uploads are limited to five files per message and 10 MB per file. Use HTTPS for installation and secure sessions on staff devices. The PWA provides a static offline notice; editing and viewing live private data need a connection.


## Deployment data, passwords and admin reports

Docker startup seeds the 200 exported staff profiles and promotes staff 0406, 0402, 0227, 0399, 0300 and 0400 to Admin without resetting passwords. `php artisan db:seed --force` runs the same account/staff/admin setup on a native deployment. New imported/shared accounts must change their initial password before entering the workspace. Existing passwords matching the configured initial passwords are flagged by the migration; already changed passwords are preserved.

The Admin dashboard shares instructions with selected departments, records each department's completion, and notifies active admins including 0400. It reports recorded monthly staff attendance and sales by selected year/location, including highest and lowest recorded months. Missing attendance is not treated as absent; missing sales months are not treated as zero. Historical name changes can appear as separate recorded names because legacy attendance snapshots contain names rather than stable staff identifiers.

Voice/video calling uses the existing Laravel/Reverb/WebRTC stack and a self-hosted Coturn relay. See DEPLOYMENT.md for Ubuntu/macOS setup, temporary TURN credentials, Web Push, local network requirements and the rollout test matrix. No media recordings are stored. Active calls can be minimized while same-origin application pages load inside the persistent call host; full refresh, closing the host tab, signing out, or a mobile OS suspending the app can end a call.

`composer run dev` starts the local PHP/Vite servers, Reverb, database queue worker and scheduler together. Configure the Reverb credentials in the private environment first. Use `npm test` for the service-worker and call-client tests.

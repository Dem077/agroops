# DevOps handover — Laravel + PostgreSQL

Deploy branch `laravel-conversion`. Earlier `main` and `backup/vercel` versions used Appwrite; this branch replaces that runtime with Laravel and PostgreSQL.

## Runtime and architecture

- PHP 8.4+; supplied image uses PHP 8.5 with `pdo_pgsql`, XML/DOM, ZIP and mbstring support.
- PostgreSQL; development/container baseline is PostgreSQL 17.
- Composer production dependencies, Node 22+ for building assets.
- Web root must be `public/`, never the repository root.
- Persistent writable `storage/` for private chat files, avatars, and logs.
- PostgreSQL stores users, sessions, cache, profiles, staff contacts, versioned boards, comments, messages, and notifications.
- A Laravel scheduler runs archiving when enabled. No Appwrite account, browser API key, Vercel account, or external queue is required for normal operation.

Notifications currently use synchronous database delivery; no mail/SMS/push service is configured. Messaging uses authenticated Reverb WebSockets, with polling as a fallback.

## Configure the server

Clone the repository and select the Laravel branch:

```bash
git clone --branch laravel-conversion https://github.com/shiyanax/agrowarehouse.git
cd agrowarehouse
cp .env.production.example .env
chmod 600 .env
```

Set privately:

```dotenv
APP_NAME="AgroNAT Daily Board"
APP_ENV=production
APP_DEBUG=false
APP_KEY=<stable-generated-application-key>
APP_URL=https://board.company.example
APP_TIMEZONE=Indian/Maldives

DB_CONNECTION=pgsql
DB_HOST=<company-postgres-host>
DB_PORT=5432
DB_DATABASE=agronat_warehouse
DB_USERNAME=<dedicated-app-user>
DB_PASSWORD=<private-database-password>

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
QUEUE_CONNECTION=database

ADMIN_PASSWORD=<private-bootstrap-password>
PRODUCTION_PASSWORD=<private-bootstrap-password>
OPERATIONS_PASSWORD=<private-bootstrap-password>
SALES_PASSWORD=<private-bootstrap-password>
STAFF_INITIAL_PASSWORD=<private-starting-password-for-new-imported-staff>
WAREHOUSE_ARCHIVE_AFTER_DAYS=0
```

Use a dedicated database and database user. If your company PostgreSQL service requires TLS, configure `DB_SSLMODE` according to that service; the connection configuration supports it. Keep `APP_KEY` stable and backed up because it protects encrypted sessions and application data. Never generate a new key during each deployment.

## Option A: existing company PostgreSQL + PHP hosting

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan key:generate
npm ci
npm run build
php artisan migrate --force
php artisan warehouse:accounts
php artisan config:cache
php artisan view:cache
```

Run `key:generate` only on the first installation when no key exists. Run database migrations against the intended dedicated PostgreSQL database. Bootstrap provisioning skips existing accounts and does not reset their passwords.

Point the host's PHP-FPM/Nginx or Apache virtual host at `/path/to/agrowarehouse/public`. Give the web process write access to `storage` and `bootstrap/cache`. Serve HTTPS through your standard certificate and renewal process. Route Laravel requests through `public/index.php` and allow static `public/build` assets.

Set PHP `upload_max_filesize=10M`, `post_max_size=64M`, and `max_input_vars=10000`. Align reverse-proxy request limits with the attachment limits. Do not expose `storage/app/private` through a static file alias or `storage:link`; downloads must pass Laravel authentication and conversation membership checks.

For the scheduler, install one cron entry for the application owner:

```cron
* * * * * cd /path/to/agrowarehouse && php artisan schedule:run >> /dev/null 2>&1
```

Use the installed PHP binary's absolute path if needed. Do not also run `schedule:work` for the same deployment.

## Option B: bundled Docker + PostgreSQL

The supplied Compose file includes `db`, `app`, and `scheduler`, with persistent PostgreSQL and private storage volumes. Fill `.env`, generate `APP_KEY` once using PHP/Composer or an approved application-key generation process, then:

```bash
docker compose up --build -d app scheduler
docker compose ps
curl --fail http://127.0.0.1:8082/up
```

The image entrypoint discovers packages, migrates the database, creates missing bootstrap accounts, and caches configuration before starting Apache. The scheduler uses the same application image and private storage volume.

The frontend binds only to `127.0.0.1:8082`, and PostgreSQL forwards only to host loopback port 15440. Put the app behind the host's HTTPS reverse proxy. Staff must use the server hostname, not their own `localhost`.

If using the company's existing PostgreSQL instead, omit the bundled `db` service and remove its dependency in a site-specific Compose override. Set the app and scheduler connection environment to the existing host, port, database and credentials; the supplied app environment currently overrides `DB_HOST=db` and `DB_PORT=5432`, so change both services explicitly. Confirm network reachability from the containers.

Do not use `docker compose down -v` during routine updates: it removes persistent data volumes.

## Bootstrap and individual access

- `admin` manages all departments and user access.
- `production`, `operations`, and `sales` are the initial department HOD accounts.
- Individual profiles created at `/register` remain pending until Admin assigns a department and Staff/HOD/Admin role in **Access**.
- Staff can view all operational boards and use messaging. HODs manage only their assigned department's board/staff. Admin manages everything.
- Admin/HODs can view all staff contact details. Ordinary staff see basic directory information.
- All approved users can read department discussions, but only Admin/HODs can post. A comment notifies the target department's HOD(s) and Admin, excluding the author.
- Direct/group chats and their files are visible only to participants, including when the nonparticipant is Admin.

Shared bootstrap passwords come from the private environment. Individual imported staff use the initial password supplied privately by the application owner; users can change it from Profile. Passwords are hashed. No default password is committed to Git.

## Import the staff spreadsheet

Put the spreadsheet in a private location, not `public/` and not Git. Set the approved initial password in `STAFF_INITIAL_PASSWORD` and run:

```bash
php artisan warehouse:import-staff '/private/path/staff-contact-list.xlsx' --dry-run
php artisan warehouse:import-staff '/private/path/staff-contact-list.xlsx'
```

Real staff numbers become padded usernames (`2` → `0002`); numbers are not reassigned sequentially. The importer maps department aliases, preserves multiple phone numbers, creates approved Staff accounts/contact records, and skips existing accounts without resetting passwords. Admin grants HOD/Admin roles afterward.

All company departments are retained in the staff directory. Only imported records marked `Warehouse` in Work Location initially enter the operational attendance roster. HODs can change attendance inclusion in the staff editor. Review these settings with the company before using attendance operationally.

The XLSX reader uses PHP ZIP/XML; Python is not required on the deployed server. Existing source files remain untouched.

## Import earlier Appwrite data

If historical data must move, supply the old private endpoint/project/API-key settings in a file outside the web root, then run the documented dry-run/import command in README. The importer reads department-split records first, falls back to older shared snapshots, preserves attendance/assignments and dated forecasts, and never overwrites an existing SQL record or deletes source data.

The Git repository does not contain live users, staff lists, contact details, boards, or private attachments. Deploying code alone does not migrate them.

## Mobile and PWA

The manifest and service worker support installation from a modern phone browser on HTTPS. On iPhone use Safari's Share → Add to Home Screen; Chromium browsers may offer **Install app**. This is an installable web app, not an App Store/Play Store binary.

Small screens use touch-sized fields, card layouts and navigation. Private board pages, profiles, APIs, messages and files are not cached offline. The service worker caches only public assets and an offline notice. Use a real phone to check keyboard, date/time pickers, file/photo selection, safe areas and installation before rollout.

## Archiving / three-week freshness

The precise reset policy has not been confirmed. `WAREHOUSE_ARCHIVE_AFTER_DAYS=0` keeps automation disabled. If the owner approves retaining history and marking old daily boards archived, set `21` and inspect `php artisan warehouse:archive --days=21 --dry-run`. The scheduler runs the idempotent archival command daily at 00:05 in `APP_TIMEZONE`.

This does not delete staff, contacts, chat files, messages, comments, or boards. A destructive purge or clearing current tasks would require a separately agreed policy. Daily boards already start fresh by date.

## Backups and releases

Back up PostgreSQL, `storage/app/private`, the stable `APP_KEY`, and deployment secrets. Test restoring the database and files together in an isolated environment. Preserve ownership and file permissions.

Before releases, record the deployed Git SHA and take a backup. Build new assets, install locked dependencies, migrate, refresh config/view caches, and restart long-running processes. For Docker, rebuild/recreate `app` and `scheduler` using the same image version. Rollback must account for schema changes; reverting code does not roll back the database automatically.

## Acceptance checks

1. `/up` and login load on HTTPS; debug output is off.
2. Staff numbers and unique full names work for imported accounts; personal password changes work.
3. Newly registered accounts cannot enter boards/messages until Admin approval; users cannot grant themselves privileges.
4. All approved staff can read all three boards; only department HOD/Admin can save each section. Stale versions return a conflict rather than overwrite another device.
5. Staff contacts, work locations and attendance inclusion are correct; removing/inactivating staff preserves history.
6. Seven actual dates appear in the arrivals schedule, including week/month boundaries; saved arrivals survive refresh.
7. Admin/HOD comments generate notifications for the right recipients. Reading one account's notification cannot mark another account's notification as read.
8. Direct/group messages and file uploads work; nonparticipants cannot open chat URLs, poll messages or download attachments.
9. Phones have usable touch controls and can install the app; private data is not available through the offline cache.
10. TV view is readable at the actual display resolution and desired roster size.
11. The isolated PostgreSQL test suite and production asset build pass.

Official deployment guidance: https://laravel.com/php/docs/13.x/deployment


## Staff voice calls

Voice calls use browser WebRTC audio. PostgreSQL holds participant-only signaling data; audio travels directly between the two browsers or through your configured TURN relay and is not recorded by this app. Only approved, active staff may call. Both staff must keep the app open; presence expires after 70 seconds without a heartbeat. Ringing calls expire after 45 seconds; abandoned active calls expire after 90 seconds without either participant's heartbeat. The app does not ring a closed mobile app or provide background push calling.

Microphone access requires HTTPS on the company hostname (localhost is allowed for development). Plain HTTP over a local server IP cannot enable microphone access. Test microphone permission, answering, mute, hangup and mobile audio playback on two separate staff devices before rollout.

For calls across networks or restrictive firewalls, set `WEBRTC_ICE_SERVERS` privately to a JSON array of company STUN/TURN settings. Example shape (replace every value):

```dotenv
WEBRTC_ICE_SERVERS='[{"urls":"stun:stun.company.example:3478"},{"urls":"turns:turn.company.example:5349","username":"staff-call-user","credential":"replace-privately"}]'
```

Do not commit relay credentials. These client relay credentials are necessarily delivered to authenticated browsers; use scoped TURN access and rotate credentials according to company policy. An empty array supports direct connections where the network permits them; it does not guarantee calling across different networks. After changing these settings, recreate app/scheduler containers or refresh Laravel's configuration cache for a conventional deployment.

## Instant messaging with WebSockets

Messaging uses Laravel Reverb and Laravel Echo. Each approved staff account authenticates a private `staff.{id}` channel for message/call updates and joins the authenticated `staff.online` presence channel. Updates are broadcast after the database transaction commits. Message text, attachments and call descriptions are retrieved through the existing authenticated membership-protected endpoints. Polling remains a fallback during a socket outage.

Generate separate random `REVERB_APP_KEY` and `REVERB_APP_SECRET` values privately; the key is public to clients, while the secret must remain server-only. Set `BROADCAST_CONNECTION=reverb`. Docker Compose includes a persistent Reverb process on loopback port `8084`; run `docker compose up -d --build app reverb scheduler`. Laravel publishes internally to `reverb:8084`. Local browsers connect to `localhost:8084`.

On the hosted company domain, set these public connection settings in `.env`:

```dotenv
REVERB_PUBLIC_HOST=warehouse.company.example
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
REVERB_ALLOWED_ORIGINS=warehouse.company.example
```

Allowed origins are hostnames without schemes or ports. Keep Reverb's server-facing `REVERB_HOST`, `REVERB_PORT`, and `REVERB_SCHEME` set to the internal service address; Compose sets them for the app. Proxy the public WebSocket path through your HTTPS server (inside its existing server block):

```nginx
location /app/ {
    proxy_pass http://127.0.0.1:8084;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 120s;
}
```

Do not expose Reverb's server publishing API (`/apps/`) publicly. For a conventional PHP deployment, supervise `php artisan reverb:start --host=127.0.0.1 --port=8084` alongside the web app. Recreate containers or refresh the config cache/restart Reverb after environment changes. The client receives its public connection settings at runtime, so changing the public hostname does not require rebuilding JavaScript. The chat sidebar displays **Live** after its authenticated socket subscription succeeds.


## PWA rollout for iPhone and Android

The repository is ready for deployment as a browser-installed app. No App Store or Play Store submission is required. DevOps supplies the real domain, TLS certificates, private environment values and persistent hosting; no public deployment is performed by local development.

1. Use `.env.production.example` as the production template. Replace `warehouse.company.example` everywhere with the staff hostname. Generate and retain a stable `APP_KEY`; set private database, bootstrap and Reverb credentials. Keep `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`.
2. Put the loopback-bound application behind HTTPS. `docker/nginx.conf.example` is a host-Nginx example for Laravel and WSS on one hostname. Edit certificate paths and hostname, validate with `nginx -t`, then apply through your normal release process. Firewall the database and Reverb publishing API from the public internet.
3. Set `TRUSTED_PROXIES` to only the reverse proxy addresses or CIDRs as seen by Laravel. For host Nginx proxying into Docker this is often the Compose network gateway, not `127.0.0.1`. Obtain the actual address from the deployed network; do not use `*`. For a direct non-proxied PHP host, leave it empty. This preserves the correct HTTPS request scheme for session cookies and generated links.
4. Build with `npm ci && npm run build` (or use the supplied Docker build). Publish `public/build/` atomically with the application, including **`pwa-version.js`**. This generated file identifies the CSS/JS build; the service worker checks it without an HTTP cache. Never deploy just the PHP changes while omitting the asset build. Keep the previous release available for rollback.
5. Run `docker compose up -d --build app reverb scheduler` and verify `/up`, `/login`, `/manifest.webmanifest`, `/sw.js` and `/build/pwa-version.js` on the HTTPS hostname. The manifest must be JSON, both scripts JavaScript, and all must return HTTP 200 rather than a login page or SPA fallback. Serve `sw.js`, `pwa-version.js` and the manifest with `Cache-Control: no-cache, must-revalidate`. Apache rules are included in `public/.htaccess`; reproduce them on conventional Nginx/PHP hosting. Do not let an upstream CDN override these rules.
6. Share the HTTPS link with staff. **Install AgroNAT** appears on login and in the avatar menu. A dismissible mobile banner leads to the guide. Android uses the browser install prompt when available; iPhone/iPad instructions guide staff through Safari → Share → Add to Home Screen. Installed standalone apps hide installation prompts. No automatic installation or permission grant occurs.
7. Test installation on real iPhone and Android devices. Confirm the icon, standalone launch, safe-area/bottom navigation, login, device keyboard, table-to-card layouts, light/dark preference, realtime messages and two-device microphone/calling permissions. Returning users may need to sign in after installing, depending on browser/session handling.

### Updates and offline behaviour

Each production asset build generates a different worker build version when the assets change. An installed client checks for updates on navigation, returning to the app and reconnection. A waiting update offers **Refresh app** and **Update later**. Refresh first saves board changes and refuses to proceed during a call or while a non-autosaved message/form has edits. It does not silently reload a staff member’s work. Other open tabs are not force-reloaded.

Only public static files and hashed CSS/JS are cached. Private boards, staff contacts, authenticated API responses, chat messages, avatars and attachments are never cached by the worker. A disconnected navigation shows a public offline page. Offline editing/sync and background push notifications are not included. Calls require the app to remain open; production cross-network calls also need tested STUN/TURN configuration.

Before release run:

```bash
php artisan test --compact
npm run build
npm run test:pwa
vendor/bin/pint --dirty --format agent
```

Check the deployed script headers, install on both phone platforms, release a second asset build and confirm **Refresh app** appears. Enter an unsent message and confirm refresh is blocked; finish/discard it normally, then refresh and confirm the new build loads. Confirm offline fallback contains no staff information. Back up PostgreSQL, private storage and the stable application key before migrations or releases.

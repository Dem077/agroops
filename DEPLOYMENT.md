# DevOps handover — Laravel + PostgreSQL

Deploy branch `warehouse-import` from `https://github.com/Dem077/agroops.git`. This is the Laravel/PostgreSQL application. Earlier Appwrite code remains in Git history for reference.

## Runtime and architecture

- PHP 8.4+; supplied image uses PHP 8.5 with `pdo_pgsql`, XML/DOM, ZIP and mbstring support.
- PostgreSQL; development/container baseline is PostgreSQL 17.
- Composer production dependencies, Node 22+ for building assets.
- Web root must be `public/`, never the repository root.
- Persistent writable `storage/` for private chat files, avatars, and logs.
- PostgreSQL stores users, sessions, cache, profiles, staff contacts, versioned boards, comments, messages, and notifications.
- A Laravel scheduler runs archiving when enabled. No Appwrite account, browser API key, Vercel account, or external queue is required for normal operation.

Database notifications appear immediately in the app; Web Push additionally delivers device notifications after VAPID keys, queue workers and device permission are configured. Messaging and calling use authenticated Reverb WebSockets, with polling as a fallback.

## Configure the server

Clone the application repository:

```bash
git clone --branch warehouse-import https://github.com/Dem077/agroops.git
cd agroops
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
php artisan db:seed --force
php artisan config:cache
php artisan view:cache
```

Run `key:generate` only on the first installation when no key exists. Run database migrations against the intended dedicated PostgreSQL database. Bootstrap provisioning skips existing accounts and does not reset their passwords.

Point the host's PHP-FPM/Nginx or Apache virtual host at `/path/to/agroops/public`. Give the web process write access to `storage` and `bootstrap/cache`. Serve HTTPS through your standard certificate and renewal process. Route Laravel requests through `public/index.php` and allow static `public/build` assets.

Set PHP `upload_max_filesize=10M`, `post_max_size=64M`, and `max_input_vars=10000`. Align reverse-proxy request limits with the attachment limits. Do not expose `storage/app/private` through a static file alias or `storage:link`; downloads must pass Laravel authentication and conversation membership checks.

For the scheduler, install one cron entry for the application owner:

```cron
* * * * * cd /path/to/agroops && php artisan schedule:run >> /dev/null 2>&1
```

Use the installed PHP binary's absolute path if needed. Do not also run `schedule:work` for the same deployment.

## Option B: bundled Docker + PostgreSQL

The supplied Compose file includes `db`, `app`, and `scheduler`, with persistent PostgreSQL and private storage volumes. Fill `.env`, generate `APP_KEY` once using PHP/Composer or an approved application-key generation process, then:

```bash
docker compose up --build -d app reverb scheduler queue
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
- All approved staff can view operational boards and update their own department records. Attendance and daily assignments remain restricted to staff 0098/0092 (Production), 0187 (Sales) and 0042 (Operations). HOD/Admin retain staff-directory management. Admin also has instructions and statistics.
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

The owner-authorized StaffSeeder contains 200 exported staff profiles and account identities, excluding passwords and tokens. Startup uses STAFF_INITIAL_PASSWORD for new accounts and preserves existing passwords. AdminStaffSeeder promotes the six requested admin accounts. Daily board snapshots, existing messages and private attachments are not part of the staff seed and need a database/storage migration if required.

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



## Instant messaging with WebSockets

Messaging uses Laravel Reverb and Laravel Echo. Each approved staff account authenticates a private `staff.{id}` channel for message/call updates and joins the authenticated `staff.online` presence channel. Updates are broadcast after the database transaction commits. Message text, attachments and call descriptions are retrieved through the existing authenticated membership-protected endpoints. Polling remains a fallback during a socket outage.

Generate separate random `REVERB_APP_KEY` and `REVERB_APP_SECRET` values privately; the key is public to clients, while the secret must remain server-only. Set `BROADCAST_CONNECTION=reverb`. Docker Compose includes a persistent Reverb process on loopback port `8084`; run `docker compose up -d --build app reverb scheduler queue`. Laravel publishes internally to `reverb:8084`. Local browsers connect to `localhost:8084`.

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
5. Run `docker compose up -d --build app reverb scheduler queue` and verify `/up`, `/login`, `/manifest.webmanifest`, `/sw.js` and `/build/pwa-version.js` on the HTTPS hostname. The manifest must be JSON, both scripts JavaScript, and all must return HTTP 200 rather than a login page or SPA fallback. Serve `sw.js`, `pwa-version.js` and the manifest with `Cache-Control: no-cache, must-revalidate`. Apache rules are included in `public/.htaccess`; reproduce them on conventional Nginx/PHP hosting. Do not let an upstream CDN override these rules.
6. Share the HTTPS link with staff. **Install AgroNAT** appears on login and in the avatar menu. A dismissible mobile banner leads to the guide. Android uses the browser install prompt when available; iPhone/iPad instructions guide staff through Safari → Share → Add to Home Screen. Installed standalone apps hide installation prompts. No automatic installation or permission grant occurs.
7. Test installation on real iPhone and Android devices. Confirm the icon, standalone launch, safe-area/bottom navigation, login, device keyboard, table-to-card layouts, light/dark preference, realtime messages and two-device microphone/calling permissions. Returning users may need to sign in after installing, depending on browser/session handling.

### Updates and offline behaviour

Each production asset build generates a different worker build version when the assets change. An installed client checks for updates on navigation, returning to the app and reconnection. A waiting update offers **Refresh app** and **Update later**. Refresh first saves board changes and refuses to proceed during a call or while a non-autosaved message/form has edits. It does not silently reload a staff member’s work. Other open tabs are not force-reloaded.

Only public static files and hashed CSS/JS are cached. Private boards, staff contacts, authenticated API responses, chat messages, avatars and attachments are never cached by the worker. A disconnected navigation shows a public offline page. Offline editing/sync is not included. Background Web Push requires the setup below and browser support. Voice/video calls need a live app page, camera/microphone permission and tested STUN/TURN configuration; mobile operating systems can suspend a background browser call.

Before release run:

```bash
php artisan test --compact
npm run build
npm test
vendor/bin/pint --dirty --format agent
```

Check the deployed script headers, install on both phone platforms, release a second asset build and confirm **Refresh app** appears. Enter an unsent message and confirm refresh is blocked; finish/discard it normally, then refresh and confirm the new build loads. Confirm offline fallback contains no staff information. Back up PostgreSQL, private storage and the stable application key before migrations or releases.

## Staff seed, first-login passwords and admin reporting

Startup runs `warehouse:accounts`, `StaffSeeder`, then `AdminStaffSeeder`. These operations preserve existing passwords and profile records. Native deployments should run `php artisan db:seed --force` after migrations. Staff 0406, 0402, 0227, 0399, 0300 and 0400 are promoted to Admin. Keep `STAFF_INITIAL_PASSWORD` set privately for newly created staff accounts.

New shared/imported accounts require a password change at first login. The migration flags existing accounts whose stored password still matches the configured initial staff/bootstrap password. Already changed passwords are preserved. If an old deployment used a different initial password, flag the relevant accounts through a reviewed database change; the application cannot recover a plaintext password from its hash. Users must supply their current password and choose a different password of at least eight characters before accessing boards, messages, calls or API routes. Registration users already choose their own password.

`/admin/dashboard` is restricted to Admin. Instructions can target any of the three departments and appear on the corresponding dashboards. A department employee can complete only their own department's part; completion is idempotent and notifies active admins, including staff 0400. Attendance counts only saved P/A/L/S/O records, not unrecorded days; conflicting duplicate rows are excluded. Older snapshots identify staff by department and name, so a historical rename may appear separately. Monthly sales can be filtered by year and main/centre scope. Highest/lowest exclude months with no entries but include recorded zero sales; recorded days are shown to expose partial months. Main sales and centre sales are not added together automatically because that can double-count revenue.

## Device Web Push and in-app alerts

The approved `minishlink/web-push` v11 library sends standard encrypted browser push. No paid notification API is used. Database notifications, the in-app toast and unread badges work without Web Push configuration. Device push additionally needs HTTPS, permission, a service worker, outbound HTTPS to the browser's push service and a queue worker.

Generate keys **once on a trusted administration terminal**:

```bash
php artisan warehouse:push-keys
```

Save the generated `WEBPUSH_PUBLIC_KEY` and `WEBPUSH_PRIVATE_KEY` in the private server environment. Set `WEBPUSH_SUBJECT` to a real HTTPS company URL or a monitored `mailto:` contact. Keep the keys stable across releases; never commit the private key or print it into shared build logs. Recreate the app and queue containers after changing environment values. For native hosting, refresh the config cache and restart the queue worker.

Run `docker compose up -d --build app reverb scheduler queue`. Native Ubuntu hosting can use `docker/supervisor.conf.example`: replace paths/PHP binary, then `sudo supervisorctl reread`, `sudo supervisorctl update`, and `sudo supervisorctl restart agronat-queue`. Do not run both cron scheduling and the supervised scheduler. Failed notifications can be inspected with `php artisan queue:failed` and retried after correcting the problem. Expired browser subscriptions are removed automatically; temporary delivery errors are retried.

Staff select **Enable notifications** in the account menu or Notifications page. On iPhone/iPad, use the installed Home Screen app and supported iOS/iPadOS; browser/device notification settings must permit alerts. Background delivery depends on the device OS and browser service and cannot be guaranteed when force-quit, battery restricted, offline, or blocked by the user. Signing out removes this device's subscription. Subscriptions are authenticated, constrained to supported browser push service hosts, and reassigned to the current signed-in user on a shared device. Private pages/messages/files are never added to the offline cache.

## Self-hosted voice and video: Ubuntu Coturn

The application uses its existing `voice_calls` table, extended with call type, timestamps and duration, instead of introducing a duplicate calls store. Existing `callee_id` is the receiver. Statuses are `initiated`, `ringing`, `accepted`, `rejected`, `missed`, `busy`, `ended` and `failed`; the initial transaction records initiation and emits `CallInitiated` before transitioning to ringing. No audio/video recordings are stored. SDP and candidate signals are authenticated, participant-only and cleared on termination. Each user can be in one ringing/accepted call at a time. Busy attempts are retained in the caller's history.

Named signaling events (`CallInitiated`, `CallRinging`, `CallAccepted`, `CallRejected`, `CallEnded`, `CallMissed`, `WebRTCOffer`, `WebRTCAnswer`, `IceCandidate`) use each participant's private Reverb channel. They carry call IDs/status, not media or SDP. Descriptions/candidates are fetched through participant-protected Laravel routes. Reverb's authenticated presence joining/leaving provides user-online/offline transitions. Polling and database heartbeats remain enabled during signaling/reconnection. SDP line endings are preserved.

1. Give the TURN server a reachable public hostname and IP. It may share the application host; TURN is a separate TCP/UDP service and must not be routed through an HTTP Nginx location. Install Ubuntu's maintained Coturn package:

   ```bash
   sudo apt update
   sudo apt install coturn
   ```

2. Copy `docker/coturn.conf.example` to `/etc/turnserver.conf`. Replace its hostname, example IP, certificate paths and placeholder secret. Generate a strong random shared secret through your normal secret manager. Put the **same** value in Coturn's `static-auth-secret` and Laravel's `TURN_SHARED_SECRET`. Protect the file from other users. Never put the shared secret in Blade, JavaScript, browser storage or a Git-tracked file.

3. Issue a trusted TLS certificate for the TURN hostname using the company's certificate process. Copy the full chain/private key to the configured Coturn TLS directory, readable by Coturn's service user, with the private key restricted (for the Ubuntu `turnserver` user, owner/group `turnserver`, mode `0640`). Arrange a renewal deploy hook to replace these files and restart Coturn. The application HTTPS and Reverb WSS hostnames also need trusted certificates; `docker/nginx.conf.example` configures HTTPS/WSS for the bundled application. Keep `/apps/` blocked publicly. Validate Nginx with `sudo nginx -t` before reload.

4. If the TURN server is behind NAT, set `external-ip=PUBLIC_IP/PRIVATE_IP` and forward the listener and relay ports without remapping relay port numbers. A direct public-IP host can use `external-ip=PUBLIC_IP`. Allow the same ports in cloud security groups and the host firewall:

   ```bash
   sudo ufw allow 80/tcp
   sudo ufw allow 443/tcp
   sudo ufw allow 3478/udp
   sudo ufw allow 3478/tcp
   sudo ufw allow 5349/tcp
   sudo ufw allow 49160:49260/udp
   sudo systemctl enable --now coturn
   sudo systemctl restart coturn
   sudo systemctl status coturn
   ```

   Preserve existing administrative/SSH rules before enabling a firewall. The sample relay range supports a bounded deployment; size the range, bandwidth and quotas for expected concurrent calls. Coturn must be able to send UDP to public peers. The sample denies loopback, link-local and private relay targets to prevent internal-network abuse. For a deliberately isolated, routed private-network relay, review these rules and allow only the required company subnets.

5. Configure Laravel privately and recreate all application processes:

   ```dotenv
   TURN_HOST=turn.company.example
   TURN_SHARED_SECRET=<the-private-shared-secret>
   TURN_PORT=3478
   TURN_TLS_PORT=5349
   TURN_CREDENTIAL_TTL=3600
   WEBRTC_FORCE_RELAY=false
   ```

   Approved users obtain per-user, expiring credentials from `/calls/config`. Laravel signs the standard Coturn REST username with the server-only shared secret; browsers receive only the temporary username/password. No permanent relay secret is exposed. The client refreshes configuration and restarts ICE after connectivity changes. Leave `WEBRTC_ICE_SERVERS=[]` unless adding explicitly approved STUN servers; no third-party STUN service is required. For networks blocking UDP and nonstandard ports, use a dedicated TURN IP with TURN TLS on port 443 and set `TURN_TLS_PORT=443`; it cannot bind the same IP:443 as Nginx without a separately engineered TCP/TLS multiplexer.

6. Start/supervise the app, Reverb, queue and scheduler. Docker provides these services; native Ubuntu hosting can use `docker/supervisor.conf.example`. The scheduler expires unanswered calls after 45 seconds and abandoned accepted calls after 90 seconds; expiry runs every ten seconds, so a scheduled cleanup may occur on the next tick. A live client polls and detects the timeout sooner. Keep server clocks synchronized. Incoming/missed call notifications use the same Web Push setup; ringing push expires after 45 seconds and a queued incoming alert is skipped once the call is no longer ringing.

### macOS and local LAN without internet

The existing PHP/PostgreSQL/Vite stack is unchanged. On a Mac, local browser testing can use `http://localhost:8083` with the usual `php artisan serve` workflow, Reverb on the configured local port and two browser profiles. Microphone/camera access is permitted on localhost by supporting browsers. To run Coturn locally, install the maintained `coturn` Homebrew formula and use a private development copy of the sample config; for a localhost-only non-TLS test, disable TLS/DTLS in that private config, remove certificate/external-IP settings and listen on loopback. Do not deploy that non-TLS configuration publicly.

Phones accessing a Mac or Ubuntu host over LAN require a company hostname resolving to the LAN address, a trusted HTTPS certificate, and reachable WSS on that hostname. Plain HTTP on a LAN IP does not provide camera/microphone access. Bind the development web/Reverb server to the appropriate LAN interface only when intended and firewall it to the company subnet. The backend, database and built frontend assets must remain locally reachable. Same-LAN calls can use direct ICE host candidates without external STUN or internet. Separate private VLANs, client isolation and corporate firewalls may require a company-local TURN relay and reviewed local routing. Device Web Push still requires the browser push service's internet connection; foreground call signaling remains local.

### Call UI, navigation and device limits

Voice/video buttons are available in contacts, chats and recent calls. The call popup supports accept/decline, mute, camera on/off, camera switching, duration, quality/relay indication, full-screen video and minimizing. Speaker selection appears only when the browser exposes audio-output selection. Browsers may require an additional tap to play received audio. Ringtone playback requires a prior user gesture; the visible incoming popup and permitted device push remain available when autoplay is blocked.

During a call, same-origin application navigation loads in a named workspace frame while the top-level call host retains the peer connection. Minimize the popup to navigate; leaving for an external site, refreshing/closing the host page, signing out, or OS suspension can terminate the call. Ordinary SPA/PWA navigation is not simulated by tearing down and reconnecting media. All framed content remains same-origin and authenticated. Audio/video is peer-to-peer when possible and falls back to the company's TURN relay when required. Network changes trigger ICE restart and offer/answer renegotiation, with bounded retries and a visible failure state.

### Release validation and limits of local verification

Automated tests cover participant authorization, request validation, temporary TURN credentials, busy/missed/rejected/ended states, duration/history privacy, SDP preservation, restart signaling, ICE candidate buffering, offer collision handling, camera-track replacement, relay-quality reporting, subscription privacy, expired subscriptions, notification service-worker handling, passwords and admin reports. JavaScript peer tests use an injected peer implementation and do **not** prove physical audio/video or internet reachability.

Before staff rollout, use two approved test accounts and record results for:

| Scenario | Required release check |
| --- | --- |
| Same office Wi-Fi | Voice and video both directions, answer/decline, mute, end, timer, history |
| LAN without WAN | Locally trusted HTTPS/WSS, local DNS, direct media without external requests |
| Different Wi-Fi networks | Both devices connect; quality shows direct or TURN; audio/video audible/visible |
| Wi-Fi to 4G/5G | Call connects through real carrier NAT; test both caller directions |
| Forced TURN | Temporarily set `WEBRTC_FORCE_RELAY=true`, refresh config/processes and verify **TURN relay** during the call; restore `false` afterward |
| Network changes | Switch Wi-Fi/mobile data during an accepted call; verify bounded recovery or clear failure |
| Microphone/camera denied | Helpful error and released busy/media state; retry after allowing permission |
| Busy/unanswered/rejected | No second active call, 45-second timeout, correct history/notifications |
| Concurrent calls | Independent pairs work, shared-user collisions reject safely |
| Navigation | Minimize, open contacts/messages/boards, save records, restore call without disconnecting |
| Phone controls | Front/rear camera, speaker control where supported, autoplay prompt, safe areas and keyboard |
| Push/PWA | Enable permission, background/close the app normally, send message/incoming call and open the delivered alert |

These physical-device/network scenarios require the real HTTPS/WSS hostname, certificates, firewall and Coturn server. Do not mark them passed based only on unit tests or successful signaling. Inspect `journalctl -u coturn`, queue failures, Reverb connectivity, and browser WebRTC diagnostics when they fail. Never share logs containing SDP, temporary credentials, private notification content or permanent secrets publicly.

Reference specifications: [Coturn server configuration](https://github.com/coturn/coturn/blob/master/examples/etc/turnserver.conf), [WebRTC TURN connectivity](https://webrtc.org/getting-started/turn-server), and [service-worker notifications](https://developer.mozilla.org/en-US/docs/Web/API/ServiceWorkerRegistration/showNotification).

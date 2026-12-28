# AgroNAT board — DevOps deployment guide

## Architecture and tested baseline

This repository contains a React frontend served by Nginx and a one-time provisioning service. It does **not** include an Appwrite server. Authentication, daily boards, and department staff lists are stored in Appwrite.

The local application was tested against self-hosted Appwrite **2.8.1**. Docker builds use Node 22 and Nginx 1.27 as declared in `frontend/Dockerfile`. Validate any different Appwrite version in staging before deployment.

Use a dedicated Appwrite project for this application. The developer machine currently reuses a local project; do not copy its credentials or localhost URLs into production.

## 1. Prepare infrastructure

- Linux host with Docker Engine, Docker Compose v2, Git, and access to the image/package registries needed during builds.
- Persistent Appwrite installation, with storage, database, and configuration backups.
- HTTPS endpoints reachable by all staff browsers, for example:
  - Board: `https://board.company.example`
  - Appwrite API: `https://appwrite.company.example/v1`
- Use sibling domains under the same company domain to simplify browser session-cookie behavior. Test sessions in the browsers used by staff.
- Run the board's reverse proxy on the same host as its Docker service for the loopback configuration below. A containerized or remote proxy needs a suitable Docker network/upstream instead of its own `127.0.0.1`.

Install Appwrite using its official self-hosting instructions, selecting the version validated for the deployment:

https://appwrite.io/docs/advanced/self-hosting/installation

Keep Appwrite's stack/configuration separate from this repository. Installing this app's Compose file does not install Appwrite.

## 2. Configure Appwrite

In the Appwrite Console:

1. Create a dedicated project and record its project ID.
2. Add a Web platform for the board's actual hostname, such as `board.company.example`. Register staging separately when applicable.
3. Ensure email/password authentication is enabled. Staff enter short usernames in this app; it maps them to internal addresses such as `production@warehouse.local`. These are login identifiers, not real mailboxes.
4. Create a server API key with the permissions needed by `scripts/provision-appwrite.mjs`: read/create users, databases, collections, and attributes. Use the scope names shown by your installed Appwrite version. Do not enable unrelated services.
5. Do not enable public account signup for this internal project. The app uses provisioned shared accounts.

API key documentation: https://appwrite.io/docs/partners/project/api-keys

## 3. Check out the application and configure secrets

Replace the repository URL and directory with the actual ones:

```bash
git clone https://github.com/shiyanax/agrowarehouse.git agronat-board
cd agronat-board
cp .env.example .env
chmod 600 .env
```

Edit `.env` on the host, or supply it through your secret-management process:

```dotenv
VITE_APPWRITE_ENDPOINT=https://appwrite.company.example/v1
VITE_APPWRITE_PROJECT_ID=<production-project-id>
VITE_APPWRITE_DATABASE_ID=warehouse
VITE_APPWRITE_COLLECTION_ID=daily_boards

APPWRITE_ENDPOINT=https://appwrite.company.example/v1
APPWRITE_PROJECT_ID=<same-production-project-id>
APPWRITE_API_KEY=<server-provisioning-api-key>
APPWRITE_DATABASE_ID=warehouse
APPWRITE_COLLECTION_ID=daily_boards

ADMIN_PASSWORD=<password-provided-privately>
PRODUCTION_PASSWORD=<password-provided-privately>
OPERATIONS_PASSWORD=<password-provided-privately>
SALES_PASSWORD=<password-provided-privately>
```

Get the agreed passwords from the application owner through a private channel. Do not add passwords or keys to this guide or GitHub.

Important distinctions:

- `VITE_APPWRITE_ENDPOINT` must be reachable from **staff browsers**. It must not point to localhost or a Docker-only hostname.
- `APPWRITE_ENDPOINT` must be reachable from the **provisioning container**. Using the public HTTPS API URL is simplest when it is reachable from the host and containers.
- `127.0.0.1` inside that container refers to the container itself, not the server host.
- The project, database, and collection IDs must match between the two variable groups.
- `VITE_` variables are public and embedded at build time. Rebuild the frontend whenever they change. Never prefix the API key or account passwords with `VITE_`.
- `.env` and `frontend/.env.local` are excluded from Git; commit `.env.example` and both package lockfiles.

## 4. Provision accounts and database

From the repository root:

```bash
docker compose --profile setup run --rm --build provision
```

This creates, when absent:

- Database `warehouse`.
- Collection `daily_boards`, with a required text attribute named `payload`.
- Accounts `admin`, `production`, `operations`, and `sales`.

Provisioning waits for the payload attribute to become available. Existing accounts and passwords are left unchanged: changing a password in `.env` and re-running provisioning does **not** reset an existing account. Use Appwrite's user administration for password changes.

The provisioning container receives the private environment. The frontend service receives only the public build arguments declared in `compose.yaml`.

## 5. Build and start the frontend

```bash
docker compose up --build -d warehouse-board
docker compose ps
curl --fail http://127.0.0.1:8082/
```

The supplied port mapping is `127.0.0.1:8082:80`. Keep this mapping when using a reverse proxy on the same host. It does not expose port 8082 directly to other computers.

Do not open `localhost:8082` on a staff computer to reach the server; use the deployed board hostname.

## 6. Route HTTPS traffic

In your existing TLS reverse proxy, route the board hostname to `http://127.0.0.1:8082`. For an existing host-based Nginx HTTPS server block, the location is:

```nginx
location / {
    proxy_pass http://127.0.0.1:8082;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

Configure DNS, certificate issuance/renewal, and the HTTPS server block using your normal deployment process. Validate Nginx configuration before reloading. Appwrite needs its own correctly configured HTTPS routing; follow Appwrite's deployment configuration for that stack rather than routing it to the frontend.

Both endpoints must use HTTPS. Otherwise browsers can block API calls from the HTTPS board as mixed content.

## 7. Acceptance checks before staff use

Perform these on the deployed hostname, using a disposable test date for board edits:

1. Confirm the login page and supplied Agro National logo load.
2. Sign in and sign out with all four accounts using the agreed credentials; check password Show/Hide.
3. Confirm headings are Production, Operations, and Sales. Inventory, disposal, and warehouse cleaning belong to Operations.
4. Under each department, save a staff list. Refresh and verify names remain. Open another date and verify saved names populate its roster.
5. Select attendance letters P/L/S/O/A and check totals. Add hourly assignments and wait for “All changes saved”.
6. Refresh and use another browser/device to confirm saved data is available. Confirm earlier dates retain their entries.
7. Check status dropdowns, stock number inputs, dates, and time pickers.
8. Test TV view on the real TV at its actual resolution and browser fullscreen. Confirm every section fits and text is readable. More staff rows can increase the board height and reduce the fitted text size.
9. Restart the frontend and confirm login/data continue working. Check that Appwrite backups can be restored in a separate environment.
10. Check browser developer tools for failed requests, mixed-content errors, cookie failures, and origin/platform errors.

The build, account login, database read/write, and staff helper logic have been checked locally. Final browser/TV appearance and production-domain session behavior still require these deployment checks.

## 8. Updates and rollback

Record the deployed Git commit SHA before updating. Back up Appwrite before changes that affect stored data.

```bash
git pull --ff-only
docker compose up --build -d warehouse-board
docker compose ps
docker compose logs --tail=100 warehouse-board
```

Deploy a reviewed commit/tag through your normal release process. Frontend rollback means redeploying the previous commit/image with its matching public configuration. It does not undo database changes. Do not delete Appwrite volumes when restarting or rolling back.

The app's Nginx serves hashed JS/CSS assets. After deployment, reload the browser to receive the new page/assets.

## 9. Data and backups

Daily board documents use date IDs. Saved staff lists use `staff-production`, `staff-operations`, and `staff-sales` documents in the same collection. Staff lists are shared server data, not browser-local storage.

A fresh deployment creates empty data. GitHub does not contain the current Appwrite users, staff lists, or daily entries. If the existing local data must move, arrange a supported Appwrite backup/export and restore/import separately; take care not to migrate unrelated data from the developer machine's shared local project.

Back up Appwrite's database, persistent storage, configuration, and recovery secrets using the procedure for the installed version. Test restoration. The static frontend container holds no board data.

## 10. Current application limits

- All authenticated users in the Appwrite project can read and edit the shared collection. Department staff-management controls are restricted in the UI, but the backend does not enforce department-specific write access. Admin has shared board access; it is not a separate backend administration role. Use a dedicated project. Hosting configuration alone does not add department isolation.
- Shared department accounts identify the department, not the individual editor.
- Daily boards are saved as whole documents. Simultaneous edits can overwrite each other; there is no conflict-resolution or live synchronization. Coordinate editing if multiple devices are open.
- Staff lists load when the dashboard opens; other open dashboards need refreshing to see staff changes.
- Removing staff from a saved list retains existing daily roster entries. Existing attendance and hourly assignments are preserved.
- `warehouse` remains an internal data key/database name for compatibility; the displayed department name is Production.

If strict department authorization, individual audit trails, or conflict-free concurrent editing are required, application changes are needed before treating those requirements as complete.

## Troubleshooting

| Symptom | Check |
|---|---|
| Page loads, login fails | Public API URL, project ID, Web platform hostname, email/password auth, account provisioning, browser cookies. |
| Provisioning cannot connect | Container reachability to `APPWRITE_ENDPOINT`; do not use container localhost for a host service. |
| Provisioning returns permission errors | API key belongs to the correct project and has the user/database/schema scopes needed by the script. |
| Password changes do not take effect | Existing accounts are skipped by provisioning; change their passwords in Appwrite. |
| Staff or boards do not save | Collection permissions, required `payload` attribute status/type, and browser API errors. |
| Staff see the wrong backend | Public configuration was baked into the old image; rebuild with the production values. |
| Server works locally but staff cannot open it | Configure the public HTTPS reverse proxy; port 8082 is deliberately loopback-only. |
| Data is missing after moving servers | Frontend deployment does not transfer Appwrite data; check the backup/import plan and project/database IDs. |

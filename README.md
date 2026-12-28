# AgroNAT Daily Activity Whiteboard

A React/TypeScript board for Production, Operations, and Sales, with Appwrite authentication and persistence. Follow [DEPLOYMENT.md](DEPLOYMENT.md) for server setup and the DevOps handover. The separate temporary cloud deployment is described in [VERCEL-BACKUP.md](VERCEL-BACKUP.md).

## Features

- Department logins (`production`, `operations`, `sales`) and `admin`.
- Backend-enforced ownership: departments edit their own data; admin edits everything. Everyone can view the full board.
- Saved department staff lists, attendance letters P/L/S/O/A, hourly assignments, and department handovers.
- A dated seven-day harvest and arrivals schedule under Production.
- Inventory, crop disposal, cleaning, logistics, purchases, and payment follow-up under Operations.
- Sales metrics, orders, and customer follow-up under Sales.
- Automatic saving, password Show/Hide, the supplied logo, responsive layout, and TV view (`?tv=1`).

## Configure and run

Appwrite must be installed separately. Use a dedicated project, add the website hostname as a Web platform, and create a private server API key with the provisioning/migration scopes described in the deployment guide.

```bash
cp .env.example .env
chmod 600 .env
```

Set public Appwrite endpoint/project values and private provisioning credentials/passwords in `.env`. Browser and server database/collection base IDs must match. Never commit `.env` or put private credentials in `VITE_` variables.

```bash
docker compose --profile setup run --rm --build provision
docker compose up --build -d warehouse-board
```

The frontend binds to `127.0.0.1:8082` for use behind a host reverse proxy. Use the deployment guide to configure staff access and HTTPS.

Provisioning creates the accounts and department collections, enforces collection permissions, and migrates legacy shared boards/staff without deleting the originals or replacing existing migrated records. Existing account passwords are not reset. When upgrading from the shared-board version, run provisioning first, then deploy and refresh open browsers during a short maintenance window.

## Development and verification

Create `frontend/.env.local` with the public `VITE_APPWRITE_*` values only. After installing dependencies in the root and frontend:

```bash
npm run provision
npm --prefix frontend run dev
```

```bash
npm test
npm run test:permissions
npm --prefix frontend run build
```

Permission integration tests use the private root `.env`, create uniquely named disposable fixtures, test authorized and rejected direct Appwrite writes for all accounts, and remove the fixtures.

## Data model and limits

The collection base defaults to `daily_boards`. Active collections use `_production`, `_operations`, `_sales`, and `_meta` suffixes. Each department has daily documents and a `staff` document. Meta fields are admin-only; handovers belong to their department. The old base collection is retained read-only for migration. Document security is disabled; collection grants enforce access even if a document contains old broad ACLs.

Accounts are shared by department. There is no individual audit trail or live synchronization. Different departments save independently, but simultaneous edits within the same department can overwrite one another. Refresh other devices to see saved changes. TV readability requires verification on the actual screen.

Internal `warehouse` keys remain for compatibility; the displayed department name is Production.

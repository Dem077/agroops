# AgroNAT Daily Activity Whiteboard

For server deployment and handover, follow [DEPLOYMENT.md](DEPLOYMENT.md).

A React/TypeScript digital version of the supplied daily whiteboard, intended for a company Ubuntu server and shared staff computers. The browser app is containerized; authentication and daily board documents use a locally hosted Appwrite instance.

## What is included

- An `admin` account and department login for `production` (Production), `operations`, and `sales`.
- Editable staffing/attendance, hourly assignments, warehouse inventory and inbound forecast, logistics, purchase/payment follow-up, sales metrics/orders/customer contacts, and handover actions.
- Automatic attendance totals and debounced daily saving to Appwrite.
- Responsive layout for a shared monitor and smaller screens.

## 1. Install Appwrite on the Ubuntu server

Install Docker Engine and Docker Compose v2, then use Appwrite's official installer on the server. It generates and runs the complete supported Appwrite Compose stack and opens a setup wizard:

```bash
mkdir -p ~/appwrite && cd ~/appwrite
docker run -it --rm \
  --publish 20080:20080 \
  --volume /var/run/docker.sock:/var/run/docker.sock \
  --volume "$PWD"/appwrite:/usr/src/code/appwrite:rw \
  --entrypoint="install" \
  appwrite/appwrite:2.8.2
```

Open `http://<ubuntu-server>:20080`, complete the wizard, create an Appwrite project, and create a server API key with user and database read/write permissions. In the project settings, add the board's web origin (for example `http://<ubuntu-server>:8082`) as a Web platform. Keep the installer-generated Appwrite files and secrets on the server; they are not part of this application repository.

## 2. Configure and provision the app

From this repository, create a local `.env` from `.env.example`. Set the Appwrite endpoint to an address reachable from every staff browser (not `localhost`), and enter the project ID and server API key. The API key must remain server-side and must never be given a `VITE_` prefix.

```bash
cp .env.example .env
npm install
npm run provision
```

Before provisioning, set the `ADMIN_PASSWORD`, `PRODUCTION_PASSWORD`, `OPERATIONS_PASSWORD`, and `SALES_PASSWORD` values in your private `.env` to the requested starter passwords. Provisioning creates the `warehouse` database, `daily_boards` collection, its board-data attribute, and the admin and three department accounts if they do not already exist. The usernames are `admin`, `production` (Production), `operations`, and `sales`; staff sign in with the username only. These are shared accounts, so every authenticated account can view and edit the common board. Choose passwords appropriate for the company network; an existing account's password is not overwritten by a later provisioning run.

## 3. Build and run

```bash
docker compose run --rm provision
docker compose up --build -d
```

The provisioning command runs in a temporary Node container; the Appwrite API key is passed only to that container and is not included in the browser image.

Open `http://<ubuntu-server>:8082` from a staff computer. The browser calls the Appwrite endpoint directly, so configure that URL and the Appwrite Web platform to match the server's reachable host name/IP and protocol. The default port binding is localhost:8082 for local use. For staff access on another computer, configure a reachable host binding and the Appwrite endpoint and Web platform for that address. For production use, put the app behind the company's HTTPS reverse proxy.

## Development

```bash
cd frontend
npm install
npm run dev
```

Create `frontend/.env.local` for local development, containing `VITE_APPWRITE_ENDPOINT`, `VITE_APPWRITE_PROJECT_ID`, `VITE_APPWRITE_DATABASE_ID`, and `VITE_APPWRITE_COLLECTION_ID`. The `VITE_` values are public browser configuration; never put an Appwrite API key there.

The `admin` account has access to the shared board, like the department accounts; the app currently has no separate user-management screen or elevated admin permissions.

## Current local setup

Open http://localhost:8082. The board uses the existing local Appwrite instance at http://localhost:8088/v1, project `agroops`, with its own `warehouse` database. Credentials are stored in the ignored `.env`; public browser settings are in the ignored `frontend/.env.local`. Run `docker compose up --build -d warehouse-board` to start or rebuild the board.

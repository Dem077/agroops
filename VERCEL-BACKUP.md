# Temporary Appwrite Cloud + Vercel deployment

This is a separate hosted application for use while DevOps prepares the main deployment. Keep the existing server deployment on `main`; use branch `backup/vercel` for the temporary deployment.

This creates an independent Appwrite project. It does not automatically copy or synchronize the local server's existing boards or staff data.

## Appwrite Cloud

1. Create a dedicated Appwrite Cloud project named `AgroNAT backup`, or choose an existing dedicated backup project.
2. Record the regional API endpoint (ending in `/v1`) and project ID.
3. Enable email/password login. Add the final Vercel hostname as a Web platform when it is known.
4. Create a server API key for users, databases, collections, attributes, and documents as required by `scripts/provision-appwrite.mjs`. Give the key only the relevant read/write scopes shown by your Appwrite version.
5. Set the endpoint and project ID in both corresponding public/private variables in `.env.backup`, and set `APPWRITE_API_KEY` there privately. The API key and passwords must never be committed or added to Vercel's frontend variables.
6. Provision using the dedicated file:

```bash
node --env-file=.env.backup scripts/provision-appwrite.mjs
```

The private `.env.backup` file is ignored by Git. On the developer machine it has been prepared with the agreed account passwords, but still requires the cloud endpoint, project ID, and API key. Elsewhere create the file from `.env.example` and fill every value.

Provisioning creates the four account IDs and applies department ownership permissions. Test the cloud project with the fixture-based permission integration checks before releasing it:

```bash
node --env-file=.env.backup scripts/test-permissions.mjs
```

The existing local installation was tested against Appwrite 2.8.1; this check is required for the selected Appwrite Cloud deployment too.

## Vercel

Connect the authorized Vercel account, then import `shiyanax/agrowarehouse` into a separate project named `agrowarehouse-backup` (or another available name):

| Setting | Value |
|---|---|
| Production branch | `backup/vercel` |
| Root Directory | `frontend` |
| Framework | Vite |
| Node.js | 22.x |
| Install command | `npm ci` |
| Build command | `npm run build` |
| Output directory | `dist` |

`frontend/vercel.json` supplies the build settings and SPA rewrite. `.vercelignore` excludes local configuration, dependencies, and build output from CLI uploads. The public-build check rejects missing settings, private credentials exposed with `VITE_`, and local/private HTTP API addresses when building on Vercel.

Set only these four application variables in Vercel Production, using the backup Cloud project:

```dotenv
VITE_APPWRITE_ENDPOINT=https://<region>.cloud.appwrite.io/v1
VITE_APPWRITE_PROJECT_ID=<backup-project-id>
VITE_APPWRITE_DATABASE_ID=warehouse
VITE_APPWRITE_COLLECTION_ID=daily_boards
```

If you enable previews, configure Preview values against an appropriate test backend and register its hostname in Appwrite as needed. A preview is a separate frontend, not a separate database by default.

Deploy, then register the final production hostname in the Appwrite Web platform settings. Redeploy if public build variables change. Check login/session persistence from the actual HTTPS URL in the browsers used by staff.

## Acceptance checks

- The logo and login page load; users can sign in and sign out.
- Each department can save only its own board and staff list; admin can edit all departments and shared metadata.
- The direct Appwrite permission tests reject unauthorized writes.
- Staff lists and daily boards survive refresh and reopen in another browser.
- The seven-day schedule and attendance totals behave correctly.
- TV view fits and remains readable on the actual display.

## Three-week reset

The requested interval is 21 days. The exact reset policy is pending the owner's answer: task-only renewal with retained history, tasks plus attendance, or deleting older boards.

No automatic deletion or reset is enabled by this branch yet. Confirm the scope, first reset date/time, and timezone before adding a scheduled Appwrite function. A cron expression based on day-of-month steps is not an exact repeating 21-day interval; use an anchored period calculation or persisted next-run date and test duplicate executions.

Daily boards already use separate date IDs and start without the previous day's task entries; staff names persist independently. Decide whether the intended three-week operation is a retention/archive policy rather than clearing today's tasks.

## References

- https://vercel.com/docs/frameworks/frontend/vite
- https://vercel.com/docs/builds/configure-a-build
- https://appwrite.io/docs/products/functions/execute

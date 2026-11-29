# Local environment and development credentials

This document is the single source of truth for running Incubator OS against the
local Docker stack instead of production. It is for developers only.

---

## 1. What "environment" means in this app

The frontend has **one build** and reads its API base once, at bootstrap, in
`src/services/service.ts`:

```ts
const REMOTE_API_BASE = 'https://app.rbttacesd.co.za/api/';
const API_OVERRIDE_KEY = 'ios:api-base';
```

- **No override stored** → the app talks to **production** (`app.rbttacesd.co.za`).
- **`ios:api-base` stored** → the app talks to whatever URL is stored.

The value is read when the bundle loads, so **you must reload after changing it**.

---

## 2. Switch to local (Docker)

Open the dev server (default `http://localhost:55593/`), open DevTools → Console,
and run:

```js
localStorage.setItem('ios:api-base', 'http://localhost:8080/');
location.reload();
```

Verify:

```js
localStorage.getItem('ios:api-base'); // "http://localhost:8080/"
```

## 3. Switch back to production

```js
localStorage.removeItem('ios:api-base');
location.reload();
```

Verify:

```js
localStorage.getItem('ios:api-base'); // null
```

> The same trick works for the Visitors feed if you ever need to point it elsewhere:
> `localStorage.setItem('ios:visitors-api', '<url>')`.

---

## 4. Start the local stack

From `api-incubator-os/`:

```powershell
podman start incubator-os-container incubator-os-mysql-container incubator-os-phpmyadmin-container
```

Or rebuild from scratch:

```powershell
podman-compose up -d --build
```

| Service | URL | Notes |
| --- | --- | --- |
| API (Apache + PHP 8.1) | http://localhost:8080/ | Document root = `api-incubator-os/` |
| MySQL | `localhost:3306` | db `incubator_os`, user `docker`, password `docker` |
| phpMyAdmin | http://localhost:8081/ | root / `root_password` (local only) |

The API database config (`api-incubator-os/config/Database.php`) defaults to the
Docker host `mysql` because `setLocal()` runs after `setTyboServer()`.

---

## 5. Development accounts

These exist **only in the local Docker database**. Never create them on a live
server.

| Role | Username | Password | Purpose |
| --- | --- | --- | --- |
| System Administrator | `admin@incubator-os.local` | `DevAdmin!2026` | Full access: all companies, users, tools, imports |
| Coordinator | `coordinator@example.test` | `Coordinator!2026` | Programme/cohort views (optional, create on demand) |
| Director (company) | `director@example.test` | `Director!2026` | Single-company experience (optional, create on demand) |

The admin account is created by `api-incubator-os/tools/seed-dev-admin.php`.

---

## 6. Create or reset an account

Imported users from `db.sql` mostly have `password_hash = NULL`. They cannot log in
until a password is set. Use the seeder inside the PHP container:

```powershell
podman exec incubator-os-container php /var/www/html/tools/seed-dev-admin.php
```

That creates or resets the default admin above. To create another account:

```powershell
podman exec incubator-os-container php /var/www/html/tools/seed-dev-admin.php --username=coach@example.test --password="Coach!2026" --name="Dev Coach" --role=Coordinator --company=1
```

Available roles used by the app: `System Administrator`, `Coordinator`, `Advisor`,
`Judge`, `Director`.

Notes:

- The seeder is **CLI only**. Requesting it over HTTP returns `404`, so it is safe
  to keep in the web root.
- It uses the same `Database` config as the API, so it always writes to the
  database the API is actually using.
- It sets `status = active` and never deletes users.

---

## 7. Common failures

| Symptom | Cause | Fix |
| --- | --- | --- |
| `401` on `login.php`, "Invalid username or password" | App pointed at production, or wrong password | Check `ios:api-base`; seed a local account |
| "This account has no password set" | `password_hash` is `NULL` (imported user) | Run the seeder for that username |
| CORS error in console | Dev server origin not in the allowlist | Add it to `api-incubator-os/config/headers.php` (`localhost:4200` and `localhost:55593` are already allowed) |
| Login succeeds then immediately logs out | Session cookie blocked / API on another host | Use the same host style (`localhost`, not mixed with `127.0.0.1`) |
| Dashboard loads but data is empty | Local DB, not production | Expected — the Docker DB is a snapshot, not live |

---

## 8. Security rules

- These credentials are **development-only**. Do not reuse them anywhere public.
- Never run the seeder against `setTyboServer()` / `setServer()` hosts.
- Do not commit real production credentials into docs, scripts or tests.
- If a dev password leaks outside the team, reset it with the seeder.

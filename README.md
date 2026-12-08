# Task Manager

A small task manager built for the PHP / MySQL / React practical assessment.

- **Backend:** Laravel 13 REST API (PHP 8.4), MySQL 8, JWT auth
- **Frontend:** React 19 + Vite + React Router (plain JavaScript)
- **Extras:** Docker Compose, a Node.js + PostgreSQL version of one endpoint, and an AI "describe your task" feature using Claude

## What's done

| Task | Status | Where |
|---|---|---|
| 1. Full-stack CRUD | Done | `app/Http/Controllers/TaskController.php`, `frontend/src/pages/` |
| 2. Auth & roles | Done, plus refresh tokens (bonus) | `AuthController.php`, `TaskPolicy.php`, `frontend/src/api.js` |
| 3. Schema & query optimization | Done | `docs/schema.sql`, `docs/queries.md` |
| 4. Docker | Written, see note below | `docker-compose.yml`, `docker/`, `frontend/Dockerfile`, `node-api/Dockerfile` |
| 5. Node.js / PostgreSQL | Done (task listing endpoint) | `node-api/` |
| 6. AWS / GCP deploy | Described only | [Deployment plan](#task-6-deployment-plan-not-deployed) |
| 7. AI feature (Claude) | Done | `app/Services/AiTaskParser.php`, `AiController.php` |

**Time spent:** _(fill in)_

> **Docker note:** I didn't have Docker on my machine while building this, so `docker compose up` itself hasn't been run. Everything inside it was tested on its own: the Laravel app on MySQL, the React build, and the Node API's SQL on Postgres (via PGlite). I checked the compose file carefully, but if something is off it will most likely be a small config fix.

---

## Running it

### Option 1: Docker

```bash
docker compose up --build
```

| What | URL |
|---|---|
| React app | http://localhost:3000 |
| Laravel API | http://localhost:8000/api |
| Node API | http://localhost:4000/api/tasks |
| phpMyAdmin | http://localhost:8081 (user `task_user`, password `secret`) |

On first start the API container runs the migrations and adds demo data. There's no manual setup. All settings come from environment variables. `docker-compose.yml` has local-only defaults so it works on a fresh clone; put your own `APP_KEY`, `JWT_SECRET` and passwords in `.env` for anything real.

To try the AI feature, add `ANTHROPIC_API_KEY=...` to `.env` before starting.

### Option 2: Without Docker

Needs PHP 8.4+, Composer, MySQL 8 and Node 22.

```bash
# Backend
cp .env.example .env        # then set DB_USERNAME / DB_PASSWORD for your MySQL
composer setup              # installs packages, generates keys, migrates and seeds
php artisan serve           # http://127.0.0.1:8000

# Frontend (second terminal)
cd frontend
npm install
npm run dev                 # http://localhost:5173 (proxies /api to Laravel)
```

Create the `task_manager` database in MySQL first if it doesn't exist.

### Demo accounts

All passwords are `password`.

| Email | Role |
|---|---|
| admin@example.com | admin |
| alice@example.com | user |
| bob@example.com | user |

---

## API

All responses are JSON. Every route except register, login and refresh needs `Authorization: Bearer <token>`.

| Method | URL | Notes |
|---|---|---|
| POST | `/api/auth/register` | `name, email, password, password_confirmation` → token. Always creates a normal user. |
| POST | `/api/auth/login` | `email, password` → token |
| POST | `/api/auth/refresh` | Swap the current (even just expired) token for a new one |
| POST | `/api/auth/logout` | Blacklists the token |
| GET | `/api/auth/me` | Current user |
| GET | `/api/tasks` | `?status=todo\|in-progress\|done&page=1&per_page=10` (max 50). Admins also get `?user_id=` |
| POST | `/api/tasks` | `title` (required), `description`, `status`, `priority`, `due_date` (YYYY-MM-DD) |
| GET | `/api/tasks/{id}` | |
| PUT/PATCH | `/api/tasks/{id}` | Any of the fields above, e.g. just `{ "status": "done" }` |
| DELETE | `/api/tasks/{id}` | 204 |
| GET | `/api/admin/stats` | Admin only. Task counts per user and status |
| POST | `/api/ai/parse-task` | `{ "text": "..." }` → a draft task (not saved) |

Status codes: `401` no or bad token, `403` not your task / not an admin, `404` not found, `422` validation errors (with an `errors` object per field), `201` created, `204` deleted.

Example:

```bash
TOKEN=$(curl -s -X POST localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"alice@example.com","password":"password"}' | jq -r .access_token)

curl -s "localhost:8000/api/tasks?status=todo" -H "Authorization: Bearer $TOKEN"
```

---

## How auth works (Task 2)

- **Passwords** are hashed with bcrypt through Laravel's `hashed` cast, the same thing `password_hash()` does. Login uses `auth('api')->attempt()`, which works like `password_verify()`.
- **JWT** via `php-open-source-saver/jwt-auth`, set up as the `api` guard in `config/auth.php`. I picked JWT so the same token could also be checked by the Node API without sharing a session store.
- **Expiry:** access tokens last **15 minutes** (`JWT_TTL`). An expired token can be swapped at `/auth/refresh` for up to 2 weeks (`JWT_REFRESH_TTL`). After that the user has to log in again.
- **Rate limits:** login allows 5 tries a minute (slows down password guessing) and the AI endpoint 10 calls a minute per user (each call costs money).
- **Logout** puts the token on a blacklist (stored in Laravel's cache), so it stops working right away even though it hasn't expired. The same happens to the old token after a refresh.
- **Roles:** the `roles` table has `admin` and `user`. Each user has one `role_id`. The role is also added to the token as a `role` claim, which the Node API uses.
- **Who can do what:** `TaskPolicy` allows view/update/delete only for the task's owner or an admin, otherwise 403. In the list endpoint, normal users are always filtered to their own tasks, and they can't pass `user_id` to see someone else's. Only admins can create a task for another user or move a task between users.
- **React side:** `ProtectedRoute` sends logged-out users to `/login`. `AdminRoute` and the navbar hide the Stats page from normal users. Hiding things in the UI is only for convenience; the API checks everything again.
- **Silent refresh:** `frontend/src/api.js` adds the token to every request. On a 401 it calls `/auth/refresh` once and retries. If several requests get a 401 at the same moment, they share one refresh call instead of each blacklisting the other's new token. If the refresh fails, the user goes back to the login page.
- **Where the token lives:** in `localStorage`. It's simple and works across tabs, but an XSS bug could read it. An httpOnly cookie would be safer, but it brings back CSRF handling, which felt like too much for this scope.

## Database (Task 3)

Schema: `docs/schema.sql`. Queries, `EXPLAIN` output and the reasons for each index: **`docs/queries.md`**.

Short version:

- `roles 1—* users 1—* tasks`, with foreign keys. Deleting a user deletes their tasks (`CASCADE`). A role can't be deleted while users still have it (`RESTRICT`).
- `tasks(user_id, status, created_at)` serves "my tasks by status, newest first". It also covers the `user_id` foreign key, so there's no separate index for that.
- `tasks(status, created_at)` serves the admin list filtered by status.
- Owners are loaded in one extra query (`with('user')`) instead of one per task, and the stats page is one `GROUP BY` query.

To reproduce the EXPLAIN numbers: `php artisan db:seed --class=BulkTaskSeeder` (adds 20k tasks).

## AI feature (Task 7)

On the **New Task** page there's a box where you can type something like _"remind me to file my taxes by Friday, it's urgent"_. Clicking **Ask AI** fills in the form (title, description, priority, due date). You can still change anything before saving. Nothing is saved automatically.

How it works (`app/Services/AiTaskParser.php`):

1. Laravel calls the Claude Messages API with the official `anthropic-ai/sdk` package. The model is set by `ANTHROPIC_MODEL` (default `claude-opus-5-5`) with low effort, since it's a simple job.
2. **Prompt** (today's date is filled in so "tomorrow" or "next Friday" can become real dates):

   ```
   You help people add tasks to a to-do app. Read the user's note and turn it into one task.

   Today is {date}. Use it to turn words like "tomorrow" or "next Friday" into a real date.

   Rules:
   - title: short and clear, max 80 characters, starting with a verb if possible.
   - description: any extra details from the note, or null if there are none.
   - priority: "high" if the note sounds urgent or important, "low" if it sounds optional
     or "whenever", otherwise "medium".
   - due_date: YYYY-MM-DD, or null if the note gives no date or deadline.

   User's note:
   {text}
   ```

3. **Parsing:** the request uses structured output (a JSON schema in `output_config.format`), so Claude has to reply with JSON in exactly that shape. There's no string cleanup or guessing.
4. **Checking:** the JSON is decoded and then validated with the same rules as a normal task (`AiController`). If Claude refuses or the values don't pass, the user gets a friendly 422. If there's no API key, or the API is down, they get a 503 and the rest of the app keeps working.

In tests the parser class is swapped for a fake (`tests/Feature/AiTest.php`), so tests never call the real API.

## Node.js / PostgreSQL version (Task 5)

`node-api/` re-implements `GET /api/tasks` with Express and `pg`: same filters, pagination and role rules as Laravel. The response has the same main fields (`data`, `current_page`, `per_page`, `total`, `last_page`), but not the extra link fields Laravel's paginator adds. It checks the JWT with the same `JWT_SECRET`, so a token from the Laravel login works on both.

```bash
cd node-api
npm install
npm test                          # runs the real SQL on PGlite (Postgres in WebAssembly)
cp .env.example .env && npm run dev   # needs a Postgres with init.sql loaded
```

Differences I noticed while porting:

| | PHP / MySQL | Node / PostgreSQL |
|---|---|---|
| Placeholders | `?` (Eloquent builds the SQL) | `$1, $2...`, written by hand. Values always go in the params array |
| Enum columns | `ENUM('todo', ...)` | `VARCHAR` + `CHECK (status IN (...))` |
| Auto IDs | `AUTO_INCREMENT` | `BIGSERIAL` (needs `setval` after inserting fixed ids) |
| Foreign key index | MySQL creates one automatically | Postgres doesn't, you add it yourself (the composite index covers it here) |
| Connections | New connection per request (PHP's model) | One `Pool` kept open and reused across requests |
| Auth | Guard + `auth:api` middleware + Policy | A small middleware that verifies the JWT, then role checks inside the query function |
| Types from the driver | Counts come back as numbers | `COUNT(*)` comes back as a **string** (bigint), dates as JS `Date`, so I convert them |
| Owner info | Eager loading (2 queries) | One `JOIN` with `json_build_object` |
| Errors | Laravel turns exceptions into JSON | Express 5 sends async errors to an error middleware |

Two limitations, both because Node only reads the token and never asks Laravel:

- The logout blacklist lives in Laravel's cache, which Node can't see. A logged-out token would still work on the Node API until it expires (at most 15 minutes). The fix would be to keep the blacklist somewhere both can read, like Redis.
- The role is read from the token. A refreshed token keeps the claims it had, so if an admin were demoted, Node would still treat them as admin until they log in again. Laravel isn't affected because it reads the role from the database on every request.

## Task 6: deployment plan (not deployed)

This is what I would do on AWS, using free-tier services where possible:

- **Compute:** one EC2 `t3.micro` running the same `docker-compose.yml`, without the local MySQL, Postgres and phpMyAdmin containers. Alternatively, ECS Fargate with the three images pushed to ECR.
- **Database:** RDS MySQL `db.t3.micro` in a private subnet. Only the app's security group can reach port 3306.
- **Frontend:** the React build (`frontend/dist`) on S3 + CloudFront, with CloudFront sending `/api/*` to the EC2 instance. Then the browser only ever talks to one domain.
- **Secrets:** `APP_KEY`, `JWT_SECRET`, DB password and `ANTHROPIC_API_KEY` in SSM Parameter Store (SecureString). They're read when the container starts and passed in as environment variables, never baked into images or committed.
- **CI/CD:** GitHub Actions already runs the PHP tests, PHPStan and Pint, the React build and the Node tests on every push (`.github/workflows/tests.yml`). The next step would be a deploy job on `main`: build and push the images to ECR, then restart the service.
- **HTTPS:** an ACM certificate on CloudFront.

---

## Tests

```bash
php artisan test               # 47 Pest tests (SQLite in memory)
composer test                  # same, plus Pint (code style) and PHPStan
cd node-api && npm test        # 10 tests for the Node version
cd frontend && npm run build   # makes sure the React app builds
```

The PHP tests cover register/login/logout/refresh, 401 without a token, users only seeing their own tasks, 403 on someone else's task, admin access, validation errors, filtering, pagination, the stats query and the AI endpoint.

## Project layout

```
app/
  Http/Controllers/   AuthController, TaskController, AdminController, AiController
  Http/Requests/      TaskRequest (validation)
  Models/             User, Role, Task
  Policies/           TaskPolicy (owner or admin)
  Services/           AiTaskParser (Claude call)
database/             migrations, factories, seeders (incl. BulkTaskSeeder)
docs/                 schema.sql, queries.md
frontend/             React app
node-api/             Express + Postgres version of GET /api/tasks
docker/               API Dockerfile and startup script
tests/Feature/        Pest tests
```

## Things I'd improve with more time

- Let admins pick the owner when creating a task in the UI (the API supports it, the form doesn't yet).
- Move the token to an httpOnly cookie.
- Audit log of admin actions.
- A shared blacklist (Redis) so logout also applies to the Node API.
- Keyset pagination if the tasks table ever gets very large (see `docs/queries.md`).

# Laravel Starter Kit

A **Laravel 13** API starter kit with **JWT authentication**, **browser session login**, **role-based authorization**, **email verification and password reset by OTP**, and **English and Arabic API localization**. It includes **Scramble** OpenAPI documentation, **Laravel Pulse**, and **Spatie Laravel Settings**.

## What This Template Does

- **JWT Authentication (`php-open-source-saver/jwt-auth`):** Login, token refresh, logout, and `/api/auth/me` endpoints with custom `role` claims.
- **Browser Session Auth (Blade / Admin):** Built-in `/login` and `/logout` routes (`web` guard) with a self-contained Blade login view—ready for Blade admin dashboards and authenticating into `/pulse` in production.
- **Role-Based Access Control:** Guard-agnostic `role` middleware (`App\Http\Middleware\CheckUserRole`) backed by `App\Enums\Auth\UserRole`, returning JSON `403` for API requests and `403` HTTP responses for web requests.
- **CORS Configuration:** Published `config/cors.php` driven by `CORS_ALLOWED_ORIGINS` and `CORS_SUPPORTS_CREDENTIALS` in `.env`.
- **Email verification and password reset** use six-digit, single-use codes sent by a queued email notification. `AUTH_OTP_EXPIRES_IN` defaults to 10 minutes. Set `AUTH_ALLOW_UNVERIFIED_LOGIN=false` to require email verification before API login or token issuance at registration.
- **API localization** uses `Accept-Language` and `APP_SUPPORTED_LOCALES` (`en,ar` by default), with `APP_FALLBACK_LOCALE` as the fallback.
- **Centralized Error Handling:** Consistent JSON error responses for validation, `BusinessException`, JWT, authentication, and rate-limit (`429`) errors in `bootstrap/app.php`.
- **Centralized Rate Limiting:** `.env`-driven per-minute rate limiters (`config/rate_limiting.php`) for general API, sensitive, OTP resend, token refresh, and health endpoints.
- **Application settings** are typed and database-backed. Extend `App\Settings\BusinessSettings` and add migrations under `database/settings`.
- **Scramble OpenAPI documentation** at `/docs/api` and `/docs/api.json` includes the shared `Accept-Language` and `Accept` headers and derives bearer security from route middleware.
- **Monitoring & Observability:**
    - **Laravel Pulse (`/pulse`):** Real-time dashboard for slow requests, slow queries, slow jobs, exceptions, queues, cache, and server health.
    - **Request tracing** correlates API requests with logs through `X-Request-Id`.
    - **Performance Warnings:** Logs slow SQL queries, slow Artisan commands, and optional Eloquent lazy-loading (N+1) warnings.
    - **Structured Logging:** Built-in `json` (daily JSON lines) and `monitoring` (daily warnings) log channels.
    - **Health Probe:** `GET /api/health` checks database, cache, and storage writability.
- **Frontend & Quality Tooling:** Vite + Tailwind CSS ready for Blade views, Pest test suite, and Laravel Pint code formatter.

## Technology Stack

| Layer           | Technology                                |
| :-------------- | :---------------------------------------- |
| Backend         | Laravel 13 (PHP 8.3+)                     |
| Database        | MySQL by default, SQLite `:memory:` for tests |
| Authentication  | `php-open-source-saver/jwt-auth`          |
| API Docs        | `dedoc/scramble`                          |
| Monitoring      | `laravel/pulse` + `config/monitoring.php` |
| Settings        | `spatie/laravel-settings`                 |
| Frontend        | Vite + Tailwind CSS                       |
| Testing & Style | Pest + Laravel Pint                       |

## Important Notes

1. **MySQL is the default database.** Create the database and configure its connection in `.env` before migrating. Adjust `DB_CONNECTION` and the corresponding PHP PDO driver if you use another supported database.
2. **Queue worker for OTP emails:** `SendOtpNotification` implements `ShouldQueue`. If `QUEUE_CONNECTION` is not `sync` (for example `database` or `redis`), run `php artisan queue:work`.
3. **Admin-only registration & Pulse access:**
    - `POST /api/auth/register-admin` requires an authenticated `admin` token.
    - `/pulse` is restricted to `admin` users in production via the `viewPulse` gate in `app/Providers/MonitoringServiceProvider.php` (set `MONITORING_PULSE_LOCAL_PUBLIC=true` only for local dev if needed).
4. **Tests use in-memory SQLite:** `phpunit.xml` overrides `DB_CONNECTION=sqlite` (`:memory:`) and `PULSE_ENABLED=false` so tests run fast without touching your MySQL database.

## Key URLs

Paths below are relative to `APP_URL`, which defaults to `http://localhost:8000` in `.env.example`.

| URL                                   | Description                                               | Access                                              |
| :------------------------------------ | :-------------------------------------------------------- | :-------------------------------------------------- |
| `/login`                              | Browser session login page and form submission            | Guest (`web` guard)                                 |
| `/logout`                             | End the browser session (`POST`)                          | Authenticated (`web` guard)                         |
| `/docs/api`                           | Scramble interactive API documentation                    | Local or authorized by `viewApiDocs`                |
| `/docs/api.json`                      | OpenAPI 3.1 JSON specification                            | Local or authorized by `viewApiDocs`                |
| `/pulse`                             | Laravel Pulse dashboard (`PULSE_PATH` can override)       | Admin session, with an explicit local opt-in        |
| `/api/health`                        | JSON health check for database, cache, and storage        | Public when `MONITORING_HEALTH_ENABLED=true`        |
| `/up`                                | Laravel framework liveness check                          | Public                                              |

## Getting Started (From Clone to Running)

### Requirements

- PHP 8.3+ with standard Laravel extensions and `pdo_mysql` for the default database. Install `pdo_sqlite` to run the test suite.
- Composer
- Node.js 20.19+ on the 20.x line or 22.12+, plus npm, for Vite
- MySQL 8.0+ (or MariaDB / PostgreSQL)

### 1. Clone the repository

```bash
git clone https://github.com/Eyad-Dawood/Laravel-Starter-Kit.git my-project
cd my-project
```

### 2. Install dependencies

```bash
composer install
npm ci
```

### 3. Configure environment and generate keys

```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Update your MySQL credentials in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=
```

### 4. Create the database and migrate

Make sure the MySQL database exists, then run:

```bash
php artisan migrate
```

For a disposable local database, run `php artisan db:seed` to create the demo admin with email `admin@example.com` and password `password`.

### 5. Run the application locally

Start the API server:

```bash
php artisan serve
```

In separate terminals (as needed):

```bash
# Vite dev server (if editing Blade/frontend assets)
npm run dev

# Queue worker (required when QUEUE_CONNECTION is not sync)
php artisan queue:work
```

---

## API Authentication & Endpoints

API routes are prefixed with `/api`. Protected routes require `Authorization: Bearer <access-token>`.

| Method | Endpoint                   | Access                         | Rate Limiter   | Description                         |
| :----- | :------------------------- | :----------------------------- | :------------- | :---------------------------------- |
| `POST` | `/api/auth/login`          | Public                         | `sensitive`    | Authenticate and receive a JWT      |
| `POST` | `/api/auth/refresh`        | Refreshable bearer JWT         | `auth_refresh` | Refresh an access token             |
| `POST` | `/api/auth/email/verify`   | Public                         | `sensitive`    | Verify email with 6-digit OTP       |
| `POST` | `/api/auth/email/resend`   | Public                         | `otp_resend`   | Resend verification OTP             |
| `POST` | `/api/auth/password/forgot` | Public                        | `otp_resend`   | Request a password-reset OTP        |
| `POST` | `/api/auth/password/reset`  | Public                        | `sensitive`    | Reset the password with an OTP      |
| `GET`  | `/api/auth/me`             | Authenticated                  | `api`          | Get current user profile            |
| `POST` | `/api/auth/logout`         | Authenticated                  | `api`          | Invalidate current JWT              |
| `POST` | `/api/auth/register-admin` | Admin (`role:admin`)           | `sensitive`    | Create a new admin user             |
| `GET`  | `/api/health`              | Public                         | `health`       | Check DB, cache, and storage health |

The email verification and password reset endpoints take `email`. When submitting a code, send `code` as a six-digit string. Password reset also requires `password` and `password_confirmation`. Login and refresh return `access_token`, `token_type`, `expires_in` in seconds, and `user`. `/api/auth/me` returns the user under `data`.

### Form Requests

Group Form Requests by transport and feature. JWT auth endpoints use `app/Http/Requests/Api/Auth/`. The browser login uses `app/Http/Requests/Web/Auth/LoginRequest.php`. Follow the repository conventions in [docs/Rules.md](docs/Rules.md).

### Extending Roles

Add project roles to `app/Enums/Auth/UserRole.php` and apply role middleware after the guard.

```php
Route::middleware(['auth:api', UserRole::middleware(UserRole::ADMIN)])->group(function () {
    // Protected routes
});
```

> [!IMPORTANT]
> Assign a role explicitly whenever you create a user. The database has no role default. `UserFactory` creates `UserRole::USER` by default and provides an `admin()` state. When adapting the template, set the factory default to your project's base role.

### Adding a Public Registration Endpoint

The built-in registration route creates admins and requires an admin JWT. To enable public registration in a derived app, add your base role and register the route in the public `auth` prefix group in `routes/api/auth.php`.

```php
Route::post('register', [RegistrationController::class, 'registerUser'])->middleware('throttle:sensitive');
```

In `RegistrationController`, use `App\Http\Requests\Api\Auth\RegisterRequest` and pass your base role to the existing `register()` method.

```php
public function registerUser(RegisterRequest $request): JsonResponse
{
    return $this->register($request, UserRole::CUSTOMER);
}
```

---

## Rate Limiting

`AppServiceProvider` registers the limiters from `config/rate_limiting.php`. The `api` tier applies to auth API routes alongside any route-specific tier. `/api/health` uses its own tier, and browser `POST /login` uses `sensitive`.

| Variable                             | Default | Limiter        | Keyed By      | Purpose                                            |
| :----------------------------------- | :------ | :------------- | :------------ | :------------------------------------------------- |
| `RATE_LIMIT_ENABLED`                 | `true`  | —              | —             | Master switch (`false` disables all rate limiting) |
| `RATE_LIMIT_API_PER_MINUTE`          | `60`    | `api`          | User ID or IP | API requests, except the independent health probe  |
| `RATE_LIMIT_SENSITIVE_PER_MINUTE`    | `5`     | `sensitive`    | User ID or IP | API and web login, OTP verification, password reset, admin registration |
| `RATE_LIMIT_OTP_RESEND_PER_MINUTE`   | `3`     | `otp_resend`   | IP            | Email verification resend and password-reset requests |
| `RATE_LIMIT_AUTH_REFRESH_PER_MINUTE` | `10`    | `auth_refresh` | User ID or IP | JWT token refresh endpoint                         |
| `RATE_LIMIT_HEALTH_PER_MINUTE`       | `120`   | `health`       | IP            | `/api/health` uptime probes (independent of `api`) |

- Setting any per-minute variable to `0` (or below) disables throttling for that tier.
- Exceeded API limits return HTTP `429` with localized `message` and `errors` JSON fields plus `Retry-After` and `X-RateLimit-*` headers.
- Attach a tier to new routes with `->middleware('throttle:sensitive')` (or any named limiter above).

---

## Monitoring & Logging

Configure monitoring in `.env` using the settings in `.env.example`, `config/monitoring.php`, and `config/pulse.php`.

- With **request tracing** and monitoring enabled, API responses include `X-Request-Id` by default. The middleware reuses a valid incoming ID or generates a new one, then shares the request ID, method, path, and IP with logs. Set `MONITORING_REQUEST_ID_HEADER` to change the header name.
- **Slow Thresholds:** Configure `MONITORING_SLOW_REQUEST_THRESHOLD_MS` (`500`), `MONITORING_SLOW_QUERY_THRESHOLD_MS` (`100`), and `MONITORING_SLOW_COMMAND_THRESHOLD_MS` (`1000`).
- **N+1 Detection:** Set `MONITORING_LOG_LAZY_LOADING=true` to log Eloquent lazy-loading warnings without throwing exceptions.
- `.env.example` uses `LOG_STACK=stderr`. The `daily`, `json`, and `monitoring` log files rotate daily and keep 14 files by default (`LOG_DAILY_DAYS`).
- **Pulse Retention:** `PULSE_STORAGE_KEEP` defaults to `"7 days"` and trims old records automatically.
- `/up` checks framework liveness. `/api/health` checks database, cache, and storage and returns `200` when healthy, `503` when degraded, or `404` when disabled.

---

## Testing & Code Quality

Run the test suite:

```bash
php artisan test
```

Or using Composer:

```bash
composer test
```

Format modified PHP files with Laravel Pint:

```bash
vendor/bin/pint --dirty --format agent
```

Export the OpenAPI specification to `api.json`:

```bash
php artisan scramble:export
```

---

## Production Deployment

### Option A. Docker Compose

The stack in [compose.yml](compose.yml) uses a multi-stage [Dockerfile](Dockerfile).

| Service     | Purpose                            | Notes                                                                                                                                     |
| :---------- | :--------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------- |
| `app`       | PHP 8.3-FPM + `phpredis` + OPcache | Runs `migrate --force` and `optimize` at startup. The image includes the public storage symlink. |
| `web`       | Nginx 1.27                         | Serves `public/` and built Vite assets on `${APP_PORT:-80}` (healthchecked via `/up`)                                                     |
| `worker`    | `php artisan queue:work`           | Processes queued jobs such as OTP verification emails (`SendOtpNotification`)                                                             |
| `scheduler` | `php artisan schedule:work`        | Runs Laravel scheduled tasks (`routes/console.php`) without host `cron`                                                                   |
| `db`        | MySQL 8.0                          | Persistent `db_data` volume with healthcheck                                                                                              |
| `redis`     | Redis 7 Alpine                     | Available for cache, queues, sessions, and optional Pulse ingestion |

#### 1. Create and configure `.env`

```bash
cp .env.example .env
```

Set the public URL, database password, and permitted browser origin in `.env`. The HTTPS example assumes a TLS-terminating reverse proxy in front of the Nginx container.

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
APP_PORT=80

DB_PASSWORD=your-strong-password
CORS_ALLOWED_ORIGINS=https://app.example.com
```

Compose sets `DB_HOST=db` and `REDIS_HOST=redis` for the PHP services. To use Redis for cache, queues, or sessions, set the corresponding `CACHE_STORE`, `QUEUE_CONNECTION`, or `SESSION_DRIVER` to `redis` and recreate the containers with `docker compose up -d`. Setting `PULSE_INGEST_DRIVER=redis` also requires a separate `php artisan pulse:work` process to move records into Pulse storage.

#### 2. Generate `APP_KEY` and `JWT_SECRET`

With PHP and Composer dependencies installed locally, generate both values in `.env`.

```bash
php artisan key:generate
php artisan jwt:secret
```

You can also generate the values from the app image before starting the stack. Copy the displayed key into `APP_KEY` and the value in brackets from `jwt:secret` into `JWT_SECRET` in `.env`.

```bash
docker compose build app
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
docker compose run --rm --no-deps --entrypoint php app artisan jwt:secret --show
```

#### 3. Build and start all services

```bash
docker compose up -d --build
```

On startup, `app` automatically runs `php artisan migrate --force` and caches config/routes/views/events (`php artisan optimize`).

#### 4. Create the initial admin user

Open Tinker in the running app container and create the first production admin. Use the same PHP snippet in `php artisan tinker` on a manual deployment.

```bash
docker compose exec app php artisan tinker
```

Set the admin's name and email, enter a password at the prompt, and mark the email verified.

```php
$admin = \App\Models\User::create([
    'name' => 'Admin',
    'email' => 'admin@example.com',
    'password' => \Laravel\Prompts\password('Admin password', required: true),
    'role' => \App\Enums\Auth\UserRole::ADMIN,
]);
$admin->markEmailAsVerified();
```

#### 5. Logs & OTP emails

- Container logs stream to `stderr`/`stdout` (`LOG_STACK=stderr`), viewable via `docker compose logs -f`.
- When testing with `MAIL_MAILER=log`, `.env.example` sets `MAIL_LOG_CHANNEL=mail` (a dedicated `stderr` channel at `debug` level in `config/logging.php`), so OTP emails still appear in **`docker compose logs -f worker`** even when `LOG_LEVEL=warning`.
- Configure a real mail transport for production OTP delivery, such as `MAIL_MAILER=smtp` with the appropriate SMTP settings.

#### 6. Useful Docker commands

```bash
# Stream logs from all services (or a specific one like app, web, worker)
docker compose logs -f

# Inspect OTP / queued email logs
docker compose logs -f worker

# Open a MySQL shell inside the db container
docker compose exec db mysql -u root -p laravel

# Run any Artisan command
docker compose exec app php artisan about

# Stop all containers (keeps database & storage volumes)
docker compose down
```

### Option B. Manual server deployment

#### 1. Configure production `.env`

Copy `.env.example` to `.env` for a new deployment and configure the database and mail transport. Serve the application from `public/`.

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com

LOG_CHANNEL=stack
LOG_STACK=daily,json
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

MONITORING_ENABLED=true
MONITORING_LOG_CHANNEL=monitoring
MONITORING_PULSE_LOCAL_PUBLIC=false
MONITORING_HEALTH_ENABLED=true

PULSE_ENABLED=true
PULSE_STORAGE_KEEP="7 days"
# Optional for high-traffic servers:
# PULSE_INGEST_DRIVER=redis
# PULSE_SLOW_REQUESTS_SAMPLE_RATE=0.25
# PULSE_SLOW_QUERIES_SAMPLE_RATE=0.25
```

#### 2. Install, build, migrate, and cache

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

On first deployment, run `php artisan key:generate` and `php artisan jwt:secret` to initialize the two keys. Then migrate and cache the application.

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link
```

#### 3. Run background processes

Use the commands that apply to your configuration.

```bash
# Required when QUEUE_CONNECTION is database or redis
php artisan queue:work --sleep=3 --tries=3

# Optional: records server CPU, memory, and disk usage for Pulse
php artisan pulse:check

# Required if PULSE_INGEST_DRIVER=redis
php artisan pulse:work
```

Run `php artisan schedule:run` every minute from cron, or keep `php artisan schedule:work` running under a process supervisor when you add scheduled tasks. When deploying new code, restart any running queue and Pulse workers.

```bash
php artisan queue:restart
php artisan pulse:restart
```

Use `GET /api/health` for dependency checks and `GET /up` for framework liveness.

## License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

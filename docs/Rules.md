# Laravel Starter Kit coding rules

Read the closest implementation and its feature tests before changing a feature. Preserve the public contract and follow the conventions of that part of the application.

## Architecture and function design

- Keep Laravel's layer-based directories. Group API controllers, services, and notifications by feature within their respective layers. Keep browser controllers under `app/Http/Controllers/Web`.
- Organize Form Requests by transport and then feature. Use `app/Http/Requests/Api/<Feature>` for API requests and `app/Http/Requests/Web/<Feature>` for browser requests. Match PHP namespaces and controller imports to those paths, for example `App\Http\Requests\Api\Auth\LoginRequest` and `App\Http\Requests\Web\Auth\LoginRequest`.
- **Thin Controllers & Separation of Responsibilities:** Keep controllers focused strictly on HTTP request orchestration (reading validated input, coordinating guard/session state, delegating domain work, and returning responses). Never place application-specific business rules, duplicated domain workflows, or multi-step transactional invariants in controllers:
    - **Keep inline in controllers:** straightforward, non-reused Eloquent queries (simple eager loading, basic filtering/sorting, and native pagination), built-in guard/model coordination in authentication controllers when no domain business rules apply, and standalone infrastructure endpoints (such as `HealthController`) with no domain logic.
    - **Extract into Eloquent local scopes:** reusable or sufficiently complex query constraints, such as multi-column or cross-relation search predicates (for example, `Model::scopeSearch()`, as in `Gym::scopeSearch()`).
    - **Extract into dedicated query classes:** complex read, aggregation, or reporting queries only when retrieval complexity genuinely warrants a dedicated class.
    - **Extract into domain services or actions:** application-specific business rules, reusable ownership/access assertions (for example, `TenantContext::assertUserCanAccessGym()`), multi-step transactional invariants (for example, `OtpService::verifyAndExecute()` for timing-safe unknown-user rejection and atomic verify-and-mutate flows), and composed multi-service checks — placed under `app/Services/<Domain>` (injected via typed constructor property promotion) or dedicated actions where appropriate.
    - **Reuse and avoid over-engineering:** centralize duplicated logic by extending an existing cohesive model scope or domain service before creating a new class; avoid injecting multiple services into a controller solely to compose domain checks manually (for example, `GymOnboardingService::findAcceptingOwnerReplayGymId()`); do not refactor compliant controllers merely to reduce line count; and never introduce services, repositories, DTOs, or wrappers solely to relocate simple, non-reused Eloquent queries outside controllers.
- Delegate OTP generation, reuse prevention, timing-safe unknown-user rejection, transactional verification, and delivery to `OtpService`.
- Split a function that performs distinct steps into well-named, single-purpose methods. Keep a high-level method that calls those steps in order and makes the workflow readable without opening each helper. Leave straightforward operations inline.
- Name classes and methods for the feature or behavior they own. Use explicit parameter and return types, and use PHPDoc for array shapes or types PHP cannot express. Put backed enums under `app/Enums/<Domain>` and use uppercase snake-case case names.

## Routes, validation, and access control

- Keep routes organized by transport and feature: define explicit HTTP verb and controller mappings in focused feature files under `routes/api/<feature>.php` (loaded from `routes/api.php`) for API routes and `routes/web/<feature>.php` (loaded from `routes/web.php`) for browser routes. Whenever adding a set of related routes, keep all connected routes together in a single focused feature file under the appropriate transport directory (`routes/api/` or `routes/web/`). Group related actions in a feature controller, using `HealthController` as the example for a standalone invokable endpoint.
- Put guard, role, and throttle middleware on routes or route groups. Use `auth:api` for JWT-protected endpoints and `auth:web` or `guest:web` for browser session routes. Keep JWT refresh outside the `auth:api` group so the JWT guard can process a refreshable token. Use named routes for browser links, form actions, and redirects.
- Apply role restrictions after authentication with `UserRole::middleware(...)`. Use `UserRole` in role checks and assign the intended role server-side on every user creation path, including factory and seeder paths. Keep `users.role` without a database default. Treat `UserRole::USER` as a replaceable factory and test default when adapting the starter kit.
- Define input validation in a dedicated Form Request with array-form rules. Read input through `validated()` or `safe()`. When a typed accessor is useful, use it only on a field covered by those rules. Use the shared `Password::defaults()` policy for new passwords and validate OTPs as six-digit strings to preserve leading zeroes.
- **Reusable Validation Rules:** Centralize reusable validation rules under `app/Validation/`. Keep cross-domain primitives and formats in `GeneralRules` and organize model-specific rules in dedicated classes (e.g., `UserRules`). Alias general rules within model-specific classes where appropriate (e.g., `UserRules::NAME = GeneralRules::NAME`) and reference the model-specific rules when validating model-related fields to preserve a centralized override point. Omit presence rules (`required`, `sometimes`, `nullable`) from shared constants and static helpers. Declare presence rules explicitly within each validation context using the spread operator (e.g., `['sometimes', 'required', ...UserRules::NAME]`). Use static helper methods when rules require runtime builders such as `Password::defaults()` or `Rule::enum(...)`.

- **Input-Level Normalization:** Use the appropriate normalization traits from `app/Traits/Normalizations/` in Form Requests, commands, and services that accept inputs requiring normalization. In Form Requests, normalize inputs within `prepareForValidation()` using appropriate presence and type checks to ensure that invalid input types are handled by the validator rather than causing runtime errors. In commands and services, normalize inputs before validation or querying, as applicable.

    For example, when normalizing an email input:

    ```php
    if ($this->has('email') && is_string($this->input('email'))) {
        $this->merge([
            'email' => $this->normalizeEmail($this->input('email')),
        ]);
    }
    ```

- Reuse named limiters registered in `AppServiceProvider` and configured in `config/rate_limiting.php`. Apply the feature's appropriate tier for sensitive or high-frequency operations. Keep the health probe on its independent `health` tier and preserve the rate-limit headers on a `429` response.

## API contracts and localization

- Always serialize API models and model collections through an explicit `JsonResource` with an allowlist of public fields, even when every current model field is public. Never return raw models or rely on their hidden attributes to define the API contract.
- Use `RespondsWithApi` and `HttpStatus` for business API responses. Use `respondData()` for `data`, `respondDataWithMessage()` for `message` and `data`, and `respondMessage()` for message-only responses. Use `respondPaginated()` with a paginated resource collection to preserve `data`, `links`, and `meta`.
- Use `InteractsWithJwt::respondWithToken()` for the token response, with top-level `access_token`, `token_type`, `expires_in` in seconds, and `user` serialized through `UserResource` when present. Keep the health probe's separate `status`, `checks`, and `timestamp` contract.
- **Centralized Exception Handling (Throw, Don't Render):** Application components (controllers, middleware, services, actions, and domain helpers) are responsible for throwing exceptions, not rendering them.
    - Throw the appropriate exception directly when detecting a business failure or invalid operation: use `BusinessException` (which extends Symfony `HttpException`) with a translated message and `HttpStatus` for business-related failures, and specialized framework exceptions (such as authentication, authorization, or validation exceptions) where appropriate.
    - Never call `abort()`, `abort_if()`, or `abort_unless()` in application-owned code.
    - Never branch on `$request->is('api/*')`, `$request->expectsJson()`, or similar conditions inside application components solely to decide how to throw or render an exception, and never manually construct error responses for failures represented by exceptions.
    - Centralize all exception rendering, HTTP status handling, response formatting, and Web/API content negotiation exclusively inside `withExceptions()` in `bootstrap/app.php`. Keep JSON error responses formatted as `message` and an `errors` object (`Map<string, list<string>>`): field-keyed for `ValidationException`, and an empty JSON object (`{}` via `(object) []`) for non-field business, auth, and throttle errors. Let Laravel's default HTTP exception rendering handle Web HTML error pages.
    - Do not catch exceptions merely to convert them into HTTP responses. Catch exceptions locally only when recovery, cleanup, or exception translation is genuinely required (for example, PRG form-redirect recovery with session errors in a browser workflow).
- Add user-facing messages to both English and Arabic under `resources/lang/` and reference them by grouped keys such as `__('auth.invalid_otp')`. Keep API `Accept-Language` negotiation in `SetAppLocale` and read the supported languages and fallback from app configuration.
- Preserve Scramble inference from routes, Form Requests, Resources, and response code. Use short controller docblocks and group related operations when needed. Keep shared `Accept-Language` and `Accept` parameters in `AddGlobalHeadersExtension` and derive bearer security from route middleware.

## Models, persistence, and notifications

- Use `#[Fillable]` to declare assignable model attributes, `#[Hidden]` for sensitive attributes, and `casts()` for dates, hashes, and enums. Store enum-backed values such as user roles and OTP purposes as strings and cast them on the model. Let the existing `User` password cast handle hashing on writes.
- **Guarded Attribute Updates (Avoiding `forceFill`):** Before calling `forceFill()` to bypass mass-assignment protection, check whether Laravel already provides a dedicated, safer framework method for the operation. Use `forceFill()` only when no built-in alternative exists, and add a brief inline comment explaining why bypassing mass-assignment protection is necessary.

    For example, prefer `$user->markEmailAsVerified()` over `$user->forceFill(['email_verified_at' => now()])->save()`.

- **Attribute Normalization:** Centralize reusable attribute normalization logic in dedicated traits under `app/Traits/Normalizations/`. Apply the appropriate normalization trait within an `Attribute::make(set: ...)` mutator on Eloquent models that persist attributes requiring normalization. Normalize incoming values consistently before validation and querying, and ensure that write operations bypassing model mutators apply the same normalization. When stored and incoming values are consistently normalized, prefer standard Eloquent queries over raw SQL expressions that perform normalization at query time.

    For example, use a `NormalizesEmail` trait to normalize email addresses before storage and querying, allowing the use of `where('email', ...)` instead of `whereRaw('LOWER(email) = ?', ...)`.

- **Centralized Pagination:** Centralize pagination defaults (`default`), maximum client-controlled limits (`max`), and optional FQCN-keyed model overrides (`models`) in `config/pagination.php`. Every application-owned Eloquent model—including authentication models—must use `App\Models\Concerns\HasPagination` so `initializeHasPagination()` sets the resolved page size via Laravel's native `setPerPage()`. Models must rely on the global default unless an explicit requirement justifies a model-specific override in `config/pagination.php`; never duplicate `$perPage` properties or pagination configuration inside individual models. Always call native `paginate()`, `simplePaginate()`, and `cursorPaginate()` without arguments for standard pagination, and never hardcode page sizes in controllers, services, actions, or query classes. Where an endpoint supports client-controlled pagination (such as `per_page`), validate it with `GeneralRules::perPage()` to enforce the configured `max` and fall back to the model's resolved default when omitted. Preserve Laravel's native pagination behavior and avoid pagination services, repositories, or custom paginator abstractions.

- Read and write user-owned records through the owner's Eloquent relationship. Add a constrained foreign key with cascade deletion when the child record's lifetime belongs to its parent, as with OTP codes. Give app-owned schema migrations a complete `down()` method and preserve compatibility with the SQLite test database.
- Use a `DB::transaction()` closure for writes that must succeed together. For example, consume the OTP in the same transaction that updates the password or marks the email verified.
- **Queued Notifications & Transactions:** Any notification dispatched inside or alongside a `DB::transaction()` must implement `ShouldQueue` and call `$this->afterCommit()` (or implement `ShouldQueueAfterCommit`). This ensures Laravel defers enqueueing or executing the notification until the outermost database transaction commits, preventing notifications from being sent if a transaction rolls back—even when an operation is later composed inside a larger transaction. Configure explicit retry settings (such as `$tries` and `$backoff`) on queued notifications so transient delivery failures are retried asynchronously without blocking the request or rolling back committed business state.
- Keep OTPs scoped to a user and purpose. Store only the hash, invalidate earlier unused codes for that purpose on issuance, and enforce expiry and single use. Preserve the generic response for unknown email addresses on OTP send requests and the existing timing mitigation for unknown users during OTP validation. Keep OTP delivery in `SendOtpNotification` and queue it after commit.

## Configuration, browser views, and operations

- Define deployment controls in `config/`, document their environment variables in `.env.example`, and read them through `config()` in application code. Use typed Spatie settings under `app/Settings` and a companion migration under `database/settings` for business values that must be editable at runtime.
- Use Blade for server-rendered screens and the existing Vite and Tailwind entry points for shared assets. Use CSRF-protected forms for session actions. Regenerate the session on login, then invalidate it and regenerate the CSRF token on logout. Keep the starter login view self-contained so it can render without a Vite build.
- Keep API request correlation in `RequestTracingMiddleware` and app-wide monitoring in `MonitoringServiceProvider`. Preserve the configurable `X-Request-Id` response header and shared log context. Use the existing monitoring flags, thresholds, and log channel for new monitoring behavior.
- Keep Pulse authorization in the `viewPulse` gate and require a `SUPER_ADMIN` browser session except for the explicit local opt-in. Use `/up` for framework liveness and `/api/health` for dependency status.
- When extending Docker, keep PHP-FPM, the queue worker, and the scheduler on the same application build. Run startup migrations only on the app service and serve the `public/` directory and built assets through Nginx.

## Tests

- Write Pest feature tests for changed behavior and its important failure cases. Exercise the real HTTP entry point and the guard used by that route. Use `RefreshDatabase` in database-backed feature files and build fixtures with factory states such as `superAdmin()`, `owner()`, and `unverified()`.
- Assert the contract that matters to the caller, including status, envelope, field values or omissions, and validation errors. Verify persisted state or session and token effects when relevant. For localized behavior, send `Accept-Language` and assert the translated response.
- Fake notification delivery when testing sends and assert the recipient and relevant payload. Use the real OTP service to arrange verification tests and Pest's time travel to exercise expiry.
- Run the affected tests with `php artisan test --compact` and format changed PHP with `vendor/bin/pint --dirty --format agent`.

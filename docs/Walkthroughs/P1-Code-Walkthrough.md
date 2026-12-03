# P1 Code Walkthrough — Open a Gym on a 14-Day Trial

Concise developer navigation guide for reviewing Phase 1 (**P1**) by implemented features and execution flow.

---

## 1. Private `SUPER_ADMIN` Bootstrap & Privilege Boundaries

Provisions the initial `SUPER_ADMIN` strictly via Artisan CLI; `DatabaseSeeder` creates zero accounts and legacy `UserRole::ADMIN` / `POST /api/auth/register-admin` have been removed.

**Reading path (in execution order):**

8. [ProvisionSuperAdmin.php](../../app/Console/Commands/ProvisionSuperAdmin.php) — `ProvisionSuperAdmin::handle()`: uses `NormalizesEmail::normalizeEmail()` before validating with `UserRules`, refuses existing emails via indexed `where('email', ...)` without elevating or overwriting them, and creates a verified `SUPER_ADMIN` (`gym_id = null`) without printing the password.
9. [UserRules.php](../../app/Validation/UserRules.php) & [GeneralRules.php](../../app/Validation/GeneralRules.php) — shared validation primitives (`NAME`, `EMAIL`, `newPassword()`) reused across CLI and FormRequests without duplicating rules.
10. [UserRole.php](../../app/Enums/Auth/UserRole.php) — defines `SUPER_ADMIN`, `OWNER`, and placeholder `USER` (legacy `ADMIN` removed).
11. [MonitoringServiceProvider.php](../../app/Providers/MonitoringServiceProvider.php) — `configurePulseAuthorization()`: allows `SUPER_ADMIN` only on the `viewPulse` gate while denying `OWNER`, `USER`, and guests.

    **Tests:** [SuperAdminBootstrapTest.php](../../tests/Feature/P1/SuperAdminBootstrapTest.php)

---

## 2. Web Login & Role-Based Redirects

Keeps `/login` as a single web entry point and routes each role to its portal after regenerating the session (`session()->regenerate()`).

**Reading path (in execution order):**

1. [auth.php](../../routes/web/auth.php) (loaded from [web.php](../../routes/web.php)) — `login` / `login.attempt` (`guest:web` + `throttle:sensitive`) and `logout` (`auth:web`).
2. [AuthController.php](../../app/Http/Controllers/Web/AuthController.php) — `login()` uses `Auth::guard('web')->attemptWhen(...)` with `UserRole::canAccessWebPortal()` so unsupported roles cannot establish a web session (and never fall back to Pulse), while `defaultRedirectFor()` routes `SUPER_ADMIN` to `platform.gyms.index` and `OWNER` to `owner.dashboard` (preserving `redirect()->intended(...)`).
3. [bootstrap/app.php](../../bootstrap/app.php) — `$middleware->redirectUsersTo(...)` redirects already-authenticated `SUPER_ADMIN` / `OWNER` users visiting `guest:web` routes to `UserRole::defaultWebRouteName()` and throws `403` `BusinessException` for unsupported roles.

    **Tests:** [SuperAdminBootstrapTest.php](../../tests/Feature/P1/SuperAdminBootstrapTest.php), [WebAuthTest.php](../../tests/Feature/WebAuthTest.php)

---

## 3. Owner Invitation Issue, Reissue & After-Commit Queued Mail

Allows `SUPER_ADMIN` to send single-use 48-hour owner invitation links without starting a trial, while superseding prior pending links on reissue.

**Reading path (in execution order):**

1. [platform.php](../../routes/web/platform.php) — `platform.*` route group guarded by `auth:web` and `UserRole::middleware(UserRole::SUPER_ADMIN)`.
1. [StoreOwnerInvitationRequest.php](../../app/Http/Requests/Web/Platform/StoreOwnerInvitationRequest.php) — uses `NormalizesEmail` in `prepareForValidation()` and spreads `UserRules::EMAIL` and `GymRules::NAME`.
1. [OwnerInvitationController.php](../../app/Http/Controllers/Web/Platform/OwnerInvitationController.php) — `index()`, `store()`, `reissue()`: thin controller passing `BusinessSettings::$owner_invitation_expiry_hours` to the invitations view and delegating issuance/reissuance to `OwnerInvitationService` without local `try/catch` rendering.
1. [OwnerInvitationService.php](../../app/Services/Onboarding/OwnerInvitationService.php) — `issue()`, `reissue()`, `supersedePendingInvitations()`: throws `ValidationException` when `users` already has the normalized email (`where('email', ...)`), throws `BusinessException` (`403`/`409`) for role or already-accepted failures, supersedes older pending invites, generates a random token storing only its `SHA-256` `token_hash`, computes expiry from `BusinessSettings::$owner_invitation_expiry_hours` (default `48` hours via [2026_10_31_121706_create_business_settings.php](../../database/settings/2026_10_31_121706_create_business_settings.php)), and dispatches the notification inside `DB::transaction()`.
1. [OwnerInvitation.php](../../app/Models/OwnerInvitation.php) — hides `token_hash`, defines relationships, and checks invitation expiry via `isExpired()` / `effectiveStatus()`.
1. [OwnerInvitationNotification.php](../../app/Notifications/Onboarding/OwnerInvitationNotification.php) — `via()` and `toMail()`: `ShouldQueue` with `afterCommit()` and `ConfiguresQueuedRetry` reading retry defaults and per-notification overrides from [notifications.php](../../config/notifications.php) (ensures rolled-back issuances send zero emails).
1. [index.blade.php](../../resources/views/platform/invitations/index.blade.php) — platform invitations UI (never renders plain tokens).

    **Tests:** [OwnerInvitationLifecycleTest.php](../../tests/Feature/P1/OwnerInvitationLifecycleTest.php)

---

## 4. Invitation Acceptance, 336-Hour Trial & Replay Protection

Opens an invitation link, atomically provisions `BillingAccount` + `Gym` + `User` (`OWNER`), computes the exact 336-hour UTC trial window displayed in gym-local time, and handles safe owner replay.

**Reading path (in execution order):**

1. [onboarding.php](../../routes/web/onboarding.php) — `onboarding.invitations.show` and `onboarding.invitations.store` (`throttle:sensitive`).
1. [OwnerInvitationAcceptanceController.php](../../app/Http/Controllers/Web/Onboarding/OwnerInvitationAcceptanceController.php) — `show()` and `store()`: short-circuits authenticated owner replay via `GymOnboardingService::findAcceptingOwnerReplayGymId()` before form validation, runs acceptance, logs in the new owner, regenerates the session, and lets `BusinessException` propagate to the centralized exception handler.
1. [AcceptOwnerInvitationRequest.php](../../app/Http/Requests/Web/Onboarding/AcceptOwnerInvitationRequest.php) — spreads `GymRules::NAME`, `UserRules::NAME`, `UserRules::newPassword()`, `GymRules::tier()`, and `GymRules::TIMEZONE`.
1. Onboarding DTOs under `app/DTOs/Onboarding/` — [AcceptOwnerInvitationData.php](../../app/DTOs/Onboarding/AcceptOwnerInvitationData.php) (input DTO constructed from validated Form Request data, mapping `SubscriptionTier` and redacting `password` in `__debugInfo()`), [OwnerInvitationInspectionResult.php](../../app/DTOs/Onboarding/OwnerInvitationInspectionResult.php), and [OwnerOnboardingResult.php](../../app/DTOs/Onboarding/OwnerOnboardingResult.php).
1. [GymOnboardingService.php](../../app/Services/Onboarding/GymOnboardingService.php) — core onboarding logic accepting `AcceptOwnerInvitationData` and returning `OwnerInvitationInspectionResult` / `OwnerOnboardingResult`:
    - `inspectForDisplay()` & `isAcceptingOwnerReplay()`: permits replay only for the authenticated accepting owner; throws `BusinessException` (`410` `HttpStatus::GONE`) to unauthenticated or foreign visitors without disclosing gym/owner details, and `404`/`409`/`410` for invalid states.
    - `accept()` & `claimPendingInvitation()`: uses `lockForUpdate()` plus a conditional `UPDATE` (`status = 'pending'`, `accepted_at IS NULL`, `expires_at > now`) so concurrent attempts yield at most one winner.
    - `provisionGymTenant()`: atomically creates the three records with `trial_starts_at` and `trial_ends_at` computed from `BusinessSettings::$gym_trial_duration_hours` (default `336` hours via [2026_10_31_121706_create_business_settings.php](../../database/settings/2026_10_31_121706_create_business_settings.php)) in `UTC`, delegating concurrency-safe gym slug creation to [GymSlugService.php](../../app/Services/Gym/GymSlugService.php).
1. [SubscriptionTier.php](../../app/Enums/Billing/SubscriptionTier.php) — authoritative PRD §4.5.1 limits (`150/3/1`, `500/10/1`, `unlimited`).
1. [BillingAccount.php](../../app/Models/BillingAccount.php) & [Gym.php](../../app/Models/Gym.php) — stores tier/trial window and exposes `trialStartsAtLocal()` / `trialEndsAtLocal()` via `setTimezone($this->timezone)` so DST transitions preserve the exact 336-hour duration.
1. Views & status: [accept.blade.php](../../resources/views/onboarding/accept.blade.php), [4xx.blade.php](../../resources/views/errors/4xx.blade.php) (native Laravel HTTP exception view for `409`/`410`), and [HttpStatus.php](../../app/Enums/Http/HttpStatus.php) (`GONE = 410`).

    **Tests:** [OwnerInvitationLifecycleTest.php](../../tests/Feature/P1/OwnerInvitationLifecycleTest.php)

---

## 5. Owner Back-Office & Multi-Tenant Isolation (`PRD §2.1`)

Allows returning owners to access only their own gym workspace and enforces fail-closed tenant scoping across HTTP requests, Eloquent models, and queue workers.

**Reading path (in execution order):**

1. [owner.php](../../routes/web/owner.php) & [bootstrap/app.php](../../bootstrap/app.php) — `owner.*` group protected by `auth:web`, `role:owner`, and the `'tenant'` alias (`IdentifyTenant`).
1. [TenantContext.php](../../app/Services/Tenancy/TenantContext.php) — singleton holding the active `gymId` for the current execution unit.
1. [AppServiceProvider.php](../../app/Providers/AppServiceProvider.php) — `configureTenantWorkerCleanup()`: clears `TenantContext` on `Queue::before`, `Queue::after`, and `Queue::failing` so workers never leak context across jobs.
1. [IdentifyTenant.php](../../app/Http/Middleware/IdentifyTenant.php) — `handle()`: verifies `user->gym_id` exists in `gyms` (throws `BusinessException` with `HttpStatus::FORBIDDEN` when missing/invalid, rendered centrally by [bootstrap/app.php](../../bootstrap/app.php)) and clears `TenantContext` inside `finally`.
1. [GymDashboardController.php](../../app/Http/Controllers/Web/Owner/GymDashboardController.php) — `redirectToGym()` and `show()`: delegates active-tenant and user gym authorization to `TenantContext::assertUserCanAccessGym()` and renders [show.blade.php](../../resources/views/owner/gyms/show.blade.php).
1. [BelongsToGym.php](../../app/Models/Concerns/BelongsToGym.php) — `bootBelongsToGym()`: fail-closed global read scope (`1 = 0` when context is missing), `creating`/`updating`/`deleting` ownership guards, plus `assertOwnedByCurrentGym()` and `existsInCurrentGymRule()`.

    **Tests:** [TenantIsolationTest.php](../../tests/Feature/P1/TenantIsolationTest.php)

---

## 6. Platform Gym Directory for `SUPER_ADMIN`

Lists provisioned gyms and supports searching by gym or owner metadata without exposing private operational data.

**Reading path (in execution order):**

1. [platform.php](../../routes/web/platform.php) & [ListGymsRequest.php](../../app/Http/Requests/Web/Platform/ListGymsRequest.php) — `platform.gyms.index` route and search query `q` validation.
1. [GymController.php](../../app/Http/Controllers/Web/Platform/GymController.php) — `index()`: eager-loads `billingAccount` and `owner` and delegates search filtering across gym/owner fields to `Gym::scopeSearch()`.
1. [index.blade.php](../../resources/views/platform/gyms/index.blade.php) — renders SaaS tier, timezone, and local/UTC trial end.

    **Tests:** [TenantIsolationTest.php](../../tests/Feature/P1/TenantIsolationTest.php)

---

## Shared Schema, Layout & Localization

- **Reversible migrations (`down()` supported):**
    - [create_billing_accounts_table](../../database/migrations/2026_12_02_140151_create_billing_accounts_table.php)
    - [create_gyms_table](../../database/migrations/2026_12_02_140152_create_gyms_table.php)
    - [create_owner_invitations_table](../../database/migrations/2026_12_02_140153_create_owner_invitations_table.php)
    - [add_gym_id_to_users_table](../../database/migrations/2026_12_02_140154_add_gym_id_to_users_table.php) — Note: [User.php](../../app/Models/User.php) intentionally does **not** use `BelongsToGym` because login/CLI lookups by email run before any tenant context exists.
- **Shared layout, normalization, pagination & validation:** [portal.blade.php](../../resources/views/layouts/portal.blade.php), `resources/lang/{en,ar}/{billing,onboarding,tenancy}.php` (`SetAppLocale` is currently attached only to API routes in `bootstrap/app.php`), [NormalizesEmail.php](../../app/Traits/Normalizations/NormalizesEmail.php) (used by FormRequests, CLI, services, and `email()` mutators on [User.php](../../app/Models/User.php) and [OwnerInvitation.php](../../app/Models/OwnerInvitation.php)), [HasPagination.php](../../app/Models/Concerns/HasPagination.php) & [pagination.php](../../config/pagination.php) (applied across all models and used implicitly by `->paginate()` in platform controllers), and [GeneralRules.php](../../app/Validation/GeneralRules.php) / [UserRules.php](../../app/Validation/UserRules.php) / [GymRules.php](../../app/Validation/GymRules.php).

---

## Technical Notes, Caveats & Hotspots

- **Scoped `UniqueConstraintViolationException` attribution & savepoint slug retries (`GymSlugService` + `GymOnboardingService`):** [GymSlugService.php](../../app/Services/Gym/GymSlugService.php) creates gyms inside nested savepoints (`DB::transaction()`), trying the clean base slug first and retrying up to 5 total attempts with a 6-character random lowercase alphanumeric suffix while bounding slugs to `255` characters. Only `gyms_slug_unique`/`gyms.slug` violations trigger slug retries (exhaustion throws `BusinessException` `409` `gym.slug_conflict` preserving the underlying DB cause), only `users_email_unique`/`users.email` violations in [GymOnboardingService.php](../../app/Services/Onboarding/GymOnboardingService.php) map to `onboarding.email_already_registered`, and unexpected DB exceptions propagate unmodified.
- **Validation order in `OwnerInvitationAcceptanceController::store()`:** `AcceptOwnerInvitationRequest` validates before `accept()` runs for non-replay requests, so submitting incomplete fields to an expired token redirects with validation errors (`302`) rather than `410`.
- **Concurrent `OwnerInvitationService::issue()` calls:** no row lock exists on the email address when two SuperAdmins issue invitations for the same email at the exact same instant.
- **Consistent email normalization:** [NormalizesEmail.php](../../app/Traits/Normalizations/NormalizesEmail.php) is enforced at FormRequest, CLI, service, and Eloquent mutator (`User`, `OwnerInvitation`) boundaries so queries use indexed `where('email', ...)` instead of `whereRaw('LOWER(email) = ?')`.
- **`BelongsToGym` mass-query caveat:** write guards rely on Eloquent model events (`creating`/`updating`/`deleting`); mass `Model::query()->update(...)` bypasses model events (though the global `gym` scope still applies), and `DB::table(...)` bypasses both.
- **Queue & Mail Verification (`P1-A4`):** All **84** Pest tests pass, SQLite + `queue:work database` verified Mailpit delivery/rollback/retry, and Docker Compose (`app`/`worker` with `phpredis`, `redis:7-alpine`, `mysql:8.0`, and Mailpit) verified real Redis worker delivery, rolled-back suppression, and Redis delayed-set retry recovery.

# GMS implementation memory

Use this file to recover state between sessions. Verify claims against the [PRD](PRD.md), [coding rules](../Rules.md), [phase roadmap](Implementation-Phases.md), actual code and tests. Template baseline **`96a677b`**. Original planning documents **`55a2b3d`** on `main`. Documentation correction review **2026-12-02**. This baseline records source inspection and explicit user decisions. It contains no business implementation or runtime certification.

## Current project state

- **Implementation** — **P1 is Completed** (implemented end-to-end on branch `main` through commit `1a972ed`; agent verification and human UAT `P1-U1`–`P1-U5` closed on `2026-12-03`). **P2 is In Progress** (implemented end-to-end on `2026-12-04`; agent checks `P2-A1`–`P2-A6` and `G1`–`G6` passed; human UAT `P2-U1`–`P2-U5` pending user confirmation; P3–P26 including P4a remain Not Started).
- **Automated and integration verification** — Full Pest suite passes: **96 passed, 829 assertions** (`php artisan test --compact`, covering 85 starter/P1 regressions + 11 P2 tests across 6 P2 test files), `vendor/bin/pint --dirty --format agent` passed, and `npm run build` passed. `php artisan scramble:analyze --fail-on-empty --fail-on-unknown` reported only the pre-existing starter `Api\HealthController@__invoke` `UnknownType` item (zero auth/P2 regressions). Disposable SQLite + `queue:work database --once --tries=3` + local SMTP capture verified `gms:process-subscriptions` contact-only delivery, rolled-back suppression (`0` jobs/`0` deliveries), and transient SMTP failure retry recovery without duplication (Docker Desktop daemon was not running on this machine, so isolated Compose Redis/Mailpit was not re-run for P2).
- **Human acceptance** — P1 human scenarios (`P1-U1`–`P1-U5`) confirmed by the user on `2026-12-03`. **P2 human scenarios (`P2-U1`–`P2-U5`) are Pending.** P3–P26 UAT, external Flutter/hardware evidence, and release sign-offs remain pending.
- **Business decisions and next step** — U01–U12 and [D04 for P2](#d04) are confirmed. P2 implementation and agent verification are complete and ready for user UAT (`P2-U1`–`P2-U5`). D27 concerns release acceptance.

### Documentation correction review

The [independent audit](Implementation-Plan-Audit.md) describes the original proposal. The user approved corrections on 2026-12-02. Findings below are addressed in planning. The linked checks describe evidence still to be collected.

| Findings      | Correction and remaining gate                                                                                                                                                                                                                                                                                                                                                                                                            |
| ------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| F01, F02      | SuperAdmin-only sibling creation and assigned-owner access are explicit in [P3-U2](Implementation-Phases.md#p3-u2). [P4a](Implementation-Phases.md#p4a) owns the first receipt/close. [P13-U1](Implementation-Phases.md#p13-u1) verifies refusal outside an open shift. D18 governs the selected tender and operator actions.                                                                                                            |
| F03, F04, F10 | [P3-U4](Implementation-Phases.md#p3-u4), [P6-A1](Implementation-Phases.md#p6-a1), [P6-A2](Implementation-Phases.md#p6-a2), [P10-U1](Implementation-Phases.md#p10-u1) and [P14-U1](Implementation-Phases.md#p14-u1) connect real data producers, two-gym identity recovery and concurrent OTP redemption. Identity, channel and discovery policies still gate those paths.                                                                |
| F05, F06, F07 | [P7-A2](Implementation-Phases.md#p7-a2), [P8-A2](Implementation-Phases.md#p8-a2) and [P9-A2](Implementation-Phases.md#p9-a2) cover expired-counter writes, offline rebuilds and full authenticated timing. [P11-A2](Implementation-Phases.md#p11-a2), [P12-A1](Implementation-Phases.md#p12-a1) and [P13-A2](Implementation-Phases.md#p13-a2) cover host changes and competing tenders. D08–D12 supply policy or numerical expectations. |
| F08, F09      | U12 closes non-photo workflow scope. [P18-A1](Implementation-Phases.md#p18-a1) and [P18-A2](Implementation-Phases.md#p18-a2) verify private transfer, quota and reassignment under the future D16 contract.                                                                                                                                                                                                                              |
| F11, F12, F13 | [P1-A2](Implementation-Phases.md#p1-a2) checks fresh bootstrap and starter regressions, [P10-A1](Implementation-Phases.md#p10-a1) preserves HTTP session storage, and [P1-A4](Implementation-Phases.md#p1-a4) checks the first real Redis worker delivery.                                                                                                                                                                               |
| F14, F15      | Same-gym authorizations, observable phase-local UAT and external device acceptance are separate checks. See [P2-U2](Implementation-Phases.md#p2-u2), [P7-U2](Implementation-Phases.md#p7-u2), [P19-A2](Implementation-Phases.md#p19-a2) and [P20-U2](Implementation-Phases.md#p20-u2). Prerequisites distinguish required phases from conditional inputs and the affected decision fragments.                                            |
| F16, F17, F18 | [P23-A2](Implementation-Phases.md#p23-a2) needs D21 passage/accounting outcomes. D27 owns milestone choices. The [matrix](Implementation-Phases.md#prd-coverage-matrix) links directly to individual checks.                                                                                                                                                                                                                             |

### Repository evidence to revisit

The documentation re-audit on 2026-12-02 found 27 slices and 55 required dependency edges. P1 is the sole root. The required graph and the checked conditional payment, class, reporting and reminder scenarios are acyclic. At that review, all 160 original phase checklist IDs survived, with 82 agent checks, 87 human scenarios and 66 PRD matrix rows. The 2026-12-04 P2 plan adds three agent checks and two human scenarios. Local links and checklist anchors were validated. These checks establish planning readiness only.

| Area                         | Verified evidence                                                                                                                                                                                                                                                                                                                                                                | How the next agent should use it                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Backend and version baseline | `composer.json` requires PHP ^8.3 and Laravel ^13.17. `composer.lock` records Laravel v13.39.0, jwt-auth v2.9.3, Scramble v0.13.52, Pulse v1.11.0, Spatie settings 3.10.0 and Livewire v4.4.10. `composer show --direct` reported no installed dependencies.                                                                                                                     | Treat versions as locked, not runtime-tested. Livewire is transitive. Confirm installed versions before coding and obtain approval for new direct dependencies.                                                                                                                                                                                                                                                                                                      |
| Identity/roles               | `routes/api/auth.php`, `config/auth.php`, `app/Models/User.php`, `app/Enums/Auth/UserRole.php`, admin registration controller and seeder at baseline `96a677b`. JWT currently carries role / User has no gym association. Admin and user were the baseline enum values.                                                                                                          | Legacy `UserRole::ADMIN`, `POST /api/auth/register-admin`, `RegistrationController::registerAdmin()`, and the starter seeded admin user were subsequently removed on 2026-12-03 by user decision because `admin` has no GMS business requirement (`RegistrationController::register()` and `RegisterRequest` are retained for future role registration). Preserve `UserRole::SUPER_ADMIN` private CLI bootstrap (`gms:provision-super-admin`) and `UserRole::OWNER`. |
| Browser access               | `routes/web.php`, `app/Http/Controllers/Web/AuthController.php`, `resources/views/auth/login.blade.php`, `app/Providers/MonitoringServiceProvider.php`.                                                                                                                                                                                                                          | Reuse session auth, CSRF and role controls. `AuthController::login()` rejects unsupported roles via `attemptWhen()` (`UserRole::canAccessWebPortal()`), and both `defaultRedirectFor()` and `bootstrap/app.php` `redirectUsersTo()` route `SUPER_ADMIN` to `platform.gyms.index` and `OWNER` to `owner.dashboard` with zero Pulse fallback (`viewPulse` allows `UserRole::SUPER_ADMIN` only, plus explicit local opt-in).                                            |
| Contracts and OTP            | `routes/api.php` loads auth and health; `bootstrap/app.php`, API response concern, UserResource, Scramble header extension, locale/tracing middleware and rate limit config are present. `app/Services/Auth/OtpService.php` and its notification handle hashed, purpose-bound email codes for verify/reset.                                                                      | Preserve named guard/limit behavior and explicit public fields. Add versioned endpoints per slice. Login OTP and phone delivery are new uses. Require approved proof to bind a prior walk-in.                                                                                                                                                                                                                                                                        |
| Schema / settings            | `database/migrations`, `database/settings`, `app/Settings/BusinessSettings.php`, user factory and seeder. Starter infrastructure covers users/role, OTP, jobs/cache, settings and Pulse. Business settings class has no domain properties.                                                                                                                                       | Introduce reversible, tenant-scoped records where first consumed. A global setting cannot be assumed safe for gym-specific business limits. U06 confirms a fresh production installation. Populated disposable fixtures remain useful for migration/rollback regressions.                                                                                                                                                                                            |
| Runtime scaffolding          | `compose.yml` defines app/web, MySQL 8, Redis 7, worker and scheduler. `routes/console.php` has no business schedules. `.env.example` selects database cache/queue and local files. `config/filesystems.php` defines an S3 disk.                                                                                                                                                 | Configure and verify the PRD Redis cache/queue behavior as slices consume it. An S3 configuration entry is not an operational private bucket or an approved upload flow. The Flysystem S3 adapter is suggested by Laravel and absent from the locked packages.                                                                                                                                                                                                       |
| Testing and clients          | `tests/Feature` includes web/JWT auth, verification/reset, localization, rate limiting, monitoring, and P1 onboarding/isolation tests (`AdminRegistrationTest` was removed on 2026-12-03 alongside `UserRole::ADMIN`). `phpunit.xml` selects SQLite memory, array cache and sync queue. Vite/Tailwind assets exist. No Flutter project or gym business feature files were found. | Start from those tests. Supplement SQLite/fakes for locking, Redis, device, storage and gateway evidence. Flutter is delivered externally under U02.                                                                                                                                                                                                                                                                                                                 |
| Project rules                | `AGENTS.md` and `docs/Rules.md` are present. No `.ai/rules` directory was found at this baseline.                                                                                                                                                                                                                                                                                | Recheck scoped rules in each future checkout. Do not create architecture layers or change deployment merely because a phase is planned.                                                                                                                                                                                                                                                                                                                              |

## Phase implementation history

### Phase 2 — Manage SaaS subscriptions and billing failures (2026-12-04)

- **Identity and status** — Phase 2 (`P2`), 2026-12-04, implementing agent on branch `main`. Status: **In Progress** (`P2-A1`–`P2-A6` and `G1`–`G6` complete; human acceptance `P2-U1`–`P2-U5` pending user confirmation).
- **Business behavior** —
    - Configurable default monthly EGP prices (`500.00` Starter, `1,000.00` Growth) and default grace duration (`72` elapsed hours) in `BusinessSettings` (`/platform/billing-settings`) apply only to future uncommitted periods; committed `subscription_periods` retain their tier, `agreed_amount_piasters`, currency (`EGP`), and UTC deadlines. Enterprise requires an individually negotiated price per `BillingAccount`.
    - `SubscriptionCalendarService` anchors monthly billing from the verified first payment's UTC day and `HH:MM:SS` time (or `trial_ends_at` for early first payments), clamping shorter months (e.g., Jan 31 → Feb 28/29) and returning to the anchor day (→ Mar 31).
    - `SubscriptionSnapshotResolver::resolve()` evaluates live state (`trialing`, `active`, `grace`, `restricted`) and effective tier at request/job execution time even before scheduler catch-up. Unpaid trials restrict immediately without grace; unpaid paid renewals automatically enter `grace` at due time with a once-captured `grace_ends_at` snapshot and preserve the previous tier until settlement or restriction. Delayed confirmation of an already-elapsed purchase (`confirmed_at >= ends_at`) records history without reopening live access.
    - `SubscriptionBillingService` handles SuperAdmin-only manual full-amount EGP payment confirmation (idempotent replay on matching reference/payload, `409` on conflict, `paid_at`-driven period selection including fresh post-suspension anchors without accumulating unpaid debt), failure recording (ignoring stale declines on settled periods without extending grace), audited payment corrections (preserving original `REVERSED` payment, actor, reason, and recalculating against original deadlines), unpaid trial tier changes, prepaid trial change refusal + audited agreement revision, scheduled non-prorated renewal changes, and explicit resolution of invalidated over-cap downgrades.
    - `SubscriptionAccessPolicy` and `'subscription'` middleware (`EnsureSubscriptionAllowsOperation`) enforce D04 selective restrictions after ordinary auth and `tenant` checks.
    - `gms:process-subscriptions` (scheduled every minute via `withoutOverlapping(10)`) materializes due renewals, catches up `effective_at` transition events, and queues deduplicated 3-day/1-day reminders and lifecycle/restoration emails via `afterCommit()` strictly to `BillingAccount::billingContact`. Owners view status, effective limits, local/UTC deadlines, and resolution instructions on `/owner/gyms/{gym}` without seeing collection history or sibling gyms.
- **Change map** —
    - Settings & Support: `database/settings/2026_12_04_100000_add_subscription_billing_settings.php`, `app/Settings/BusinessSettings.php`, `app/Support/BillingMoney.php`, `app/Traits/Normalizations/NormalizesExternalReference.php`, `app/Validation/BillingRules.php`, `database/factories/BillingAccountFactory.php` (immutable timestamp fix + states).
    - Enums (`app/Enums/Billing/`): `BillingCurrency`, `SubscriptionStatus`, `SubscriptionPeriodStatus`, `SubscriptionPaymentStatus`, `SubscriptionOperation`, `SubscriptionEventType`, `SubscriptionNoticeType`.
    - Migrations (`database/migrations/2026_12_04_092257`–`092303`): `extend_billing_accounts_for_subscriptions` (with earliest-owner `billing_contact_user_id` backfill), `subscription_periods`, `subscription_payments`, `subscription_payment_failures`, `subscription_payment_corrections`, `subscription_events`, `subscription_notice_deliveries`.
    - Models & Services: `BillingAccount`, `Gym`, `SubscriptionPeriod`, `SubscriptionPayment`, `SubscriptionPaymentFailure`, `SubscriptionPaymentCorrection`, `SubscriptionEvent`, `SubscriptionNoticeDelivery`, `GymOnboardingService`, `app/DTOs/Billing/*` (9 DTOs), `app/Services/Billing/*` (`SubscriptionCalendarService`, `SubscriptionQuotaService`, `SubscriptionSnapshotResolver`, `SubscriptionNoticeDispatcher`, `SubscriptionLifecycleService`, `SubscriptionAccessPolicy`, `SubscriptionBillingService`).
    - Middleware, Jobs, Portals & Copy: `EnsureSubscriptionAllowsOperation` (`'subscription'` alias in `bootstrap/app.php`), `ProcessSubscriptionLifecycle` (`routes/console.php`), `SubscriptionLifecycleNotification`, 8 FormRequests under `app/Http/Requests/Web/Platform/`, `BillingAccountController`, `BillingSettingsController`, `GymController`, `Owner\GymDashboardController`, `routes/web/platform.php`, `resources/views/platform/billing/*`, `platform/gyms/index.blade.php`, `owner/gyms/show.blade.php`, `layouts/portal.blade.php`, `resources/lang/{en,ar}/billing.php`.
    - Dependencies: none added (`composer.json`, `composer.lock`, `package.json` unchanged).
- **Verification** —
    - `php artisan test --compact`: **96 passed (829 assertions)** — includes all 85 starter/P1 regressions (plus updated dynamic P1 rollback step count in `TenantIsolationTest.php`) and 11 new P2 feature tests across `tests/Feature/P2/` (`SubscriptionLifecycleAndCalendarTest`, `SubscriptionAccessPolicyAndIsolationTest`, `SubscriptionTierAndQuotaTest`, `ManualPaymentCollectionAndCorrectionTest`, `SubscriptionNotificationsAndSchedulerTest`, `SubscriptionMigrationsTest`).
    - `vendor/bin/pint --dirty --format agent`: passed.
    - `npm run build`: built `public/build/manifest.json` and Vite/Tailwind assets cleanly.
    - `php artisan scramble:analyze --fail-on-empty --fail-on-unknown`: reported only pre-existing starter `Api\HealthController@__invoke` `UnknownType` warning; zero errors on auth or P2 code.
    - Live worker & SMTP check (`P2-A6`): On disposable SQLite + `QUEUE_CONNECTION=database` + local RFC-5321 SMTP capture sink, verified (1) rolled-back sync transaction left `jobs=0` and `subscription_notice_deliveries=0`, (2) `gms:process-subscriptions` queued 1 `TRIAL_EXPIRING_3D` notice for `contact-owner@gms.local` only (`sibling-owner@gms.local` received none), (3) attempt 1 against unreachable SMTP port `127.0.0.1:19999` failed with `attempts=1, failed_jobs=0`, (4) retry attempt 2 against localhost SMTP delivered 1 message (`387.97ms DONE`, Cairo local `EET` + UTC deadlines) with `jobs=0, failed_jobs=0`, and (5) re-running `gms:process-subscriptions` queued `0` duplicate notices. (Docker Desktop engine was inactive on this host, so isolated Compose `phpredis`/`mysql:8.0`/`mailpit` was not re-run for P2.)
- **Human UAT** — `P2-U1` (Trial/Paid Tier Changes): Pending · `P2-U2` (Sibling Timezone Display & Privacy/Permission Boundary): Pending · `P2-U3` (Reminders, Grace & Restriction Notices): Pending · `P2-U4` (Early/Late/Post-Expiry Payments & Corrections): Pending · `P2-U5` (Over-Cap Downgrade Refusal & Explicit Resolution): Pending.
- **Handoff** —
    - Walkthrough: [P2 Code Walkthrough](../../Walkthroughs/P2-Code-Walkthrough.md).
    - Entitlement & access policy producers: P3 (branches) must consume `SubscriptionQuotaService::evaluate()` / `locationCount()` and `SubscriptionAccessPolicy::assertCurrentTenantAllows(SubscriptionOperation::NEW_OPERATIONAL_WORK)`; P4 (staff/trainers) must implement `SubscriptionQuotaService::activeTrainerCount()`; P5–P6 (members) must implement `SubscriptionQuotaService::activeMemberCount()`; all P3–P25 operational routes/jobs must attach `subscription:<operation>` middleware or call `SubscriptionAccessPolicy::assertCurrentTenantAllows()` after `auth` and `tenant`.
    - Common UAT fixture ready for user testing: Jan 31, 2027 10:00 UTC paid anchor → Feb 28 10:00 UTC due → Mar 3 10:00 UTC restriction (72h grace) → Mar 10 payment buys Feb 28–Mar 31 10:00 UTC; Apr 2 payment starts a fresh Apr 2–May 2 10:00 UTC anchor.

### Phase 1 — Open a gym on a 14-day trial (2026-12-02)

- **Identity and status** — Phase 1 (`P1`), 2026-12-02 (closed 2026-12-03), implementing agent on branch `main` (`1a972ed`). Status: **Completed** (`P1-A1`–`P1-A4`, `G1`–`G6`, and human UAT `P1-U1`–`P1-U5` confirmed by user on `2026-12-03`).
- **Business behavior** —
    - Private deployment bootstrap via `php artisan gms:provision-super-admin` provisions a verified `UserRole::SUPER_ADMIN` (`gym_id = null`), refusing duplicate emails and never elevating existing accounts. Legacy `UserRole::ADMIN`, `POST /api/auth/register-admin`, `RegistrationController::registerAdmin()`, and the starter seeded admin user were removed by user decision (2026-12-03), while `RegistrationController::register()` and `RegisterRequest` remain for future role registration; `DatabaseSeeder` creates zero accounts and `viewPulse` allows `UserRole::SUPER_ADMIN` only.
    - Authenticated `SUPER_ADMIN` signs in via `/login` -> redirects to `/platform/gyms` (SaaS metadata directory + search) and `/platform/invitations` (issue & reissue 48-hour single-use owner invitations). Issuing starts no trial and refuses emails already registered in `users`. Reissue supersedes prior pending links (`SUPERSEDED`).
    - Invited owner opens `/invitations/{token}`, enters gym name, owner name, timezone (`timezone:all`), password, and signup tier (`starter`: 150/3/1, `growth`: 500/10/1, `enterprise`: unlimited/unlimited/multi-branch).
    - Atomic acceptance (`GymOnboardingService::accept`) claims the pending row conditionally inside `DB::transaction()`, checks email conflicts at acceptance (`409`), creates 1 `BillingAccount`, 1 `Gym`, and 1 `User` (`UserRole::OWNER`, `gym_id`), sets `trial_starts_at` (UTC) and `trial_ends_at = +336h` (UTC), displays local times in `$gym->timezone`, logs in the owner (`web` guard + session regeneration), and redirects to `/owner/gyms/{gym}`.
    - Authenticated replay by the accepting owner returns the existing gym/trial without duplicates; unauthenticated/foreign replay returns `410` without disclosing gym/owner/trial data. Expired (`>= 48h`) and superseded links return `410`.
- **Change map** —
    - Enums: `app/Enums/Auth/UserRole.php` (`SUPER_ADMIN`, `OWNER`, placeholder `USER`; legacy `ADMIN` removed on 2026-12-03), `app/Enums/Billing/SubscriptionTier.php`, `app/Enums/Onboarding/OwnerInvitationStatus.php`, `app/Enums/Http/HttpStatus.php` (`GONE = 410`).
    - Migrations: `create_billing_accounts_table`, `create_gyms_table`, `create_owner_invitations_table`, `add_gym_id_to_users_table` (all with reversible `down()`).
    - Models & Factories: `BillingAccount`, `Gym`, `OwnerInvitation`, `User` (`gym_id`, `gym()`), `BelongsToGym` trait, plus factories (`UserFactory::admin()` removed).
    - Tenancy & Auth: `TenantContext` singleton + `Queue::before`/`after`/`failing` context reset in `AppServiceProvider`; `IdentifyTenant` (`'tenant'` middleware alias in `bootstrap/app.php`) and `redirectUsersTo()` role routing; `AuthController` web-portal eligibility check (`attemptWhen` + `UserRole::canAccessWebPortal()`) and explicit portal redirects without Pulse fallback; `MonitoringServiceProvider` `viewPulse` allows `UserRole::SUPER_ADMIN` only; legacy `POST /api/auth/register-admin`, `RegistrationController::registerAdmin()`, `DatabaseSeeder` admin user, and `AdminRegistrationTest` removed (while retaining `RegistrationController::register()` and `RegisterRequest` for future roles).
    - Onboarding & Portals: `OwnerInvitationNotification` (`ShouldQueue`, `afterCommit`, `ConfiguresQueuedRetry`), `OwnerInvitationService`, `GymSlugService`, `GymOnboardingService`, `ProvisionSuperAdmin`, Form Requests under `Web/Platform/` and `Web/Onboarding/`, Controllers under `Web/Platform/`, `Web/Onboarding/`, `Web/Owner/`, routes in `routes/web.php`, EN/AR translations (`onboarding.php`, `billing.php`, `tenancy.php`, `gym.php`), Tailwind v4 Blade views (`layouts/portal.blade.php`, `platform/gyms/index`, `platform/invitations/index`, `onboarding/accept`, `owner/gyms/show`).
    - Dependencies: none added (`composer.json`, `composer.lock`, `package.json` unchanged). `UserResource` and JWT claims unchanged.
- **Verification** —
    - Baseline: `composer install --no-interaction`, `php artisan test --compact` -> **48 passed (202 assertions)** on SQLite `:memory:`.
    - Final automated suite after Pint, legacy `ADMIN` removal, web login hardening, and `GymSlugService` savepoint retry hardening (2026-12-03): `php artisan test --compact` -> **84 passed (589 assertions)** across the starter auth/monitoring/localization/rate-limiting suite and P1 suite (`SuperAdminBootstrapTest`, `OwnerInvitationLifecycleTest`, `TenantIsolationTest`, `WebAuthTest`, covering all tiers, 48h boundary, DST `America/New_York` 336h transition `2026-03-01 07:00:00 EST` -> `2026-03-15 08:00:00 EDT`, conflicts at issue/accept, replay, concurrency/rollback, real-DB slug collision savepoint retries via `GymSlugService`, 255-char slug bound, 5-attempt exhaustion, scoped `users.email` vs `gyms.id` constraint attribution, runtime `BusinessSettings` expiry/trial, `config/notifications.php` retries, and `auth.tokens.hash_algo` checks, `BelongsToGym` fail-closed + related-ID checks, queue context reset, 4-step migration rollback/re-migrate on populated SQLite, zero-account `DatabaseSeeder`, `404` on removed `/api/auth/register-admin`, `SUPER_ADMIN`-only `viewPulse`, explicit `SUPER_ADMIN`/`OWNER` web login + intended redirects, web session denial for unsupported roles without Pulse fallback, and JWT regressions).
    - Style & Assets: `vendor/bin/pint --dirty --format agent` -> `passed`; `npm install --ignore-scripts && npm run build` -> built `public/build/manifest.json` and CSS/JS assets cleanly.
    - Mail & Worker (`P1-A4`):
        - Earlier SQLite + `database` queue check: On disposable SQLite + `Mailpit v1.22.3` (`127.0.0.1:11025`/`18025`) + `php artisan queue:work database --once --tries=3`: (1) committed issue `#1` queued 1 job and delivered to `committed-owner@gms.local` with `Onboarding reference: #1` (no secret URL/tokens recorded); (2) rolled-back transaction left 0 rows, 0 queued jobs, 0 delivered emails; (3) unreachable SMTP failed attempt 1 (`jobs_remaining=1, attempts=1, failed_jobs=0`), then Mailpit restart + attempt 2 delivered `Onboarding reference: #2` to `retry-owner@gms.local` (`jobs_remaining=0, failed_jobs=0`).
        - Docker Compose Redis worker check (2026-12-03): On isolated disposable Compose project `gms-p1-a4` (`app` + `worker` with `phpredis`, `mysql:8.0`, `redis:7-alpine`, `axllent/mailpit`, `QUEUE_CONNECTION=redis`, `MAIL_MAILER=smtp`, `NOTIFICATION_TRIES=3`, `NOTIFICATION_BACKOFF=10`, private `gms:provision-super-admin` bootstrap `#1` for `superadmin@gms.local`):
            1. Committed send: `OwnerInvitationService::issue()` created `#1` (`committed-redis-owner@gms.local`, `Atlas Iron Gym`); live `worker` processed `OwnerInvitationNotification` (`RUNNING` -> `DONE` in `173.63ms`), Mailpit received 1 message matching recipient, subject, `Onboarding reference: #1`, and `/invitations/{64-hex}` link format (without exposing tokens/credentials), with `gyms=0`, `billing_accounts=0`, `failed_jobs=0`, and empty Redis queues (`0`).
            2. Rolled-back suppression: `DB::transaction()` throwing `RuntimeException` after `issue()` for `rolledback-redis-owner@gms.local` (`Phantom Gym`) rolled back cleanly (`owner_invitations=1`, `rolledback_rows=0`, `failed_jobs=0`), left Redis queue/delayed/reserved keys at `0`, triggered zero worker attempts, and left Mailpit at `1` message.
            3. Transient failure & Redis retry recovery: Stopping `mailpit` before `issue()` for `retry-redis-owner@gms.local` (`Recovery Fitness Club`, `#3`) caused `worker` attempt 1 to `FAIL` (`14.26ms`, `Symfony\Component\Mailer\Exception\UnexpectedResponseException`), scheduling 1 delayed retry in Redis (`ZCARD laravel-database-queues:default:delayed = 1`, `failed_jobs = 0`); after restarting `mailpit` and waiting out the 10s backoff, `worker` automatically ran attempt 2 (`RUNNING` -> `DONE` in `14.84ms`), cleared Redis queues/delayed set (`0`), kept `failed_jobs=0`, and delivered `Onboarding reference: #3` to `retry-redis-owner@gms.local` (valid link format confirmed, zero secrets recorded). Disposable containers, volumes, and override config were torn down cleanly.
- **Human UAT** — `P1-U1` (Owner Onboarding): Confirmed (user, 2026-12-03) · `P1-U2` (Invitation Lifecycle): Confirmed (user, 2026-12-03) · `P1-U3` (Tenant Isolation): Confirmed (user, 2026-12-03) · `P1-U4` (Tier Entitlements): Confirmed (user, 2026-12-03) · `P1-U5` (Email Uniqueness): Confirmed (user, 2026-12-03).
- **Handoff** —
    - Bootstrap & Pulse role: `UserRole::SUPER_ADMIN` (`gms:provision-super-admin`) is the sole platform and `viewPulse` role. Legacy `UserRole::ADMIN` and `POST /api/auth/register-admin` have been removed.
    - Entitlement source: `SubscriptionTier` backed enum consumed via `Gym::subscriptionTier()` / `Gym::entitlements()` reading `billing_accounts.subscription_tier`.
    - Tenant boundary: `TenantContext` + `IdentifyTenant` (`tenant` middleware) + `BelongsToGym` (global scope failing closed, `creating`/`updating`/`deleting` ownership guards, `assertOwnedByCurrentGym()`, `existsInCurrentGymRule()`).
    - Portal entry points: `/login`, `/platform/gyms`, `/platform/invitations`, `/invitations/{token}`, `/owner/dashboard`, `/owner/gyms/{gym}`.
    - P1 is fully closed (`P1-A1`–`P1-A4`, `G1`–`G6`, and `P1-U1`–`P1-U5` confirmed on `2026-12-03`). Release-level acceptance remains open until MVP sign-off.
    - P1 handed its billing account, trial dates and entitlement source to P2. The subsequent [D04 decision](#d04) records the approved monthly billing policy.

For each completed **or interrupted** phase, append or update one dated record using the following fields. Never replace pending evidence with a prediction.

- **Identity and status** — phase number, date, agent, commit/branch, agent state, last verified checkpoint and next concrete step.
- **Business behavior** — what a permitted actor can now do through which entry point, limits enforced, failure outcomes and remaining scope.
- **Change map** — significant files/migrations, auth/tenant boundary, integration points, dependencies introduced or changed, and decisions with lasting impact.
- **Verification** — actual commands, environment, results/counts and evidence. Include failure modes, rollback/concurrency results as relevant, known gaps and regression results.
- **Human UAT** — scenario IDs, pending/confirmed/rejected, date and actual human confirmation. Separate backend, Blade, hardware and external Flutter evidence.
- **Handoff** — unresolved issues and owners, safe continuation, next phase connections and contract/export version. Never store tokens, photos, personal records or provider secrets in these notes.

## Architectural and technical decisions

- **U01 — Laravel 13 and JWT. Confirmed by user, 2026-12-02.** Asked whether to retain or change the template stack. User chose “Keep Laravel 13 and JWT.” Use the existing JWT guard for tenant-bound APIs and the web guard for Blade. This preserves the template’s guard behavior and test contracts and changes the technology references in PRD §§2/5/6/8. Affects auth, migration, Flutter contract and every protected endpoint. Evidence: `composer.lock`, `config/auth.php`, `routes/api/auth.php`, `bootstrap/app.php` and `docs/Rules.md`.
- **U02 — Deliver Blade plus APIs here. Flutter is external. Confirmed by user, 2026-12-02.** The user confirmed that this team builds the Blade portals and hands Flutter development to another developer. This repository owns the platform/owner/desk portals, web scanner, REST services and API handoff for trainer/member clients. The external developer implements Flutter on iOS/Android. API verification and device acceptance are separately recorded. Applies to P1–26 and release sign-off.
- **U04 — Enterprise branches are separate gym tenants with shared billing. Confirmed by user, 2026-12-02.** The chosen separation keeps branch operational records scoped to a gym tenant while the organization shares its subscription. Affects P1–5, tenant context, attendance/cache keys, sessions, assigned members, reporting and billing counts. U10 settles sibling creation and owner facility rights. Staff/member mobility and multi-gym identity remain open. P1 delivered `BillingAccount::gyms()` and `Gym::billingAccount()`. P3 owns the sibling-creation workflow.
- **Roadmap organization — technical decision after the audit.** Insert P4a after staffing to deliver an independent open-shift sale and close before reception takes money. Keep P20 for detailed reconciliation and preserve the published P1–P26 IDs. Reuse one seat inventory and one trainer-accountability contract across slices.
- **Unified JSON Error Envelope (`errors: {}`) — Confirmed by user, 2026-12-02.** Replaced the starter kit's polymorphic `errors: [...]` list on `BusinessException`, JWT/auth, and throttle JSON responses in `bootstrap/app.php` with `'errors' => (object) []` (`{}`), preserving `message` for non-field errors and field-keyed `errors` (`Map<String, List<String>>`) for `ValidationException`. This eliminates `List` vs `Map` polymorphism for the external Flutter client and OpenAPI schema. Updated starter error-envelope assertions and `docs/Rules.md` accordingly.

## Approved exceptions and pattern deviations

No exception to `docs/Rules.md` or the template's architecture was approved during planning. U01 is an explicitly approved divergence from the **PRD stack wording** and is recorded above. U02 defines delivery ownership. Preserve confirmed decisions until the user explicitly supersedes them. For any new exception record the rule and component, reason, alternative, scope, approving user/date, risks and future obligation. Future agents must preserve the approved deviation and consult the user before refactoring or reversing it.

## User decisions and clarifications

- **U03 — Trial starts when the owner accepts a SuperAdmin invitation. Confirmed by user, 2026-12-02.** This establishes the actor and exact business event starting the PRD’s 14 days. Sending the invite alone does not consume trial time. Use in P1 onboarding, P2 notices and P26 counts.
- **U05 — Apply the tier selected at signup during the trial. Confirmed by user, 2026-12-02.** The user selected “Use the tier chosen at signup.” The accepted registration must carry that tier’s entitlements into member/trainer/location enforcement in P1–5. Avoid assigning Starter or unlimited privileges implicitly.
  The user reconfirmed U01–U05 during the independent audit on 2026-12-02 and gave the following answers. The [audit decision record](Implementation-Plan-Audit.md#decisions-the-user-confirmed-during-this-audit) contains the reviewed scope. All entries below were confirmed by the user on that date.

- **U06 — Fresh deployment and initial authority.** There are no existing accounts to migrate. An authorized deployment operator privately provisions the named first SuperAdmin. P1 exercises the fresh path and retains starter auth/Pulse regression checks.
- **U07 — Owner invitation lifecycle.** Email a single-use invitation valid for 48 hours. Reissue invalidates the old link. After authentication by the accepting owner, repeat acceptance returns the existing outcome and creates no additional gym or trial. Applies to P1.
- **U08 — Trial clock.** End the trial exactly 14 × 24 hours (336 hours) after acceptance. Display the instant in the gym’s local time. Applies to P1, P2 and P26 trial metrics.
- **U09 — Existing invitation address.** Refuse new-owner onboarding if the email already belongs to an account at issue or acceptance. The original authenticated repeat in U07 remains valid. Later branch access is managed separately.
- **U10 — Branch authority.** SuperAdmin creates Enterprise siblings. An owner manages only assigned gyms. Shared billing grants no additional access. Applies to P3 and downstream authorization.
- **U11 — Reception payments.** Every collection at reception needs an open shift, including memberships, credits and desk-held class seats. P4a owns the first usable receipt/close, P5/P11/P13 and any desk-paid P24 flow consume it, and P20 extends reporting. Tender, refund and correction rules still need D18.
- **U12 — Non-photo documents.** The §2 document reference requires storage capability only. Verify private storage at P18. There is no non-photo document workflow or provisional P3 delivery.
- **2026-12-03 — Removal of legacy starter `UserRole::ADMIN` and `POST /api/auth/register-admin`. Confirmed by user, 2026-12-03.** Because the starter `admin` role has no GMS business requirement in PRD §§1.2/3, `UserRole::ADMIN`, `POST /api/auth/register-admin`, `RegistrationController::registerAdmin()`, `UserFactory::admin()`, the default `DatabaseSeeder` admin user, and `AdminRegistrationTest` were removed, and `MonitoringServiceProvider` `viewPulse` is restricted strictly to `UserRole::SUPER_ADMIN`. `RegistrationController` (centralized `protected function register(RegisterRequest $request, UserRole $role)`) and `RegisterRequest` are retained for future role registration. This supersedes earlier P1/P6/F11 notes about preserving starter `ADMIN` / `register-admin` response shapes, while preserving the remaining unversioned `/api/auth` JWT login, refresh, logout, email verification, and password reset endpoints.
- **2026-12-03 — Gym slug uniqueness, collision format, and future deletion policy. Confirmed by user, 2026-12-03.** `gyms.slug` remains globally unique across the entire platform (including sibling Enterprise branches). `GymSlugService` tries the clean base slug first and falls back to a 6-character random lowercase alphanumeric suffix inside nested savepoints (`DB::transaction()`), capped at 5 total attempts and bounded to `VARCHAR(255)`. Slugs are not reusable after future deletion (with deletion infrastructure deferred to the gym deletion feature).

These decisions supersede the earlier pending questions about legacy mapping, first SuperAdmin, owner invitations, sibling creation, standalone desk receipts and non-photo documents. The PRD remains authoritative for explicit requirements and illustrative examples.

<a id="open-decisions-requiring-user-consultation"></a>

## Business decision register

Each entry identifies its approved and open scope. D04 below records the product owner’s two rounds of P2 decisions. Remaining questions gate only their named behavior. Record future answers with approver, date, rationale and affected checks.

<a id="d03--tenant-facility-and-legacy-data"></a>

### D03 — Tenant and facility access

**Confirmed** U04/U06/U10. **Open scope** P3 facility settings, branch selection and code supply, P4–6 identity/assignment consumers, and later cross-branch access only where used.

A first gym, private bootstrap, sibling creation and owner facility rights are settled. For P3 specify branding/capacity fields, the issuer and permitted sharing of a gym code, and how an authorized owner selects an assigned facility. Decide staff/member mobility and assignment or removal of multi-gym access. Verify selections against distinct tenants under the shared bill.

<a id="d04"></a>

### D04 — Trial, quotas and collections

**Approved for P2 by the product owner on 2026-12-04.** The initial D04 decisions and final clarifications in the P2 planning conversation are the approval record. The final clarifications govern prepaid trial tier changes, late renewals, reminders and corrections. U03/U04/U05/U07–U10 continue to govern onboarding and ownership. The user authorized planning and documentation only. Implementation awaits explicit approval of the updated [P2 plan and acceptance checks](Implementation-Phases.md#p2).

**Terms and price history.** Bill one `BillingAccount` in EGP for one calendar month. The first owner is the designated billing contact. Store configurable Starter and Growth defaults in `BusinessSettings`, following the existing entitlement settings. Development fixtures may use EGP 500 and EGP 1,000 per month respectively as placeholders. Enterprise requires an individually negotiated account price for paid service. On agreement or when a period becomes due, preserve its tier, agreed amount, currency and explicit start/end instants. Current settings or Enterprise terms apply to future uncommitted periods. A change in price leaves committed history intact.

**Calendar and evidence.** All sibling gyms share one UTC anchor day and time. Clamp to the last valid day in a shorter month and return to the original day when possible. Owners see each instant in their assigned gym’s timezone. Trial and grace use elapsed hours. SuperAdmin records externally verified collections, failures and corrections. Confirmation requires the full agreed EGP amount, the correct account and period, and a stable external payment reference. Reconcile short, excess or unverifiable payments externally first. Record the verified external payment time to determine what period was purchased and the administrator’s confirmation time to determine when access can resume. Preserve intervening restrictions. Replayed, concurrent or stale inputs cannot duplicate a settlement or reverse a later valid outcome.

**Lifecycle and effective tier**

| Event | Period, access and tier |
| --- | --- |
| First invitation accepted | Start one 336-hour trial at the selected tier. Invitation replay, a new sibling, recovery and tier changes never reset or extend it. Preserve stored P1 trial dates. |
| First payment made before trial end | Keep the entire trial. The first paid term starts at the trial end. Ordinary trial tier changes are allowed immediately until payment confirmation. After confirmation they require an explicit, authorized and audited SuperAdmin revision of the paid agreement with matching verified payment evidence. Never activate a lower tier over cap at expiry. |
| Trial expires without confirmed payment | Restrict immediately. There are no existing production customers requiring a rollout grace period. For first payment made at or after expiry, start the paid term at the verified payment time. Restore live access on confirmation only if the resulting period is still valid. This same confirmation rule applies to late evidence of early payment. |
| Paid renewal due and unpaid | Start grace at the original due instant, even without a recorded decline. Snapshot its deadline using the then-applicable `BusinessSettings` duration (default 72 elapsed hours). Keep the previous tier and normal authorized operations throughout grace. Repeated failures, delayed jobs, corrections or settings edits cannot extend it. Restrict at the deadline if unpaid. |
| Renewal payment within the original unpaid term | Payment during grace or after restriction within that term purchases the period beginning at the original renewal due time. Keep the existing UTC anchor. Only confirmed settlement of a still-valid term restores live access for the account and its gyms. |
| Payment at or after the end of the entire unpaid term | Start a fresh paid period and UTC anchor at the verified payment time. No additional unpaid periods or historical debt accrue during suspension. A delayed confirmation of an already elapsed purchased period records history without reopening live access. |
| Scheduled paid tier change | Apply at renewal on settlement, without proration or immediate paid upgrades. Validate a downgrade at scheduling and again immediately before activation. Refuse an over-cap change, identify each blocking limit, and preserve existing records and the agreed price. If money was already collected for an invalidated downgrade, require explicit SuperAdmin resolution before confirming settlement or activating the target tier. |
| Incorrect manual confirmation | An authorized SuperAdmin records a correction with the reason, responsible administrator and relevant timestamps. Preserve the original payment. Recalculate access using corrected evidence and the original deadlines. Replaying the correction has one effect. |

**Quotas.** Reuse P1’s `SubscriptionTier`, `Gym::entitlements()` and `BusinessSettings`. Starter allows 150 active members, 3 trainers and 1 location. Growth allows 500, 10 and 1. Enterprise allows unlimited members and trainers and supports multiple branches without a numerical location cap. Count locations across the billing account. Count each distinct member once while they hold an active, unexpired membership. A temporary freeze reserves their slot. Expired memberships and inactive profiles use no slot. Trainers count from activation until deactivation or revocation. Pending invitations use no slot. Reject downgrades that exceed any target limit. Never delete or deactivate records to make them fit.

**Access and communications.** Use one Subscription Access Policy at the relevant web, API, service and job entry points. Evaluate effective deadlines when the request or job executes, including when the scheduler is delayed. Scheduled work records transitions and sends notices. Preserve authentication, role checks, tenant context and worker cleanup. Every assigned owner can see their gym’s tier, limits, state, local deadlines and resolution instructions. SuperAdmin alone can mutate billing or see detailed collection history.

| Operation | While restricted | Owning phase |
| --- | --- | --- |
| Authentication, account recovery, owner billing status, SuperAdmin billing recovery | Permit the authorized identity and billing actions. Shared billing grants no access to sibling workspaces. | P2 exercises current web/JWT and worker paths. |
| New operational work, including admissions, sales and bookings | Deny new activity. During trial, paid service and grace, apply the ordinary role, tenant and quota rules. | P2 defines the policy. Each consumer verifies it when its workflow ships. |
| Checkout of an open visit, including scheduled auto-checkout | Allow the existing visit to close. | P7–P8 and P23 where attendance drives the device. |
| Offline scan reconciliation | Reconcile eligible activity captured before restriction under D09. Allow exits and refuse new admissions attributable to the restricted period. | P9 owns replay and its evidence. |
| Queued communications | Deliver account-security and billing notices. Check the effective policy again before sending an ordinary operational message. | P2 for billing, then each messaging workflow. |
| Already-initiated financial transactions | Allow authorized, idempotent settlement or reversal of the existing transaction. A member payment cannot restore the SaaS subscription. | Receiving settlement workflows, including P12. |

Send financial and subscription email only to the designated billing contact. Send expiration reminders **3 days and 1 day before expiry** for both trial and paid terms, plus lifecycle notices for unpaid trial expiry, entry into grace, restriction and restoration as applicable. A single transition, such as unpaid trial expiry causing restriction, must not generate duplicate notices. Deduplicate each reminder or lifecycle notice across retries and sibling gyms. Reuse after-commit queued delivery. Portal visibility remains per authorized gym owner.

**Deferred scope.** Monthly subscriptions only in P2. Explicit dates and historical prices can support future prepaid fixed-duration offers (for example three or six months). Discount rules, offer catalogs and offer-management screens, installments, partial payments, customer balances, refunds, provider chargebacks, automatic provider collection and billing-contact reassignment are outside this slice. A future provider may supply verified evidence to the same billing workflow. P2 needs no gateway integration. Final commercial defaults can replace the development prices for future uncommitted periods.

**Downstream responsibility.** P3 enforces branch creation, P4 trainer changes, and P5–P6 member activation or reactivation using these definitions. Recheck downgrades against those real counts when the producers arrive. Apply the operation table to each later workflow under G2. P26 may consume account-level history for D24 metrics. D27 owns release timing.

### D05 — Roles and identity

**Confirmed** U06/U07/U09 for initial authority and owner-address conflicts. **Open scope** staff onboarding/revocation in P4, profile/linking in P5, P6 identity/recovery, P7 scanner authentication, P10 biography editing and trainer discovery in P14–16.

Decide whether one person has a shared identity or gym-specific identities, role combinations, gym selection, staff credentials, revocation and proof for walk-in linking. Give the same-person/two-gym example through register, verify/reset, login, refresh, logout and loss of assignment. Specify permitted email/phone and password/OTP combinations, channels, public/protected routes and browser scanner authorization. Identify who can edit profiles/bios and who can discover assigned trainees. P1’s new-owner path is settled.

### D06 — Membership and assignments

**Open scope** P5–8, P11 and P23 for membership, assignment, visit charging and passage outcomes. P20 consumes the approved source for membership receipts.

Who defines plans, assigns trainers, changes profiles/photos and freezes or renews plans? Specify overlapping subscriptions, calendar-month boundaries, freeze allowance and whether expiry moves, activation/payment proof, visit depletion and re-entry, eligibility on exit after expiry/freeze, and counts on reactivation. A profile may exist without an active subscription. Specify no-membership/no-trainer responses and member photo origin/visibility. Example durations are required options. The quoted freeze allowance is illustrative. Specify the last paid visit and manual passage after relay failure. U11 applies whenever activation/renewal collects money at reception.

### D07 — QR issuance and replay

**Affected phases:** 7, with the approved signing contract consumed by 9 and 23. **Status:** Pending clarification.

§4.1 describes device generation and §6.2 server issuance. Choose an authoritative signing flow, device binding and allowed time skew. Define same-window screenshot/replay behavior versus a legitimate fast exit; 30-second expiry alone cannot prevent a live screenshot. Specify scanner/operator credentials, reaction to stale/invalid codes and duplicate keys for retried reads. Recommend a server-issued short-lived payload if the Flutter client can obtain it on demand.

### D08 — Occupancy definitions and measurements

**Affected phases:** 3, 7–9. **Status:** Pending clarification.

Two Redis key spellings occur in §4.1. Select one tenant/branch-scoped key (routine technical choice once scope is known). Agree on hot/cache miss/stale behavior including no-DB reads, measurement of sub-millisecond API vs <2 ms Redis example, percentile, load, network boundary and recovery. Define fractional bands 40–41/75–76, zero capacity, time zones, four-week hourly average (time-weighted headcount or sampled averages), missing hours and freshness. Define automatic-exit event time for history. Provide a numerical four-week fixture and define the SQL budget of the complete protected request with auth, limits, history and serialization. Benchmark Redis separately. Cache recovery must preserve live counts on a write after expiry and during offline replay.

### D09 — Offline authority

**Affected phases:** 9, 23. **Status:** Pending clarification.

Choose capture-only versus permitted provisional door access. Define how stale signatures are checked at capture, trusted time/device identity, maximum age, buffering/retention and discard policy. Specify sync conflicts with a second scanner, changed membership, shift/user change or an automatic exit. Capture-only preserves server authority. Provisional access keeps the door operating with reconciliation risk.

### D10 — Session lifecycle

**Affected phases:** 10–13 and 21 where host changes affect qualifying service. **Status:** Pending clarification.

Define who may see schedules/bios, how trainers and rooms are identified, edit/cancel/overlap rules after bookings, class eligibility, facility timezone, exact two-hour cutoff and response for a repeat booking. Specify how open screens learn a seat reopened, including freshness target. The ban on background polling/WebSockets concerns occupancy. It does not select a sessions transport. Identify the permitted editor and production source for trainer bio and room. Specify allowed host changes and resulting seats, credits, card settlement/refunds and member feedback after reservations or holds exist.

### D11 — Credits and online payments

**Affected phases:** 5 and 10–13 for entitlement/pricing/settlement, then 20–22 and 24 where the approved tender is used. **Status:** Pending clarification.

Define included class passes and how credits are earned/bought, expire and are restored. Select gateway, currency/tax, source of truth, seat hold while paying, late callback and customer refund/cancellation rules. Authorize payment flow/tests including last-seat collision. Reserving before payment reduces paid-but-full cases. It temporarily removes a seat. Agree receipt visibility and reporting ownership.

### D12 — Pay at desk

**Confirmed** U11 requires an open shift at reception. **Open scope** P13 method, actor, cutoff and settlement details and P20 reporting attribution.

Approve the fourth booking method, who may confirm, how the 30-minute expiry interacts with the two-hour cancellation cutoff, near-start requests and late tender. Creating the tentative hold is distinct from taking payment. At collection the shift must be open. No-shift refusal and retry must preserve the hold deadline, inventory and receipt integrity.

### D13 — Programming content

**Affected phases:** 14–15. **Status:** Pending clarification.

Clarify shared master exercise library vs §7 gym-owned exercises/foods, content source/licensing, who curates it, personal/gym template access and whether assignments are snapshots or receive later edits. Define active or multiple plans per member and reassignment. Confirm diet grams vs percentages ('ratios ... In grams'), permitted units/targets, food item selection and whether hydration is numeric or guidance. Snapshot assignment preserves personal overrides. Linked plans propagate changes.

### D14 — Daily accountability

**Affected phases:** 16–17 and 19 for check-in state. **Status:** Pending clarification.

Define local day and week, edit/backfill/multiple submissions, required values, rating on rest days, calorie bounds, note length, partial/completed/missed classification, unassigned days and assignment history visibility. Define who reads trainer feedback and whether a plan adjustment means an annotation or changes the active plan. These choices change calendar colors and compliance totals.

### D15 — Body metric calculations

**Affected phases:** 17. **Status:** Pending clarification.

Approve weight unit conversion/rounding, supported circumference units, plausible ranges, multiple readings in a day, seven-day missing-data denominator, calorie averaging and workout consistency formula. Averages over observations and over calendar days yield different trends. Provide one expected chart for a sparse week.

### D16 — Photo interval and storage contract

**Affected phases:** 18 photo intake and external viewer. **Status:** Pending clarification.

§§6.4/9.6 specify a rolling seven-day database limit, §4.3 allows biweekly. Is seven days universal or may a gym choose a stricter interval? Specify pose completeness, replacement/deletion and retry quotas. Choose client-to-storage pre-sign/finalize or server-validated multipart with a secure storage flow. Reconcile §9.6 validation before issuing keys with verifying actual bytes after upload. Confirm exact byte/pixel units, retention, link lifetime, reading permissions and S3 policy/provider. Agree what can be bounded before transfer, how actual bytes are validated, what incomplete objects may be read, and the disposition of issued links after trainer removal. A client size declaration alone cannot prove the file’s size.

### D17 — Push reminders

**Affected phases:** 19. **Status:** Pending clarification.

Approve opt-in/out surface, timezone, schedule (8 PM is illustrative), quiet/completed-day handling, multiple devices and delivery target. Provide FCM sandbox access through the proper secret channel and a mobile test contact. Device registration and provider acceptance alone do not prove OS delivery.

### D18 — Cash accounting

**Confirmed** U11. **Open scope** P4a initial till rules, P5/P11/P13 desk collections, P20 reconciliation, P22 reporting and P24 if reception takes store payments.

For P4a settle permitted operators, opening float, tender, currency/rounding and close procedure for one counter sale. For later reporting define owner actions on another clerk’s shift, overlapping/overnight shifts, payouts, corrections/reopening, card sources and returns. Specify receipt attribution, close/post outcomes and reconciliation for each new sale. Reuse U11 for every desk collection.

### D19 — Payroll basis

**Affected phases:** 21–22. **Status:** Pending clarification.

Define pay period, fixed salary proration, when a session earns commission, PT attribution, gym/trainer split, cancellations, refunds, rounding and retroactive rate changes. Specify evidence of completed service if required. A booked class and a delivered class can produce different payroll. Identify who can confirm service without granting payroll access.

### D20 — Gym accounts

**Affected phases:** 22, 24, 26. **Status:** Pending clarification.

Define report set, cash vs accrual recognition, income/cost sources (including expenses not captured at POS), dates, branch consolidation, currency, tax, discounts, refunds, salary and variance treatment. Agree on a sample P&L with expected totals before claiming report accuracy.

### D21 — Turnstile

**Affected phases:** 23. **Status:** Pending clarification.

Obtain supported device, webhook direction/spec, trust model, acknowledgement/retry semantics, physical operating constraints, outage/manual operation and authorized configuration role. Device-initiated decisions and server-command relays have different failure behavior. Test on an approved safe setup before onsite acceptance. Give expected attendance, restricted visits and live occupancy for failed opening, confirmed manual passage and repeated acknowledgement.

### D22 — Store

**Affected phases:** 24. **Status:** Pending clarification.

The only explicit requirement is an in-app supplement/merchandise store. Define seller/buyer roles, item and price management, inventory, payments, pickup vs shipping, cancellation/refund/fulfillment and receipts. A pickup-only offering and shipped orders require different data and staffing. Confirm an example sale and failure case before building either.

### D23 — WhatsApp

**Affected phases:** 25. **Status:** Pending clarification.

Select Twilio or local gateway, sender identity, opt-in/out, events, templates/languages, timing, retries, receipt visibility and authorized operators. Membership-expiry and class reminders have different source data. Obtain test-number access and approved content before sending any messages.

### D24 — Platform reporting

**Affected phases:** 26. **Status:** Pending clarification.

Choose metrics, dimensions, time windows, audiences and definitions (e.g. Trial count versus paying gyms) and which health signals to display. Use aggregate platform data and existing diagnostic controls. A metric illustrating a choice is not a required KPI.

### D25 — Objects and stack boundaries

**Confirmed** U12 for documents. **Open scope** P18 storage provider/integration and representative database/provider environments for slices whose verification depends on them.

Non-photo documents need only storage capability. P18 verifies private storage with the first photo workflow. Select the approved integration/test environment and obtain the required approval before changing dependencies. Compose MySQL is an available PRD option. Verify the intended database where locking or database-specific behavior matters.

### D26 — Mobile contract and performance

**Open scope** external acceptance/handoff in P6–8, P10–19 and P24, the P8 response envelope, device performance and release sign-off.

§6.2 shows bare top-level occupancy fields, while Rules.md requires a data envelope. Recommend the standard envelope with the listed fields inside data and confirm with the user/client before freezing the contract. Specify the boundary for Flutter’s 60fps target, test device set, mobile UAT owner and delivery/sign-off process. Keep the documentation export aligned with working APIs and each platform’s observed result.

### D27 — Release scope

**Open scope** MVP and growth acceptance. This is a milestone decision. P2 conversion, P19 reminder delivery, P22 owner reporting, P26 metrics and external client evidence are subject to this milestone choice.

The PRD requires paid SaaS billing, owner P&L, platform metrics and optional reminders without assigning every capability to a launch checkpoint. Ask the release owner which must pass at MVP and which external evidence is required. Include P4a in any milestone taking reception payments. Record the agreed scope and run the applicable F2–F8 journeys at each milestone. This milestone choice does not block the P2 implementation plan.

## Known issues, conflicts and technical debt

These are planning findings. No runtime defect or test failure is claimed.

| Finding                                                                                                               | Impact and next action                                                                                                                                                                                                                                                                                                                                   |
| --------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| §8 MVP checkmarks conflict with the repository baseline.                                                              | Treat every gym feature as pending until its slice has implementation, test evidence and separate UAT state. Preserve the PRD as supplied.                                                                                                                                                                                                               |
| §2/§5/§6 framework/auth conflict with template.                                                                       | Resolved by U01 and the 2026-12-03 removal of legacy `UserRole::ADMIN` / `POST /api/auth/register-admin`. Audit existing app clients and starter tests during migration of roles and tenant binding. Preserve unversioned JWT login, refresh, logout, verification/reset, and `SUPER_ADMIN`-only Pulse boundaries unless an explicit change is approved. |
| Example v1 occupancy response has no standard envelope. Browser session scanner calls an API route.                   | Resolve D05/D26 without bypassing role checks, session CSRF or Rules.md resource envelopes. Collaborate with Flutter developer on the documented client contract.                                                                                                                                                                                        |
| Offline local timestamps, 30-second signatures and automatic exits can disagree.                                      | P7/P9 need approved replay/conflict rules. §4.1 also uses two spellings for one occupancy counter. Select one scoped key and recovery model in P7/P8.                                                                                                                                                                                                    |
| Desk payment missing from booking methods / included/credits named without policy / photo transport/cadence conflict. | Resolve D11/D12 before desk sales and D16 before uploads. Preserve individual requirement rows and update verified API export.                                                                                                                                                                                                                           |
| Provider evidence for storage, FCM, class payments, relay and WhatsApp is outstanding. | Use approved sandboxes in the consuming phase. P2 exercises manual payment evidence and the existing scheduler, Redis worker and disposable mailbox. |
| No installed Composer dependencies in the planning checkout.                                                          | No runtime tests or API exports were run. Establish the suite baseline before coding and verify installed versions and deployment settings.                                                                                                                                                                                                              |
| Growth integrations have incomplete business specifications.                                                          | D21–D23 gate only their device/store/messaging paths. U12 settles non-photo document scope.                                                                                                                                                                                                                                                              |
| Device UI and delivered-client performance depend on an external developer.                                           | Keep device UAT pending until evidence is supplied. Do not mark product readiness based on backend-only evidence.                                                                                                                                                                                                                                        |

## Cross-phase dependencies

- **Tenant and tier.** P1 sets initial rights. [D04](#d04) governs P2 changes, restrictions and period history. P3 enforces location caps and U10 sibling rights, P4 counts active trainers, and P5–P6 enforce member slots on activation or reactivation. P26 distinguishes billed accounts from gym tenants.
- **Who may see whom.** P4’s staff and P5’s member/assignment records drive P6 identity, P7 eligibility and P14–18 assigned-member reads. Recheck assignment/role changes for existing JWTs, cached resources, background work and photo access. Shared billing alone cannot authorize cross-branch access.
- **Attendance.** P7’s permanent event history backs P8’s Redis count, hourly series and automatic checkouts, P9’s replay and P23’s relay. Keep a single event identity across recovery and distinguish a retry from a real exit. A failed relay can require a separate operator outcome.
- **Reception and class money.** P4 → P4a open/collect/close. P4a precedes every desk collection in P5/P11/P13 and any desk-funded P24 order. Profile registration and non-desk funding are independent of the drawer. P10 → P11 shared inventory → P12/P13 payment-specific confirmation. The later method reruns mixed last-seat and host-change outcomes. P20 extends P4a reporting and reconciles available receipts. P21/P22 consume agreed earnings and financial sources. No future class receipt is needed to open and use the first drawer.
- **Trainer/mobile reads.** The first of P14–16 supplies normal trainer selection from P5 assignments. P14 and P15 each deliver a complete assigned reference plan. P16 introduces the real calendar/history endpoint. P17 and P18 add series/gallery to it while preserving existing consumers. P19 depends on identity, consent and reflection state. Export the actual API at each delivery.
- **Integrations and delivery.** P23 needs the attendance decision and offline policy. P24 needs the approved payment/fulfillment route. P25 depends on the event that the user chooses. P26 uses subscription/health sources. Global financial visibility is limited to SaaS. A later report, chart or physical device is never a substitute for the earlier slice’s own working path.

## Handoff notes and maintenance

1. Resume with `docs/Rules.md`, relevant PRD sections, full phase roadmap, this memory and the actual code/tests. Inspect other files whenever scope or behavior is unclear. Check the working tree, current commit, outstanding changes and prior phase evidence before editing.
2. Ask the user when different interpretations change behavior, permissions, financial outcomes, acceptance criteria or business-impacting architecture. Explain options, implications and a recommendation when appropriate. Record the actual answer and update the affected phase, matrix and UAT. An unanswered prompt or a recommended option is not approval.
3. Update this memory **after every phase, before ending an incomplete session, on any significant decision or new blocker, on user approval/clarification, and before a handoff or context switch**. Sync current state and status in the plan, completion evidence and user UAT independently.
4. Keep entries compact and factual. Mark superseded decisions with replacement ID, date and affected state. Investigate disagreements among code, PRD, Rules.md and decisions. Pause the disputed path, keep independent work moving and retain history. Preserve approved pattern exceptions unless explicitly superseded.
5. The P2 plan is ready for the user’s explicit implementation approval. After approval, start from P1 onboarding, tenant and mail evidence, use the approved manual collection workflow and record P2 implementation, verification and human acceptance independently.

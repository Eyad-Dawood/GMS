# P2 Code Walkthrough — Manage SaaS Subscriptions and Billing Failures

Concise developer navigation guide for reviewing Phase 2 (**P2**) by implemented features and execution flow.

---

## 1. Billing Settings, EGP Money & UTC Monthly Anchor Calendar

Centralizes configurable Starter/Growth monthly prices and default grace hours in `BusinessSettings`, exact piaster arithmetic, and UTC month-end clamping rules.

**Reading path (in execution order):**

1. [2026_12_04_100000_add_subscription_billing_settings.php](../../database/settings/2026_12_04_100000_add_subscription_billing_settings.php) — adds `starter_monthly_price_piasters` (`50000`), `growth_monthly_price_piasters` (`100000`), and `subscription_grace_duration_hours` (`72`).
2. [BusinessSettings.php](../../app/Settings/BusinessSettings.php) — typed billing settings properties and `monthlyPricePiastersFor(SubscriptionTier)` helper (`null` for Enterprise).
3. [BillingSettingsController.php](../../app/Http/Controllers/Web/Platform/BillingSettingsController.php) & [UpdateBillingSettingsRequest.php](../../app/Http/Requests/Web/Platform/UpdateBillingSettingsRequest.php) — SuperAdmin settings editor (`edit()`, `update()`), applying changes only to future uncommitted periods while leaving committed period prices untouched.
4. [BillingMoney.php](../../app/Support/BillingMoney.php) & [BillingRules.php](../../app/Validation/BillingRules.php) — `egpToPiasters()` integer string parsing (zero float rounding), `formatPiasters()`, and centralized EGP/reference/reason/UTC validation rules.
5. [SubscriptionCalendarService.php](../../app/Services/Billing/SubscriptionCalendarService.php) — `nextMonthlyDeadline()` and `extractAnchor()`: clamps shorter months (e.g., Jan 31 → Feb 28/29 → Mar 31) and preserves the account's original UTC anchor day and `HH:MM:SS` time.
6. [BillingAccountFactory.php](../../database/factories/BillingAccountFactory.php) — fixed mutable `now()->utc()` bug using `now()->toImmutable()->utc()` and added `enterprisePrice()`, `withBillingContact()`, and `expiredTrial()` states.

    **Tests:** [SubscriptionLifecycleAndCalendarTest.php](../../tests/Feature/P2/SubscriptionLifecycleAndCalendarTest.php), [SubscriptionTierAndQuotaTest.php](../../tests/Feature/P2/SubscriptionTierAndQuotaTest.php)

---

## 2. Subscription Lifecycle Evaluation & Automatic Expiry/Grace

Evaluates live subscription state and effective tier at execution time without requiring a prior scheduler run, and atomically records due renewal periods, snapshotted grace deadlines, and catch-up audit transitions.

**Reading path (in execution order):**

1. [SubscriptionStatus.php](../../app/Enums/Billing/SubscriptionStatus.php), [SubscriptionPeriodStatus.php](../../app/Enums/Billing/SubscriptionPeriodStatus.php), [SubscriptionEventType.php](../../app/Enums/Billing/SubscriptionEventType.php) — backed lifecycle enums (`TRIALING`, `ACTIVE`, `GRACE`, `RESTRICTED`).
2. [BillingAccount.php](../../app/Models/BillingAccount.php), [SubscriptionPeriod.php](../../app/Models/SubscriptionPeriod.php), [SubscriptionEvent.php](../../app/Models/SubscriptionEvent.php) — period price/date commitments, snapshotted `grace_starts_at`/`grace_ends_at`, and audit event trail.
3. [GymOnboardingService.php](../../app/Services/Onboarding/GymOnboardingService.php) — `provisionGymTenant()`: assigns the first accepting owner as `billing_contact_user_id`.
4. [SubscriptionSnapshot.php](../../app/DTOs/Billing/SubscriptionSnapshot.php) & [LifecycleSyncResult.php](../../app/DTOs/Billing/LifecycleSyncResult.php) — typed snapshot and sync output DTOs.
7. [SubscriptionSnapshotResolver.php](../../app/Services/Billing/SubscriptionSnapshotResolver.php) — `resolve()`: pure read-only state evaluation orchestrating `resolvePaidPeriods()`, `resolveDuePeriod()`, `resolveActivePeriod()`, and `resolveLatestPaidPeriod()` and delegating to `buildTrialSnapshot()`, `buildActiveSnapshot()`, `buildGraceSnapshot()`, and `buildRestrictedSnapshot()` (backed by `makeSnapshot()`) to compute live state (`TRIALING`, `ACTIVE`, `GRACE`, `RESTRICTED`), preserve the previous tier during unpaid grace, enforce delayed-confirmation cutoff (`confirmed_at >= ends_at` cannot reopen live access), and block over-cap activation (`activationBlockedByQuota`).
8. [SubscriptionLifecycleService.php](../../app/Services/Billing/SubscriptionLifecycleService.php) — `syncAllAccounts()` & `syncAccount()`: transactional synchronization orchestrating `lockAccountForSync()`, `resolveSyncedSnapshot()`, `recordMissedTransitions()`, `persistAccountSnapshot()`, and [SubscriptionNoticeDispatcher.php](../../app/Services/Billing/SubscriptionNoticeDispatcher.php) (`dispatchDueNotices()`) to materialize `DUE` renewals with a once-captured grace deadline, skip unpaid debt accumulation after a full unpaid term elapses, and record missed transitions with their true `effective_at` timestamps.
9. [Gym.php](../../app/Models/Gym.php) — `subscriptionTier()` delegates to `SubscriptionSnapshotResolver::resolve()` for live effective tier; `formatLocalDeadline()` renders UTC instants in `$gym->timezone`.

    **Tests:** [SubscriptionLifecycleAndCalendarTest.php](../../tests/Feature/P2/SubscriptionLifecycleAndCalendarTest.php), [SubscriptionNotificationsAndSchedulerTest.php](../../tests/Feature/P2/SubscriptionNotificationsAndSchedulerTest.php)

---

## 3. Centralized Subscription Access Policy & Tenant Isolation

Enforces D04's selective restriction rules at request and job execution time after authentication and tenant resolution while preserving authentication, recovery, owner billing visibility, checkout, offline reconciliation, and existing settlements.

**Reading path (in execution order):**

1. [SubscriptionOperation.php](../../app/Enums/Billing/SubscriptionOperation.php) — maps each operation category to `allowedWhenRestricted()`.
2. [SubscriptionAccessPolicy.php](../../app/Services/Billing/SubscriptionAccessPolicy.php) — `evaluate()`, `allows()`, `assertAllows()`, and `assertCurrentTenantAllows()` (reusing `TenantContext`).
3. [EnsureSubscriptionAllowsOperation.php](../../app/Http/Middleware/EnsureSubscriptionAllowsOperation.php) & [bootstrap/app.php](../../bootstrap/app.php) — registers the `'subscription'` middleware alias to enforce operation gates on tenant routes.

    **Tests:** [SubscriptionAccessPolicyAndIsolationTest.php](../../tests/Feature/P2/SubscriptionAccessPolicyAndIsolationTest.php)

---

## 4. Tier Changes, Quotas & Audited Agreement Revisions

Enforces location, trainer, and active-member caps across trial changes, scheduled renewal changes, and period revisions without deleting or deactivating existing tenant records.

**Reading path (in execution order):**

1. [SubscriptionQuotaService.php](../../app/Services/Billing/SubscriptionQuotaService.php) & [TierQuotaEvaluation.php](../../app/DTOs/Billing/TierQuotaEvaluation.php) — evaluates `locationCount()` across `BillingAccount::gyms()` alongside extension points `activeTrainerCount()` (P4) and `activeMemberCount()` (P5/P6), throwing localized `ValidationException` messages per blocking limit.
2. [SubscriptionAgreementService.php](../../app/Services/Billing/SubscriptionAgreementService.php):
    - `updateEnterprisePrice()`: sets negotiated Enterprise monthly price for future uncommitted periods.
    - `changeTrialTier()`: switches unpaid trial tier while preserving exact `trial_starts_at`/`trial_ends_at`, refusing once a prepaid term is confirmed (`409`).
    - `scheduleTierChange()` / `cancelScheduledTierChange()`: queues non-prorated renewal tier switches after validating target quotas and pricing.
    - `revisePeriodAgreement()`: supersedes a `DUE` period (via `resolveDuePeriodAgreement()` for explicit resolution of invalidated downgrades while preserving grace deadlines) or an unstarted prepaid trial `PAID` period (via `revisePrepaidTrialAgreement()` requiring matching payment evidence).

    **Tests:** [SubscriptionTierAndQuotaTest.php](../../tests/Feature/P2/SubscriptionTierAndQuotaTest.php)

---

## 5. Manual Payment Collection, Failures & Attributable Corrections

Records externally verified full-amount EGP payments, separate payment failures, and audited reversals while preventing duplicate settlement or extended grace.

**Reading path (in execution order):**

1. [NormalizesExternalReference.php](../../app/Traits/Normalizations/NormalizesExternalReference.php) — trims and uppercases references in FormRequests and model mutators (`SubscriptionPayment`, `SubscriptionPaymentFailure`, `SubscriptionPaymentCorrection`).
2. Billing DTOs under `app/DTOs/Billing/`: [ConfirmManualPaymentData.php](../../app/DTOs/Billing/ConfirmManualPaymentData.php), [RecordPaymentFailureData.php](../../app/DTOs/Billing/RecordPaymentFailureData.php), [CorrectManualPaymentData.php](../../app/DTOs/Billing/CorrectManualPaymentData.php), [RevisePeriodAgreementData.php](../../app/DTOs/Billing/RevisePeriodAgreementData.php), [PaymentConfirmationResult.php](../../app/DTOs/Billing/PaymentConfirmationResult.php), [PaymentCorrectionResult.php](../../app/DTOs/Billing/PaymentCorrectionResult.php).
3. [SubscriptionPaymentService.php](../../app/Services/Billing/SubscriptionPaymentService.php):
    - `confirmManualPayment()`: locks account and external reference, handles idempotent replay vs `409` conflict, selects or materializes period from `paid_at` (early trial, post-trial, in-term renewal, or fresh post-suspension anchor), validates quotas and exact EGP amount, commits payment/period/anchor atomically, and queues `SUBSCRIPTION_RESTORED` if live access reopened.
    - `recordPaymentFailure()`: flags stale declines on settled periods (`ignored_as_stale = true`) and never extends captured grace deadlines.
4. [SubscriptionPaymentCorrectionService.php](../../app/Services/Billing/SubscriptionPaymentCorrectionService.php):
    - `correctPayment()`: marks the original payment `REVERSED`, creates an audited `SubscriptionPaymentCorrection` (actor, reason, `correction_reference`), reverts the period (`DUE` or `VOIDED`) without restarting grace, and recalculates live access against original deadlines.
5. [BillingAccountConsoleQuery.php](../../app/Queries/Billing/BillingAccountConsoleQuery.php), [BillingAccountConsoleData.php](../../app/DTOs/Billing/BillingAccountConsoleData.php), [BillingAccountController.php](../../app/Http/Controllers/Web/Platform/BillingAccountController.php) & [platform.php](../../routes/web/platform.php) — read-only billing console query + `SUPER_ADMIN`-only endpoints with `throttle:sensitive` on all mutations.

    **Tests:** [ManualPaymentCollectionAndCorrectionTest.php](../../tests/Feature/P2/ManualPaymentCollectionAndCorrectionTest.php)

---

## 6. Scheduled Processing, Contact-Only Notices & Portals

Runs periodic lifecycle synchronization, delivers deduplicated billing-contact notices after commit, and separates SuperAdmin collection history from owner workspace status views.

**Reading path (in execution order):**

1. [ProcessSubscriptionLifecycle.php](../../app/Console/Commands/ProcessSubscriptionLifecycle.php) & [console.php](../../routes/console.php) — `gms:process-subscriptions` scheduled every minute with `withoutOverlapping(10)`.
3. [SubscriptionNoticeType.php](../../app/Enums/Billing/SubscriptionNoticeType.php), [SubscriptionNoticeDelivery.php](../../app/Models/SubscriptionNoticeDelivery.php), [SubscriptionNoticeDispatcher.php](../../app/Services/Billing/SubscriptionNoticeDispatcher.php), [SubscriptionLifecycleNotification.php](../../app/Notifications/Billing/SubscriptionLifecycleNotification.php) — `ShouldQueue` + `afterCommit()` + `ConfiguresQueuedRetry`, deduplicated by unique `deduplication_key` and sent strictly to `BillingAccount::billingContact`.
4. [GymController.php](../../app/Http/Controllers/Web/Platform/GymController.php) & [platform/gyms/index.blade.php](../../resources/views/platform/gyms/index.blade.php) — adds live status badge, local/UTC deadline, and `Manage Billing` link.
5. [show.blade.php](../../resources/views/platform/billing/show.blade.php) & [settings.blade.php](../../resources/views/platform/billing/settings.blade.php) — SuperAdmin billing console and pricing/grace settings views.
6. [GymDashboardController.php](../../app/Http/Controllers/Web/Owner/GymDashboardController.php) & [owner/gyms/show.blade.php](../../resources/views/owner/gyms/show.blade.php) — shows assigned owners their gym's effective tier, entitlements, local/UTC deadlines, grace/restriction banners, and resolution instructions without exposing collection history or sibling gyms.

    **Tests:** [SubscriptionNotificationsAndSchedulerTest.php](../../tests/Feature/P2/SubscriptionNotificationsAndSchedulerTest.php), [SubscriptionMigrationsTest.php](../../tests/Feature/P2/SubscriptionMigrationsTest.php)

---

## Shared Schema & Localization

- **Reversible migrations (`down()` supported):**
    - [extend_billing_accounts_for_subscriptions](../../database/migrations/2026_12_04_092257_extend_billing_accounts_for_subscriptions.php) — extends `billing_accounts` and backfills `billing_contact_user_id` for populated P1 accounts from the earliest owner (`Schema::disableForeignKeyConstraints()` in `down()` avoids SQLite rebuild cascade).
    - [create_subscription_periods_table](../../database/migrations/2026_12_04_092258_create_subscription_periods_table.php)
    - [create_subscription_payments_table](../../database/migrations/2026_12_04_092259_create_subscription_payments_table.php)
    - [create_subscription_payment_failures_table](../../database/migrations/2026_12_04_092300_create_subscription_payment_failures_table.php)
    - [create_subscription_payment_corrections_table](../../database/migrations/2026_12_04_092301_create_subscription_payment_corrections_table.php)
    - [create_subscription_events_table](../../database/migrations/2026_12_04_092302_create_subscription_events_table.php)
    - [create_subscription_notice_deliveries_table](../../database/migrations/2026_12_04_092303_create_subscription_notice_deliveries_table.php)
- **Localization:** [en/billing.php](../../resources/lang/en/billing.php) and [ar/billing.php](../../resources/lang/ar/billing.php).

---

## Technical Notes, Caveats & Hotspots

- **Live policy evaluation independent of scheduler lag:** `SubscriptionSnapshotResolver::resolve()` computes effective state directly from persisted periods and UTC deadlines at request/job execution time, while `gms:process-subscriptions` (`SubscriptionLifecycleService`) persists due periods, catches up `effective_at` event history, and queues deduplicated notices via `SubscriptionNoticeDispatcher`.
- **SQLite migration rollback under transactions:** SQLite ignores `PRAGMA foreign_keys = OFF` inside an active transaction (`RefreshDatabase`), so [SubscriptionMigrationsTest.php](../../tests/Feature/P2/SubscriptionMigrationsTest.php) uses `DatabaseMigrations` to test populated P1→P2 backfill and rollback cleanly outside a transaction.
- **Downstream P3–P6 quota & policy extension points:** `SubscriptionQuotaService::activeTrainerCount()` (P4) and `activeMemberCount()` (P5/P6) currently return `0` until those tables exist; P3–P13+ operational routes must attach `subscription:<operation>` middleware after `auth` and `tenant`.
- **Queue/SMTP verification scope:** All 96 Pest tests (829 assertions) and disposable SQLite `queue:work database --once --tries=3` + local SMTP sink retry/rollback verification passed; Docker Compose Redis/Mailpit could not run in this session because the local Docker Desktop engine was not started.

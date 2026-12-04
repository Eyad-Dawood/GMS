# GMS implementation phases

This is the implementation roadmap for PRD v1.0.0. Each numbered phase ends in a usable business workflow with its own persistence, authorization, failure handling and verification. The numbers in §8 of the PRD denote **release groups**. The numbers below denote **implementation slices**. A checked box in the PRD is a scope reference until repository evidence and acceptance support it.

Read the [PRD](PRD.md), [coding rules](../Rules.md) and [implementation memory](Implementation-Memory.md). The memory contains the decision register (D03–D27), confirmed decisions (U-series), dependency notes and the current handoff. References such as §4.1.3 mean rule 3 in PRD §4.1. P7-A1 means the first agent check in Phase 7. P7-U1 is its first human scenario. G and F identify shared implementation gates and final checks.

## Delivery boundary and starting point

- **This repository** delivers the Laravel 13 REST API using JWT, the SuperAdmin, owner and front-desk Blade portals, the browser scanner, jobs and integrations. The user explicitly approved Laravel 13/JWT in place of PRD Laravel 11/Sanctum. Preserve the starter's web session and JWT contracts. Reuse the existing Vite/Tailwind pipeline and the locked Livewire dependency for the specified web stack as appropriate.
- **Another developer** delivers Flutter for iOS and Android. For each mobile story, build the complete server behavior, publish an executable API contract and supply representative inputs, outputs, failures and fixtures. Test it as the intended role through a request client. Track device-only UAT separately, including dynamic QR rendering, native camera, pull-to-refresh, charts, photo compression, 60fps and FCM delivery. Flutter source changes are outside this repository's delivery.
- **Existing** at baseline `96a677b` are admin/user roles, an email/password JWT API under unversioned `/api/auth`, admin-only admin registration, verification/reset email OTP, Blade session login/logout, an explicit user resource, EN/AR errors, limits, tracing, Pulse, health probes, Spatie settings scaffold, Compose MySQL/Redis/worker/scheduler and Pest feature tests. The browser defaults to Pulse after login. Tests exercise the starter contracts. Composer reported no installed dependencies. The existing tests were inspected but not run.
- **Extend** role assignment, portal routing, member identity, tenant-bound auth, ownership, notifications and per-gym settings in their first consuming slice. **Build** the gym/branch boundary, SaaS billing, memberships, attendance, booking, coaching, cash/payroll/reporting and growth integrations. The starter does not define gym-scoped models, a v1 mobile surface or these portals. Inspect the specific evidence and lockfile notes in shared memory.
- Use existing web/API conventions for non-mobile workflows. §6 specifies mobile endpoints, but omits several necessary trainer writes, staff operations and integration callbacks. Implement only those needed to complete an approved workflow. Read API paths in the matrix relative to `/api/v1/` unless shown in full.

- **Onboarding and access.** On a fresh deployment, an authorized operator privately provisions the named first SuperAdmin. The owner accepts a single-use emailed invitation and selects the trial tier. SuperAdmin creates Enterprise sibling gyms under shared billing. Owners manage only assigned gyms. See U03–U10 in memory.

## Starting a phase in a fresh context

1. Read `docs/Rules.md`, then the relevant sections of `docs/Business/PRD.md`.
2. Read this roadmap and `docs/Business/Implementation-Memory.md`, including superseded decisions and unfinished work. Read AGENTS.md and any applicable scoped project rules and skills.
3. Inspect current routes, models, migrations, views, services, configuration, tests, previous implementations and lockfiles. Check exact installed versions before relying on package APIs. Seek additional files whenever summaries or context leave doubt. Use the phase-specific decisions and tested behavior from the prior handoff to bound the session.
4. Confirm the prerequisites in the phase, the availability of real data sources/test integrations, and the approval state of each affected decision. A phase dependency refers to a verified capability. Respect any outstanding human acceptance affecting the next step. An earlier phase number is not a blanket prerequisite. Only the named capability and its applicable decision fragments gate dependent work. The first sentence of each prerequisite section lists the required phases. Following sentences identify conditional inputs and later integration checks.
5. If a requirement or architecture choice changes a business outcome, present the specific question, feasible options, trade-offs and a reasoned recommendation. Obtain explicit approval and record the source, rationale, scope and affected phases. Mark only dependent work blocked. Continue independent work. Investigate conflicts among the PRD, code, rules and recorded decisions before proceeding.

## Gates for every implementing agent

These gates apply in addition to the phase-specific agent checks. The phase is the unit of change. Add the UI or incoming API, validation, authorization, business workflow, schema changes and tests together.

- <a id="g1"></a>**G1 — Structure.** Read sibling implementations first. Use feature route files, named web routes, CSRF session forms, dedicated transport-specific Form Requests, thin controllers, focused domain services for stateful rules, and Laravel relationships for ownership. Reuse existing primitives, limiters and configuration. Runtime business settings must respect gym scope. New dependencies, base directories and exceptions require the applicable approval.
- <a id="g2"></a>**G2 — Permission evidence.** Exercise the allowed and denied cells of the relevant §3 row. Test guest, wrong role, right role in another gym, unassigned trainer/other member or another clerk's shift as applicable. Exercise direct requests as well as navigation. Include tenant-bound jobs, cache keys, exports, related-record IDs, assets and callback contexts wherever the phase uses them. After P2 delivers subscription restrictions, repeat its approved access table at each new entry point, including settlement callbacks, offline replay, automatic exits and queued communications. Verify tenant context is cleared when a long-running worker switches gyms.
- <a id="g3"></a>**G3 — Persistence and regression.** Add reversible migrations with correct ownership/constraints. Test fresh and populated paths and rollback on disposable data. Preserve SQLite suite compatibility. Commit related business writes atomically. Test retries, concurrency and partial failures where relevant. Demonstrate locking/Redis/queue/S3 behavior in representative integration environments when fakes or SQLite cannot establish it. Record exact commands/results and test data references. Run affected Pest feature tests (`php artisan test --compact` with the relevant paths/filter), adjacent regressions and `vendor/bin/pint --dirty --format agent` after PHP changes. At the first asynchronous business delivery, demonstrate a committed gym-specific notification processed by the actual Redis worker, recovery on retry, and no send for a rolled-back transaction. Retain the worker evidence for later integrations.
- <a id="g4"></a>**G4 — Contract and client handoff.** Use the Rules.md JSON resource allowlists and envelopes, paginated links/meta where needed, existing token envelope, localized EN/AR messages, request ID, media/language headers, appropriate rate tiers and existing error rendering. For each new/changed API, inspect Scramble's actual exported methods/paths, security, inputs, responses, examples where needed for handoff and referenced schemas against a real call. Preserve health and legacy auth contracts. Give the external developer the verified contract version, error and edge examples and acceptance fixtures. D26's device criteria apply to each mobile consumer, including P24. An unresolved handset or release target gates its acceptance evidence only. D25 provider readiness applies only when a slice consumes that service.
- <a id="g5"></a>**G5 — Completion record.** Update status, verification references and implementation memory before handoff, even if incomplete. Allowed phase statuses are **Not Started**, **In Progress**, **Blocked**, **Completed**. Keep human UAT separately as pending, confirmed or rejected per scenario, with confirmer/date/evidence. Agent verification may complete a slice with human UAT pending. Release acceptance stays open. A failed UAT that reveals a defect reopens the phase. Never check a human box on the user's behalf without their explicit confirmation. Record four independent fields in memory. Track implementation state, automated/integration verification, human acceptance by scenario, and approved/open business decisions by fragment.
- <a id="g6"></a>**G6 — Code walkthrough.** Create and maintain a dedicated, lightweight Markdown walkthrough under `docs/Walkthroughs/` for each phase (such as `P1-Code-Walkthrough.md`) incrementally during implementation within the same conversation context, and update it whenever the implementation changes. Organize it by implemented features and business workflows: for each feature, provide a brief description, an ordered reading path following the actual execution flow, clickable relative file paths with relevant class/method names, a brief explanation of each file's responsibility within that feature, and the relevant test files. Add concise technical notes, important decisions, caveats, or hotspots deserving extra attention where helpful. Write the entire walkthrough document in clear, concise English. Keep it a practical developer navigation guide—do not add detailed file inventories, architecture reports, diagrams, duplicated acceptance criteria, or lengthy explanations.

### Common Definition of Done

Closing agent implementation for any phase requires satisfying all phase-specific `Pn-A` checks and all shared gates (**G1–G6**, including an up-to-date phase walkthrough under `docs/Walkthroughs/`) alongside the phase's own Definition of Done. Human acceptance (`Pn-U`) remains tracked separately until explicitly confirmed by the user.

## How to run human acceptance

Use a disposable gym A and gym B with the appropriate role accounts, subscriptions and assignments. Use test money, hardware and recipients for integrations. Each Pn-Un item gives role, setup/action and observable result. For a mobile story, the user can exercise the verified API collection/request examples as that role. The external developer demonstrates the named device behavior for human sign-off. Supply dates, test identities and preloaded history in the handoff without storing credentials here. Where an outcome depends on Dxx, record the approved expected values in memory and refine the UAT before starting that work. Never interpret an unanswered decision as permission. For timed, financial or cross-client tests supply the clock, starting counts or balances, expected final values and a second observer where needed. Give users an observable receipt, screen or named request.

## Sequence and release checkpoints

P1 establishes trial entitlements. P2 owns subsequent subscription changes. Facility and staffing work can consume P1 entitlements independently of P2. P2 uses externally verified manual payments. P4a delivers the first working drawer after staff access and before any reception collection. Walk-in profile registration, included bookings and non-desk payments have their own prerequisites. P20 extends drawer reporting. P7–9 deliver attendance, P10–13 classes and P14–19 coaching and reminders. Independent paths may proceed as their own inputs become available.

For the §8 MVP checkpoint, reconcile the named core items, safeguards, API handoff and external client evidence with the release owner. Record whether paid SaaS conversion, owner P&L, platform metrics and reminder delivery are launch requirements (D27). Include P4a wherever reception collects at launch. Verify the appropriate F2–F8 journeys at MVP and again for growth integrations. An unresolved milestone allocation gates release sign-off, not P1.

## Phase index

1. [Open a gym on a 14-day trial](#p1)
2. [Manage SaaS subscriptions and billing failures](#p2)
3. [Manage facility branding and branches](#p3)
4. [Staff the gym and grant operational access](#p4)
    - [P4a · Open a shift, collect a desk sale and close the drawer](#p4a)
5. [Register walk-ins and administer memberships](#p5)
6. [Join a gym and sign in through the mobile API](#p6)
7. [Admit and check out members with a rotating QR](#p7)
8. [Show current and historical crowdedness](#p8)
9. [Reconcile front-desk scans after an outage](#p9)
10. [Publish and discover public and paid sessions](#p10)
11. [Reserve included and credit-funded seats](#p11)
12. [Confirm class bookings paid by card](#p12)
13. [Hold a class seat for payment at reception](#p13)
14. [Build and assign workout guides](#p14)
15. [Build and assign diet guides](#p15)
16. [Submit daily reflections and coach from a weekly log](#p16)
17. [Track body measurements and compare trends](#p17)
18. [Share controlled progress photos with a trainer](#p18)
19. [Deliver an optional end-of-day reminder](#p19)
20. [Operate and reconcile a cash drawer](#p20)
21. [Calculate trainer salary and commissions](#p21)
22. [Review gym financial reports and profit and loss](#p22)
23. [Operate a physical turnstile from an attendance decision](#p23)
24. [Buy supplements and merchandise through the store API](#p24)
25. [Send approved WhatsApp reminders](#p25)
26. [Monitor platform health and global SaaS performance](#p26)

<a id="p1"></a>

### Phase 1 — Open a gym on a 14-day trial

**Status**

Completed (2026-12-03). P1 implementation, Blade portals, tenant boundary, agent checks (`P1-A1`–`P1-A4`), shared gates (`G1`–`G6`), Pint, Vite build, Mailpit + `database` queue worker, Docker Compose Redis worker (`phpredis` + `redis:7-alpine`), and human acceptance scenarios (`P1-U1`–`P1-U5`, confirmed by user on 2026-12-03) are complete. Release acceptance remains tracked separately per G5.

**Objective**

A SuperAdmin invites a gym owner. When the owner accepts and selects a signup tier, the gym starts a 14-day trial and the owner enters its isolated back office.

**Dependencies and Prerequisites**

No prior phase. Use the fresh deployment and starter web guard, roles, migrations and regression tests. U01–U09 settle P1. At execution identify the authorized deployment operator and disposable mail environment, inspect installed versions and establish the starter test baseline. Future billing, multi-gym identity and payment policies have no bearing on this first-owner workflow.

**Scope**

First facility, owner link, trial dates, platform and owner Blade landing pages, and the tenant boundary first consumed by these screens. P2 handles billing events and P3 extends facilities.

**PRD Requirements**

§§1.1–1.2, 2 diagram and 2.1, 3 facilities, 4.5.2, 5, 7 GYMS–USERS, 8 MVP items 1–2.

**Implementation Plan**

1. The deployment operator privately provisions the named first SuperAdmin. SuperAdmin emails a single-use invitation valid for 48 hours. Reissuing invalidates the prior link. Refuse a new-owner invitation if its email already belongs to an account, checking at issue and again at acceptance.
2. Collect the gym timezone and selected tier. On first valid acceptance atomically provision one gym, its owner, billing association and tier entitlement. End the trial exactly 336 hours after acceptance and display that instant in gym-local time. An authenticated replay by the accepting owner returns the existing result.
3. Resolve the gym from the authenticated owner session and apply the PRD §2.1 global tenant scope to tenant records. Verify ownership on creation, reads, updates and referenced records, including missing context. Authorize the platform path explicitly. Reuse named routes, CSRF, session regeneration and the existing Pulse gate.

**Business Rules and Edge Cases**

Unaccepted, expired or superseded links start no trial. Concurrent acceptance yields one result. Distinguish a replay of the accepted invitation from an unrelated onboarding attempt for the same email. `DatabaseSeeder` creates no accounts and the legacy starter `register-admin` endpoint has been removed; initial SuperAdmin authority comes solely from private CLI bootstrap.

**Expected Deliverables**

An owner can return to their own gym after sign-in. A SuperAdmin can locate it through the platform portal.

**Agent Verification Checklist**

- [x] <a id="p1-a1"></a>**P1-A1** Test all tiers, the 48-hour expiry boundary, reissue, address conflicts at issue and acceptance, refusal to disclose an existing outcome on unauthenticated replay, authenticated owner replay, simultaneous acceptance and partial failure. Assert exactly one gym/owner/trial, a 336-hour interval and correct local display across a UTC-offset change. Verify only SuperAdmin can invite, issue starts no trial and successful acceptance links one billing association. Failed acceptance creates no partial records.
- [x] <a id="p1-a2"></a>**P1-A2** On a fresh database prove private bootstrap, zero accounts seeded by `DatabaseSeeder`, removal of the legacy `register-admin` endpoint, and denial of guest, foreign-gym or missing-context reads and writes. Verify tenant ownership on create/update, including missing context and scoped related IDs, disposable migration rollback, web session and `SUPER_ADMIN`-only `viewPulse` controls, and existing JWT behavior.
- [x] <a id="p1-a3"></a>**P1-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).
- [x] <a id="p1-a4"></a>**P1-A4** Using a disposable mailbox and Redis worker, verify the issued invitation belongs to the intended recipient and gym onboarding attempt. Capture a committed send, retry outcome and rolled-back issuance without delivery. Keep credentials and invitation secrets out of evidence. _(Verified 2026-12-03 on isolated Docker Compose `app`/`worker`/`redis:7-alpine`/`mysql:8.0` + `axllent/mailpit` with `phpredis`, alongside earlier SQLite + `queue:work database` run: committed send delivered `#1` to `committed-redis-owner@gms.local` for `Atlas Iron Gym`, rolled-back transaction produced 0 rows/0 Redis jobs/0 emails, and transient SMTP outage scheduled retry in Redis delayed set (`ZCARD=1`, `failed_jobs=0`) before attempt 2 recovered and delivered `#3` to `retry-redis-owner@gms.local` for `Recovery Fitness Club`.)_

**User Acceptance Testing Checklist**

- [x] <a id="p1-u1"></a>**P1-U1** As the privately provisioned SuperAdmin, email a new owner. As that owner, accept, choose a tier and enter the gym timezone. Sign out and back in. Verify the correct gym, tier and local trial end against the supplied acceptance time plus 336 hours.
- [x] <a id="p1-u2"></a>**P1-U2** As the invited owner, try an expired 48-hour link and a link superseded by reissue. Both refuse onboarding. Accept the current link and revisit it authenticated as that owner. See the original gym and trial once. A signed-out visitor cannot retrieve that outcome.
- [x] <a id="p1-u3"></a>**P1-U3** As an owner of gym A, open gym B’s copied management link. Access is denied. As SuperAdmin, locate both gyms without seeing their private operational data.
- [x] <a id="p1-u4"></a>**P1-U4** As a different invited owner, choose a different tier. Its trial shows that tier’s PRD limits. A pending invitation alone shows no running trial.
- [x] <a id="p1-u5"></a>**P1-U5** As SuperAdmin, try an existing account’s address. With a different disposable invitation, arrange for its address to become registered before acceptance. Both new-owner attempts are refused and neither grants access or starts a trial.

**Definition of Done**

Close agent implementation after all P1-A checks and G1–G5 pass, including fresh bootstrap, email lifecycle, exact trial end and scoped return login. Record actual agent results and each P1-U human status independently.

**Handoff Requirements**

Record the bootstrap role, tested invitation and retry outcomes, timezone example, entitlement source, tenant boundary, portal entry points and starter contract regressions. Leave all human scenarios pending until confirmed.

<a id="p2"></a>

### Phase 2 — Manage SaaS subscriptions and billing failures

**Status**

In Progress (2026-12-04). Phase 2 implementation, agent verification checks (`P2-A1`–`P2-A6`), and shared gates (`G1`–`G6`) are complete. Human acceptance scenarios (`P2-U1`–`P2-U5`) remain pending user confirmation.

**Objective**

SuperAdmin records externally verified SaaS payments. The billing account’s trial, paid term, grace and restrictions follow their effective deadlines automatically. Each owner can see what their gym can access and how to resolve a restriction.

**Dependencies and Prerequisites**

P1 is complete, including human acceptance. Reuse its billing account, selected tier, stored trial dates, tenant boundary, portals and queued mail. The [D04 decision record](Implementation-Memory.md#d04) specifies the lifecycle, operation permissions, quota definitions and deferred work. U03–U05 and U07–U10 cover the trial and separate Enterprise gym tenants under shared billing. Use disposable payment references, mailboxes and the existing scheduler and Redis worker for verification. Manual collection requires no payment provider or sandbox. D27 gates release sign-off only.

**Scope**

Monthly EGP billing per `BillingAccount`, manual collection and corrections, historical agreed prices, tier changes, automatic expiry and grace, selective access restrictions and contact-only emails. P2 delivers the policies and checks existing entry points. P3 owns branch creation, P4 trainer changes, and P5–P6 member activation and reactivation. Later attendance, settlement and messaging workflows exercise the D04 operation rules under G2.

**PRD Requirements**

§§1.2, 3 (SuperAdmin billing authority), 4.5.1–2 (tiers, 14-day trial and failure handling), 5 (queues).

**Implementation Plan**

1. Extend the existing platform gym directory and owner workspace. Keep one account-wide subscription and the P1 entitlement source. Set the first owner as the billing contact. Show each assigned owner the tier, limits, effective state, local deadlines and resolution instructions. Expose subscription mutations and detailed collection history only to SuperAdmin.
2. Capture the tier, agreed amount, EGP currency and explicit dates of each period when agreed or due. Use configurable Starter/Growth development prices in `BusinessSettings` and a negotiated Enterprise price per account. Keep historical agreements stable. Calculate monthly deadlines from the original UTC anchor, clamp shorter months and return to the anchor day. Preserve populated P1 accounts and their one 336-hour trial.
3. Accept verified full-amount manual payments with a stable external reference. Record failures and attributable corrections separately, preserving the original evidence. Use external payment time to select the period and confirmation time to restore live access when valid. Commit the evidence, period and state changes atomically. Handle concurrent, repeated and out-of-order input without applying money or access twice.
4. Apply trial and paid tier changes under D04. Check target limits when scheduling and immediately before activation. Explain blocking limits. Require an audited agreement revision with matching evidence for a prepaid trial change and explicit resolution of any externally collected but invalidated downgrade.
5. Evaluate the centralized Subscription Access Policy at request or job execution time, after ordinary authorization and tenant checks. Schedule transition recording and contact-only notices. Freeze the grace deadline at onset. Queue the 3-day and 1-day trial and paid expiry reminders and the applicable grace, restriction and restoration notices after commit. Deduplicate deliveries across retries and sibling gyms.

**Business Rules and Edge Cases**

- Unpaid trials restrict at expiry without grace. Early payment preserves the full trial. If a paid term ends without confirmed renewal, grace starts automatically at its original due time, even without a recorded decline. Normal access and the previous tier continue until settlement or the captured grace deadline (default 72 elapsed hours). Declines and corrections cannot restart it.
- For renewal payment within the original unpaid period, keep its original dates, including after grace. At or after that period’s end, start a fresh month anchored at verified payment time. Suspension creates no accumulating unpaid months. Preserve any intervening restriction. A late confirmation of a purchase that has itself expired cannot restore live access.
- Current settings apply only to uncommitted periods. Reject short, excess or unverifiable payments pending external reconciliation. No automatic deletion, deactivation, repricing or over-cap activation may resolve an invalid downgrade. Starter is 150 active members/3 trainers/1 location, Growth 500/10/1 and Enterprise unlimited members/trainers with multi-branch support.
- The [D04 operation table](Implementation-Memory.md#d04) applies to current surfaces and future consumers. Keep SaaS payments separate from member and reception payments. Defer automatic provider collection, prepaid multi-month offers, discounts, installments, partial payments, balances, refunds, chargebacks and billing-contact reassignment.

**Expected Deliverables**

SuperAdmin can reconcile a payment, failure or correction to the account, period, price, tier and resulting access. An owner sees the outcome through an assigned gym’s dashboard. The designated contact receives the applicable notices once.

**Agent Verification Checklist**

- [x] <a id="p2-a1"></a>**P2-A1** Exercise the real manual collection workflow with a controlled clock. Cover early, at-expiry and late first payment, unpaid trial expiry, and an unpaid renewal without a decline. Test just before, at and after grace and period end, including delayed confirmation of an expired purchase. Verify the grace snapshot survives configuration changes and repeated failures. Use a January 31 UTC anchor through February and March, including leap-year and local-time display cases. _(Verified 2026-12-04 in `SubscriptionLifecycleAndCalendarTest.php`.)_
- [x] <a id="p2-a2"></a>**P2-A2** Use two Enterprise siblings in different timezones and a separately billed gym. Exercise authorized and denied web, applicable API/identity, and queued operations in each state, including a delayed scheduler or worker. Verify contact-only mail, owner status without collection history, denial of own/foreign billing mutations, restoration for both siblings and no change for the independent gym, sibling isolation and worker context cleanup. Under G2, later phases retest actual operational entry points. _(Verified 2026-12-04 in `SubscriptionAccessPolicyAndIsolationTest.php`.)_
- [x] <a id="p2-a3"></a>**P2-A3** Complete G1–G6, including populated P1 migration/rollback and auth/tenant regressions. For expiry fixtures prove the start/end interval or use real onboarding. The existing `BillingAccountFactory` advances a mutable start date. Record actual checks and the human handoff in [shared memory](Implementation-Memory.md), and maintain the P2 walkthrough during implementation. _(Verified 2026-12-04: fixed `BillingAccountFactory`, verified populated P1→P2 backfill & rollback in `SubscriptionMigrationsTest.php`, 96/96 Pest tests, Pint, Vite build, and created `docs/Walkthroughs/P2-Code-Walkthrough.md`.)_
- [x] <a id="p2-a4"></a>**P2-A4** Verify all tier boundaries, negotiated Enterprise pricing, committed price history after settings edits, ordinary trial changes, prepaid-trial change denial and audited revision. Verify paid changes at renewal, previous tier during unpaid grace, and a downgrade valid at scheduling but over cap at activation. Assert explanatory limits, preserved data and explicit resolution before confirming money collected for an invalid target. Exercise current location counts with fixtures. P4–P6 add real trainer/member cases as their data arrives. _(Verified 2026-12-04 in `SubscriptionTierAndQuotaTest.php`.)_
- [x] <a id="p2-a5"></a>**P2-A5** Validate full EGP amount, reference, account, period and both timestamps. Verify that short, excess and unverifiable payments cannot be confirmed. Exercise concurrent confirmation, mismatched or reused evidence, a stale decline after payment, rollback and replay of an authorized correction. Verify one financial effect, original and corrected history, actor, reason, effective access and original deadlines. An independent gym keeps its prior state. _(Verified 2026-12-04 in `ManualPaymentCollectionAndCorrectionTest.php`.)_
- [x] <a id="p2-a6"></a>**P2-A6** Exercise both reminder offsets for trial and paid expiry, and each lifecycle notice, with a disposable billing contact and another owner. Demonstrate scheduled delivery, retry without duplication, and rollback without delivery using the worker. Compare observed access before a delayed run with transition history after it catches up. _(Verified 2026-12-04 in `SubscriptionNotificationsAndSchedulerTest.php` plus live disposable SQLite `queue:work database --once --tries=3` + localhost SMTP sink retry/rollback run.)_

**User Acceptance Testing Checklist**

- [ ] <a id="p2-u1"></a>**P2-U1** As SuperAdmin, change an unpaid trial across all three tiers and check the displayed limits and original trial end. On a paid account schedule a valid change. Observe the previous tier during unpaid grace and the new tier on settlement. Compare an independently billed gym.
- [ ] <a id="p2-u2"></a>**P2-U2** As owners of two assigned sibling gyms in different timezones, check the same deadline displayed locally, tier, limits and resolution instructions. Try changing your own tier, another gym’s billing and opening its workspace. Access is denied. Only SuperAdmin sees detailed collection history.
- [ ] <a id="p2-u3"></a>**P2-U3** Use the supplied test clock and billing-contact mailbox. Observe the 3-day and 1-day reminders for a trial and a paid period, immediate restriction on an unpaid trial, and normal access in unpaid renewal grace followed by automatic restriction at its deadline. Confirm the applicable notices arrive once, the other owner sees status on their dashboard, and the contact alone receives subscription mail.
- [ ] <a id="p2-u4"></a>**P2-U4** As SuperAdmin, confirm an early first payment and observe the full trial. Try an ordinary prepaid trial tier change, then review an authorized revision with matching evidence. Using renewal fixtures, compare settlement after restriction within the original term with payment after that term has elapsed. Check both timestamps, the resulting dates and access. Correct a mistaken confirmation and verify the original entry, reason and recalculated outcome.
- [ ] <a id="p2-u5"></a>**P2-U5** With a supplied Enterprise fixture, schedule a one-location downgrade while eligible. At renewal use the fixture with a second sibling and external payment evidence for the proposed tier. Verify the location limit explains the refusal, both gyms survive, and settlement awaits explicit SuperAdmin resolution at the agreed terms.

**Definition of Done**

All P2-A checks and G1–G6 pass. Retain evidence linking the manual payment or correction, effective deadlines, observed access and actual notice delivery. Human scenarios stay pending until individually confirmed by the user.

**Handoff Requirements**

Record the tested UTC and gym-local boundaries, manual payment and correction history, priced periods, billing-contact delivery evidence and permission results. Identify the entitlement and access checks each downstream producer must reuse. Track implementation, evidence, human acceptance and business decisions separately.

For a common acceptance fixture, use a January 31, 2027 paid anchor at 10:00 UTC. Renewal is due February 28 at 10:00 UTC. With the 72-hour default, restriction begins March 3 at 10:00 UTC. Payment made March 10 buys February 28 through the March 31 renewal at 10:00 UTC. Payment made April 2 after continued suspension starts a fresh April 2 term. Run these as separate cases and record the confirmation time for each.

<a id="p3"></a>

### Phase 3 — Manage facility branding and branches

**Status**

Not Started

**Objective**

Owners maintain their own facilities and SuperAdmins can manage facilities across gyms within the purchased tier.

**Dependencies and Prerequisites**

P1. Use the first-gym session and trial entitlement. Consume P2 changes when available. U04/U10 settle shared billing and sibling creation. D03 gates facility fields, multi-assignment selection and gym-code issuance. D08 gates capacity validation.

**Scope**

Blade create/manage facilities, branding, room or zone references where needed, comfort capacity and location limits.

**PRD Requirements**

§§1.2, 2.1, 3 facilities & branding, 4.1.4, 4.2.1, 4.5.1, 7 GYMS.

**Implementation Plan**

1. Provide permitted facility and branding forms and persist validated changes in the correct tenant. Expose the correct name/branding when the portal is reopened.
2. Enforce the tier's location allowance atomically for SuperAdmin creation. Only SuperAdmin creates Enterprise siblings. Owners may manage assigned gym facilities. Shared billing alone gives no access to any sibling. Capture comfort capacity and each gym’s checkout threshold.
3. Provide the approved actor a way to obtain and share that gym’s registration code under D03. Establish the source of scoped room/zone references needed by P10. Apply tenant selection to background work and hand off the tested source to P6/P10.

**Business Rules and Edge Cases**

Starter and Growth have one location. Capacity is a comfort denominator. Resolve null/zero capacity and unit of measurement before admitting such values. Shared billing alone grants no data access across branches.

**Expected Deliverables**

Working facility management and tenant-specific capacity settings visible to authorized users.

**Agent Verification Checklist**

- [ ] <a id="p3-a1"></a>**P3-A1** Test at-cap and competing branch creation, wrong-gym edits, invalid capacity and independent settings across two facilities. Prove Enterprise gym IDs have separate operational data and one billing relationship.
- [ ] <a id="p3-a2"></a>**P3-A2** Test SuperAdmin sibling creation, owner denial of creation and out-of-assignment reads/writes, owner edits on two explicitly assigned gyms and denials for desk, trainer and member. Check gym-code issuance and visibility against D03.
- [ ] <a id="p3-a3"></a>**P3-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p3-u1"></a>**P3-U1** As an owner, edit your facility name, branding and comfort capacity. Reopen it and see the saved values. Try invalid capacity and see the approved validation.
- [ ] <a id="p3-u2"></a>**P3-U2** As SuperAdmin, try a second Starter/Growth location and see the cap. Create an Enterprise sibling B. As the owner assigned to A only, edit A, attempt to create a sibling and try to manage B. Both attempts are denied. With an assignment to B, edit B and verify distinct settings.
- [ ] <a id="p3-u3"></a>**P3-U3** As SuperAdmin, manage a selected gym’s branding. As front desk, try the same management link and see access denied.
- [ ] <a id="p3-u4"></a>**P3-U4** As the approved gym-code issuer, obtain the registration code through the normal workflow. Verify its gym and the permitted sharing path for P6. As an owner, save an assigned gym’s checkout setting and confirm it after reopening.

**Definition of Done**

Agent completion requires P3-A and G1–G5, two isolated Enterprise gyms under one billing relationship, SuperAdmin-only sibling creation, assigned-owner management, and a code source for P6. Record human acceptance separately.

**Handoff Requirements**

Record branch scope, capacity validation, settings isolation and which facility fields are consumed downstream. Update the phase history and acceptance evidence in shared memory.

<a id="p4"></a>

### Phase 4 — Staff the gym and grant operational access

**Status**

Not Started

**Objective**

An owner can add and manage desk staff and trainers, who enter only their assigned responsibilities.

**Dependencies and Prerequisites**

P1. Use the tenant and tier. Consume P3 assignments for multi-facility operation and P2 subscription changes when available. D03/D05 govern staff scope, credentials and revocation. Apply the approved D04 trainer rule on activation, deactivation and revocation. Pending invitations consume no slot.

**Scope**

Owner staff management in Blade, staff roles and trainer roster. Member-to-trainer assignment arrives with member profiles in P5.

**PRD Requirements**

§§1.2, 2.1, 3 staff & commissions and role boundaries, 4.5.1, 8 MVP role authentication.

**Implementation Plan**

1. Implement the approved staff onboarding and management workflow, assigning roles server-side and scoping trainers to the appropriate facility.
2. Enforce the tier’s trainer limit on creation, activation or role changes that consume a slot. Provide the desk portal entry point and an authenticated trainer identity for later API workflows. Supply a working trainer sign-in and observable own identity at this stage. P6 later delivers the v1 mobile contract.
3. Apply approved revocation to existing access and prevent changing roles through unrelated profile inputs.

**Business Rules and Edge Cases**

Only owner manages their staff. Platform facility authority grants no staff-management privilege. Enforce 3/10/unlimited trainer slots at the approved counting point.

**Expected Deliverables**

Owners can maintain a roster and desk staff can sign in to their own gym.

**Agent Verification Checklist**

- [ ] <a id="p4-a1"></a>**P4-A1** Exercise last trainer slot, concurrent adds, role changes and deactivation under each tier. Use the D04 counting rule for active trainers.
- [ ] <a id="p4-a2"></a>**P4-A2** Test non-owner staff writes, cross-gym staff IDs, returning sessions and attempts to promote oneself. Recheck an already-open staff session after access removal.
- [ ] <a id="p4-a3"></a>**P4-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p4-u1"></a>**P4-U1** As an owner, onboard a desk worker and trainer, then verify each can access their approved entry point and cannot manage staff.
- [ ] <a id="p4-u2"></a>**P4-U2** As an owner with 3 Starter or 10 Growth trainers, try to add one more. See the limit. With Enterprise, exceed the Growth count successfully.
- [ ] <a id="p4-u3"></a>**P4-U3** As an owner, change a staff member’s approved access and confirm it takes effect. As another gym’s owner or SuperAdmin, try to edit that roster and see denial.

**Definition of Done**

Close agent implementation when the phase record contains an owner-managed roster, an independently usable desk account and a trainer-limit denial, all P4-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P4-U scenario until the user confirms it.

**Handoff Requirements**

Record staff lifecycle, trainer quota transitions, role destinations and access revocation semantics. Update the phase history and acceptance evidence in shared memory.

<a id="p4a"></a>

### Phase 4a — Open a shift, collect a desk sale and close the drawer

**Status**

Not Started

**Objective and scope**

A receptionist opens their own shift, records a gym counter sale (for example a drink) and reconciles the counted cash at close. This is the first usable drawer. P20 extends it to the full mixed-tender end-of-shift report.

**Dependencies and Prerequisites**

P4. Use the gym and authorized staff. U11 requires an open shift for every reception collection. Resolve only the D18 facts needed for this first sale, including permitted operator, opening balance, tender, currency/rounding and close. Memberships, class receipts, payroll, catalog fulfillment and future reporting are outside its prerequisites.

**PRD Requirements**

§§1.2, 3 owner/full and desk/own shift, 4.4.2, 7 shift registers and 8 enhanced operations. The open-shift requirement moves the first working collection into the first milestone that takes desk payments.

**Implementation Plan and deliverables**

1. Provide gym-scoped Blade actions for opening a shift with a float, receiving a counter payment and closing against counted cash. Show the receipt, expected amount, counted amount and variance to the permitted actor.
2. Require an authorized open shift at the moment of collection. Persist the payment and its shift posting together. Reject a missing, closed, foreign-gym or unauthorized shift without collecting or posting. A retried sale appears once. A competing close and sale agree on the same outcome.
3. Hand the receipt identity, tender and closed totals to P5, P11, P13 and P20. Each later collection uses the same operation when that feature first sells at reception.

**Agent Verification Checklist**

- [ ] <a id="p4a-a1"></a>**P4a-A1** Through the staff entry point, open with 100, receive a 20 cash sale, close with 120 and assert one receipt, 120 expected and zero variance. Retry the same collection and verify amounts and count.
- [ ] <a id="p4a-a2"></a>**P4a-A2** Verify no-open-shift and closed-shift refusal, another clerk’s shift and another gym. Race close and collection on a representative database. Either the accepted receipt appears in the close or collection is refused with no posting.
- [ ] <a id="p4a-a3"></a>**P4a-A3** Complete G1–G5 and record permission, transaction, rollback and human handoff evidence in memory.

**User Acceptance Testing Checklist**

- [ ] <a id="p4a-u1"></a>**P4a-U1** As reception, attempt a test cash sale without an open shift. See refusal. Open with 100, collect 20, check the single receipt and close with 120. See expected 120 and zero variance.
- [ ] <a id="p4a-u2"></a>**P4a-U2** As another clerk, try collecting against the first clerk’s shift. As the original clerk, retry after close. See refusal and unchanged totals in each case.

**Definition of Done and handoff**

A real counter sale reconciles from open to close, all P4a-A and G1–G5 checks pass, and P5/P11/P13 can identify the tested open-shift operation. Record each P4a-U outcome separately. P20 retains responsibility for payouts, card totals and detailed reporting.

<a id="p5"></a>

### Phase 5 — Register walk-ins and administer memberships

**Status**

Not Started

**Objective**

An owner or receptionist can identify a walk-in, enroll them in a gym plan and answer membership-status inquiries.

**Dependencies and Prerequisites**

P1, P4. Use the trial tier and staff roster. Apply the approved D04 distinct-member and freeze rules on activation and reactivation. D05 governs identity, D06 plan/activation, profile/photo and visit policies, D11 class entitlements on an offer. P4a is required only for a reception collection. Walk-in registration and lookup can proceed without a sale. D18 governs any reception tender.

**Scope**

Gym plan offering, member profile/lookup, renewal, freeze/expiry and authorized trainer assignment. Use P4a for every reception membership payment. P20 later reports the same receipt.

**PRD Requirements**

§§1.1–1.2, 3 walk-ins and staff, 4.1 scan inputs, 4.2.4 eligibility, 4.4.1, 4.5.1, 6.1 me, 7 membership relationships, 8 MVP profiles.

**Implementation Plan**

1. Let the authorized plan manager define 1-, 3-, 6- and 12-month offers, unlimited or restricted visits and approved freeze policies. Record class entitlement if provided by the offer.
2. Provide the owner/desk walk-in, profile lookup and membership workflow. Persist the selected plan and dates, approved identification/photo and trainer assignment through the permitted actor. Expose clear status to permitted desk inquiries. Supply the authorized profile/photo entry or approved source and allow a permitted later correction.
3. Apply active-member tier caps at every transition into the counted population. Coordinate enrollment, renewal, freeze and expiry under approved rules so later checks use one consistent eligibility result. For a desk-funded activation or renewal, complete the authorized payment against an open shift and link its receipt once. Reject collection without that shift. Apply D06 to the resulting membership state.

**Business Rules and Edge Cases**

A 14-day freeze on a three-month plan is an example. Distinguish registration from paid/active membership. One tenant’s trainer cannot be assigned to another tenant’s member.

**Expected Deliverables**

Staff can enroll, locate and manage a real test member through the portal and see correct membership eligibility.

**Agent Verification Checklist**

- [ ] <a id="p5-a1"></a>**P5-A1** Test date boundaries, freeze allowance/exhaustion, restricted vs unlimited entitlement, profile ownership/assignment and permission to edit each field. Check an at-cap reactivation, renewal, permitted profile correction and the approved last-visit/re-entry result. For desk-funded paths verify one receipt in the active shift or refusal without a charge.
- [ ] <a id="p5-a2"></a>**P5-A2** Test Starter 150/151 and Growth 500/501, Enterprise beyond 500, and two activations for one slot, including alternate entry paths.
- [ ] <a id="p5-a3"></a>**P5-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p5-u1"></a>**P5-U1** As the authorized plan manager, create each duration and a limited and unlimited plan. As an owner and then as desk staff, register a walk-in and find their profile and correct membership status.
- [ ] <a id="p5-u2"></a>**P5-U2** As authorized staff, freeze and resume an eligible membership and try to exceed its allowance. Look up an expired membership and see it distinguished from a frozen one.
- [ ] <a id="p5-u3"></a>**P5-U3** As the authorized assignment actor, select a trainer from this gym. Another gym’s trainer is unavailable. As a trainer, try registering a walk-in and see denial.
- [ ] <a id="p5-u4"></a>**P5-U4** As staff at the active-member limit, attempt another activation. See the cap for Starter/Growth and successful activation under Enterprise.
- [ ] <a id="p5-u5"></a>**P5-U5** As authorized staff, correct an allowed profile field and renew a test member. If reception collects payment, first attempt it without an open shift and see refusal. Open a shift, complete the sale and verify one receipt and the approved membership state.

**Definition of Done**

Close agent implementation when the phase record contains a walk-in profile with a dated entitlement, a trainer assignment where applicable and independently reproducible status, all P5-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P5-U scenario until the user confirms it. For a reception-funded enrollment, reconcile its entitlement with the single P4a posting.

**Handoff Requirements**

Record plan/visit/freeze rules, entitlement source, profile/photo fields, trainer assignment authority and the relation used by mobile identity. Update the phase history and acceptance evidence in shared memory.

<a id="p6"></a>

### Phase 6 — Join a gym and sign in through the mobile API

**Status**

Not Started

**Objective**

A trainee joins with a gym code and a trainee or trainer can authenticate and retrieve the correct gym context.

**Dependencies and Prerequisites**

P3–5. Use the gym code, staff identity and member assignments. D03/D05 govern identity across gyms, proof, signup/login, OTP channels and recovery. D06 governs status disclosure. D26 covers mobile handoff. U01/U02 retain JWT and external Flutter. If mobile enrollment activates or reactivates membership, reuse P5’s D04 quota check.

**Scope**

Versioned mobile register, login and me endpoints. Extend existing purpose-bound OTP, throttles and resources where applicable. Device registration belongs to P19.

**PRD Requirements**

§§2.1, 3 roles, 5 clients, 6 preamble and 6.1 login/register/me, 8 MVP auth and Swagger.

**Implementation Plan**

1. Accept approved public enrollment by gym_code, validate identity and issue only the intended trainee role. Link a prior walk-in using the approved proof or return the approved duplicate outcome.
2. Support the agreed email/phone plus password or OTP paths for applicable roles. Authenticate protected calls with tenant-bound JWT. Preserve existing email verification, reset, refresh/logout and generic unknown-user protections. Carry the approved same-person/two-gym example through registration, recovery, refresh and assignment removal. The current email uniqueness constraint and email-only recovery lookups must remain unambiguous.
3. Return own profile, active membership status and assigned trainer (including agreed absent values). Export and inspect the v1 JSON contract for the Flutter developer.

**Business Rules and Edge Cases**

Login and self-registration bootstrap identity. PRD’s blanket bearer requirement needs an explicit public/protected contract. A gym code identifies the gym and cannot prove ownership of a walk-in identity.

**Expected Deliverables**

A mobile developer can register, authenticate and read a scoped profile using the documented API.

**Agent Verification Checklist**

- [ ] <a id="p6-a1"></a>**P6-A1** Exercise real issuance and redemption for each approved identifier/channel, including six-digit strings, resend, expiry, purpose isolation and throttling. Race redemption of one login code on the target database and assert exactly one successful credential issuance. Test legitimate and invalid gym codes, forged roles and walk-in linking.
- [ ] <a id="p6-a2"></a>**P6-A2** Verify old and new token contracts, claims, revocation and empty/assigned me fields with two gyms and both locales. Trace one person's approved identities across two gyms through login, recovery, refresh, logout and revoked access. Preserve existing JWT auth contracts and verification settings (legacy `register-admin` was removed by user decision on 2026-12-03).
- [ ] <a id="p6-a3"></a>**P6-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p6-u1"></a>**P6-U1** As the permitted issuer obtain the gym’s code via P3. As a new trainee use it to register, sign in by each approved method and verify the gym, membership and assigned trainer on your own profile.
- [ ] <a id="p6-u2"></a>**P6-U2** As a prior walk-in, use the approved account-linking process. Verify the same membership remains. Try an invalid code or someone else’s details and see the approved refusal.
- [ ] <a id="p6-u3"></a>**P6-U3** As a trainer, sign in and check your own identity. As a signed-out or logged-out user, try the protected profile call and see access denied. Try a used or expired login code and see it rejected.

**Definition of Done**

Agent completion requires the P3-issued code → signup → scoped profile journey, the approved two-gym recovery/refresh example, concurrent OTP single use and all P6-A/G1–G5 evidence. Record developer handoff and human acceptance separately.

**Handoff Requirements**

Record mobile contract/version, credential matrix, linking rules, token/session lifecycle and developer handoff evidence. Update the phase history and acceptance evidence in shared memory.

<a id="p7"></a>

### Phase 7 — Admit and check out members with a rotating QR

**Status**

Not Started

**Objective**

A member can present a short-lived code and an authorized desk operator can record entry or exit with either scanner.

**Dependencies and Prerequisites**

P3–6. Use facility settings, authorized operators, eligibility/photo and member credentials. D05/D07 govern the session/API boundary and QR issuance. D06 governs visit charging and exit eligibility. D08 governs cache recovery and D26 the mobile handoff. Verify Redis in the intended environment.

**Scope**

Member QR API, Blade listening field, supported tablet camera, online scan result, durable attendance history and atomic occupancy updates. Offline sync is P9.

**PRD Requirements**

§§1.1–1.2, 3 scan/QR, 4.1 sequence and rules 1–4, 5 hardware, 6.2 QR, 7 ATTENDANCE_LOGS, 8 MVP QR, 9.4–5.

**Implementation Plan**

1. Provide trainee-only GET /api/v1/attendance/qr-code and document 30-second rotation of member_uuid:timestamp:signature under the approved issuance design. Give the mobile developer a timed example without secrets.
2. Wire USB HID keyboard input and camera reads into the Blade scanner. Authenticate the operator at POST /api/v1/attendance/scan under the approved session/API boundary. Check signature, age, gym, membership state, expiry, freeze and visit balance.
3. For a valid first scan persist check-in, adjust restricted visits as approved and increment the gym counter. For a valid subsequent exit persist checkout and decrement. Return 200 with green tone and member photo on admission or goodbye feedback on exit. Return 403 and a reason for expired/frozen access, and signal a stale code audibly.

**Business Rules and Edge Cases**

A paying eligible member can enter at 100/100. Serialize competing changes for a member. A retried request must not flip an entry into an unintended exit. Recover a failed cache update from permanent events. Reconstruct the correct gym count from durable events when the first operation after key expiry is a write.

**Expected Deliverables**

Online QR issuance and both web scanner inputs complete an auditable entry/exit cycle.

**Agent Verification Checklist**

- [ ] <a id="p7-a1"></a>**P7-A1** Exercise the 30-second boundary, altered/foreign codes, repeat requests, wrong staff role, exhausted visits and an expiry/freeze during an open visit against approved rules.
- [ ] <a id="p7-a2"></a>**P7-A2** Test admission of member 101, simultaneous scans, atomic counter updates and recovery if Redis fails after the database write. Check real wedge and camera input in the browser. Start with several open visits in two gyms, expire one counter and make its next operation an entry or exit. Compare both counts with the permanent records.
- [ ] <a id="p7-a3"></a>**P7-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p7-u1"></a>**P7-U1** As a trainee, request a rotating code. As desk staff, scan it with a USB scanner for entry, then scan a valid exit code by camera. See green feedback and the correct photo on entry, then a goodbye on exit.
- [ ] <a id="p7-u2"></a>**P7-U2** As owner, scan an eligible member with 100 of 100 places occupied. The scanner grants entry. As trainer, try operating the scanner and as staff try requesting a personal trainee QR. Both are denied. P8-U1/U2 verify the displayed over-capacity count once the meter ships.
- [ ] <a id="p7-u3"></a>**P7-U3** As reception, scan an expired screenshot, a code from another gym, and codes for expired, frozen and visit-exhausted members. See the correct denial and hear the stale-code alert. None adds an entry.
- [ ] <a id="p7-u4"></a>**P7-U4** As reception, submit the same captured scan twice after a response delay. See one attendance change. A separate intentional exit follows the approved rescan rule.

**Definition of Done**

Close agent implementation when the phase record contains a real or recorded wedge/camera scan pair tied to one entry and one exit with the correct membership and counter effects, all P7-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P7-U scenario until the user confirms it.

**Handoff Requirements**

Record signing/expiry and replay rules, session-to-scan contract, canonical counter key, eligibility and recovery behavior. Update the phase history and acceptance evidence in shared memory.

<a id="p8"></a>

### Phase 8 — Show current and historical crowdedness

**Status**

Not Started

**Objective**

A gym user can check current traffic and past hourly patterns. Forgotten exits clear automatically.

**Dependencies and Prerequisites**

P3, P7. D08 for gauge rounding, time basis, averages, latency acceptance and cache recovery. D26 for the occupancy envelope, client handoff and device performance criteria.

**Scope**

Occupancy API and authorized portal views, Redis read path, scheduled checkout, four-week history and over-capacity mobile presentation contract.

**PRD Requirements**

§§2, 3 crowdedness, 4.1.3–4 and sequence, 5 Redis/mobile performance, 6.2 current, 8 MVP occupancy, 9.2/5.

**Implementation Plan**

1. Run the checkout task every 15 minutes against open visits older than the configured gym threshold (120 minutes by default). Persist one automatic exit and update the same counter as manual checkout.
2. Publish GET /api/v1/occupancy/current with gym_name, current_occupancy, max_capacity, occupancy_percentage, status, last_updated_seconds_ago, cache_ttl_seconds and historical_hourly_peak. Supply four-week hourly averages. Serve hot reads from Redis with 60-second TTL. Recover missing/stale keys under the approved freshness policy.
3. Render the portal meter and hand off the four bands, copy, hourly bars and unclamped scale to Flutter. Fetch on screen view or pull-to-refresh only. Measure cache and whole-response timings separately against D08.

**Business Rules and Edge Cases**

Use green Quiet/Low (“Plenty of equipment available”) at 0–40%, yellow Moderate (“Normal activity”) at 41–75%, orange Peak/Crowded (“High traffic, wait times likely”) at 76–100%, and dark red (“Extremely Crowded / Over Capacity”) above 100%. Do not clamp values or allow negative counts.

**Expected Deliverables**

Tenant-isolated meter and hourly averages with automatic correction of forgotten exits.

**Agent Verification Checklist**

- [ ] <a id="p8-a1"></a>**P8-A1** Test thresholds including 40/41/75/76/100/101 and fractional decisions, timestamps, empty history, hour/day boundaries, branch isolation and graph values above 100%. Use a four-week event fixture with a hand-calculated expected hourly value and a second gym.
- [ ] <a id="p8-a2"></a>**P8-A2** Measure Redis and the complete protected request separately under the D08 percentile/load, network boundary, warm/cold conditions and SQL budget. Include auth, tenant binding, limits, history and serialization. At 60-second expiry race a new scan with reconstruction and reconcile durable visits to both gym counts. Race manual exit with scheduled exit, retry the task and verify a non-default gym threshold.
- [ ] <a id="p8-a3"></a>**P8-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p8-u1"></a>**P8-U1** As owner, desk, trainer and trainee, view your gym’s meter and refresh it after a scan. See count, capacity, percentage, band, freshness and four-week hourly averages. As SuperAdmin, try the live gym meter and see denial. With a prepared 100/100 gym, observe the scanner admit one further eligible member, then refresh the meter and see 101/100.
- [ ] <a id="p8-u2"></a>**P8-U2** As a trainee, compare quiet, moderate, peak and above-capacity sample hours. Verify colors/messages and that values such as 105% fit the gauge and chart. Leave the screen idle and confirm with the client tester that it makes no repeat requests.
- [ ] <a id="p8-u3"></a>**P8-U3** As reception, leave a test visit open past the gym’s threshold and the next 15-minute run. Refresh and see one fewer visitor. Manually checking out near that run must not remove two.

**Definition of Done**

Agent completion requires the protected endpoint measurements against the approved D08 target, a known four-week average, a correct post-expiry write, an above-capacity result and one scheduled automatic exit. Complete all P8-A/G1–G5 and record device evidence independently.

**Handoff Requirements**

Record aggregation window, scheduled clock, cache key/TTL and rebuild method, measured results and external mobile rendering/idle UAT status. Update the phase history and acceptance evidence in shared memory.

<a id="p9"></a>

### Phase 9 — Reconcile front-desk scans after an outage

**Status**

Not Started

**Objective**

Reception can capture scans during a network interruption and see their reconciliation on reconnection.

**Dependencies and Prerequisites**

P7–8. D09 governs offline door policy and conflicts. D08 governs event time/history on recovery. Apply the D04 restriction table when P2 is active.

**Scope**

Blade scanner local buffering, capture timestamps, reconnect synchronization, individual outcomes, attendance and occupancy reconciliation.

**PRD Requirements**

§§4.1, 9.1–2/4–5.

**Implementation Plan**

1. When connectivity drops, preserve the scoped event and capture time locally and show the approved pending/door outcome. Keep it distinct from a confirmed online admission.
2. On reconnect, replay events automatically through an authenticated tenant-bound reconciliation path. Persist each accepted transition once and return a disposition for duplicates, rejected and unresolved events.
3. Refresh displayed outcomes and occupancy after sync. Apply the approved handling for device clock changes, account switch, membership changes, offline duration and automatic exits.

**Business Rules and Edge Cases**

30-second QR expiry conflicts with delayed submission. A client timestamp alone cannot establish trustworthy admission. Never silently assign an offline event to the next signed-in gym.

**Expected Deliverables**

Both scanner inputs can recover from a simulated disconnect with traceable results.

**Agent Verification Checklist**

- [ ] <a id="p9-a1"></a>**P9-A1** Test disconnect before/after acknowledgement, partial batch failure, browser reload, expired login, duplicate sync, out-of-order exit and stale captures.
- [ ] <a id="p9-a2"></a>**P9-A2** Assert accepted events agree with history, auto-checkout, consumed visits and the recovered Redis count. Reconcile a late sync concurrent with a missing-key rebuild and automatic exit against visit balance, live count and the affected hourly series. Repeat sync and verify no second adjustment.
- [ ] <a id="p9-a3"></a>**P9-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p9-u1"></a>**P9-U1** As reception, disconnect a signed-in scanner, capture an entry and exit, reload, then reconnect. See pending status followed automatically by the approved outcome for each event.
- [ ] <a id="p9-u2"></a>**P9-U2** As reception, reconnect twice, including after an interrupted sync. The history and occupancy show each accepted action once.
- [ ] <a id="p9-u3"></a>**P9-U3** As another gym’s operator on the same device, sign in with the original buffer still pending. You cannot view or apply that gym’s records. As the original operator, review a rejected or stale capture.

**Definition of Done**

Close agent implementation when the phase record contains a disconnected browser capture reconciled exactly once after reconnect with an operator-visible disposition, all P9-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P9-U scenario until the user confirms it.

**Handoff Requirements**

Record offline admission decision, device/storage limits, clock trust, conflict resolution and recovery UAT. Update the phase history and acceptance evidence in shared memory.

<a id="p10"></a>

### Phase 10 — Publish and discover public and paid sessions

**Status**

Not Started

**Objective**

Owners and trainers publish classes and members can find the right session and available seats.

**Dependencies and Prerequisites**

P3, P4, P6. Use scoped rooms, trainer identities and authenticated mobile access. D05/D10 govern permitted bio editor/readers, room and bio sources, schedule visibility, edits, overlap and timezone. D11 applies to paid pricing/currency. D26 governs mobile handoff.

**Scope**

Owner portal and trainer authoring API, tenant session persistence, searchable member API. Booking writes start in P11.

**PRD Requirements**

§§1.2, 3 create/host, 4.2.1, 5 Flutter, 6.3 list/detail, 7 GYMS–SESSIONS, 8 MVP scheduling.

**Implementation Plan**

1. Collect title, category, trainer, room/zone, start/end, seat cap and free/included or paid price. Validate within the gym and save through owner Blade or authenticated trainer API. Allow the D10-authorized actor to supply the trainer biography from the agreed source. Show the agreed empty state where no biography is available.
2. Give owners their own gym’s sessions and trainers control of their own sessions. Apply approved changes to published sessions.
3. Expose GET /api/v1/sessions filtered by date, trainer and category and GET /api/v1/sessions/{id} with remaining seats, trainer bio and full status. Document empty results and errors.

**Business Rules and Edge Cases**

Class capacity is a hard seat limit independent of gym comfort capacity. Enforce valid timing, capacity and trainer/room ownership. The ERD’s class SESSIONS entity is distinct from the existing database-backed HTTP sessions table. Preserve active browser login and its data through class migrations.

**Expected Deliverables**

Publish a free class and paid class and retrieve both from the member API.

**Agent Verification Checklist**

- [ ] <a id="p10-a1"></a>**P10-A1** Test filters separately and together, invalid time range, price/capacity, trainer reassignment and tenant-scoped details. On a disposable database check browser login/session persistence before class migration, after it and after rollback.
- [ ] <a id="p10-a2"></a>**P10-A2** Exercise owner/own-trainer writes, another trainer, receptionist, member and SuperAdmin denials.
- [ ] <a id="p10-a3"></a>**P10-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p10-u1"></a>**P10-U1** As owner, publish a paid class. As trainer, publish a free class you host. As a member, filter by date, trainer and category and inspect times, room, price, trainer bio and seats. Obtain the room through its permitted facility source and have the permitted editor supply a bio. Verify that change on the member detail screen.
- [ ] <a id="p10-u2"></a>**P10-U2** As trainer, try editing another trainer’s class. As front desk, try creating one. See denial. As owner, submit invalid times or capacity and see a field error.
- [ ] <a id="p10-u3"></a>**P10-U3** As a member in another gym, search for the class and open its copied reference. Its details stay private.

**Definition of Done**

Close agent implementation when the phase record contains a published, filtered session whose detail, price and availability match the hosting trainer’s entry, all P10-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P10-U scenario until the user confirms it.

**Handoff Requirements**

Record session lifecycle, time zone, discovery fields, pricing and source of trainer biography. Update the phase history and acceptance evidence in shared memory.

<a id="p11"></a>

### Phase 11 — Reserve included and credit-funded seats

**Status**

Not Started

**Objective**

Members can claim and cancel seats fairly using an included entitlement or a class credit.

**Dependencies and Prerequisites**

P5–6, P10. D10/D11 govern eligibility, wallet supply, refunds, host changes and availability. P4a is required for any class credits sold at reception. D26 governs mobile acceptance. D18 governs reception tender where applicable.

**Scope**

Atomic booking and cancellation, included and one-credit methods, wallet supply under approved rules, sold-out display and availability release.

**PRD Requirements**

§§3 book/cancel, 4.2.2–4, 6.3 book/cancel, 7 SESSION_BOOKINGS, 8 MVP seats, 9.3.

**Implementation Plan**

1. Provide the approved way to issue/read class credits. Verify active entitlement or sufficient wallet balance, then commit one seat and any one-credit deduction together. For an approved reception credit sale, associate the funded balance to one open-shift receipt. A refused or repeated collection cannot mint extra credits.
2. Expose POST /api/v1/sessions/{id}/book and POST /api/v1/sessions/{id}/cancel. Show confirmation, disable booking at capacity with “Sold Out / Full” and return 409 “Session just sold out” to the losing last-seat claimant.
3. Apply the two-hour cancellation rule and approved credit handling. Make released capacity immediately claimable first-come, first-served. Deliver the agreed availability update mechanism for session viewers.

**Business Rules and Edge Cases**

No automated waitlist or payment pre-authorization for a waitlist. Guard double taps, duplicate bookings, retries, insufficient funds, wrong-gym and other members’ reservations.

**Expected Deliverables**

A member books, sees a real seat/credit change, and releases an eligible seat to the public pool.

**Agent Verification Checklist**

- [ ] <a id="p11-a1"></a>**P11-A1** On a lock-capable database race two verified users for seat 30. Assert one booked, one 409, total 30 and no loser debit. For any reception-funded wallet, verify the actual funding source before the booking.
- [ ] <a id="p11-a2"></a>**P11-A2** Test both methods, empty wallet, repeated reserve/cancel, before/at/after the cutoff and a new claimant immediately after cancellation. Apply D10 host changes with existing confirmed reservations. Verify resulting seats, wallet treatment and the availability control on a second open client. Exercise no-shift refusal and one funded receipt if credits are sold at the desk.
- [ ] <a id="p11-a3"></a>**P11-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p11-u1"></a>**P11-U1** As a member with class passes, book an included seat. As another member with one credit, book a credit seat and see the balance drop by one. Try without entitlement or credit and see refusal.
- [ ] <a id="p11-u2"></a>**P11-U2** As two members looking at the last seat, claim it together. Only one receives confirmation. The other sees sold out and the booking control becomes unavailable at full capacity.
- [ ] <a id="p11-u3"></a>**P11-U3** As a booked member, cancel before the cutoff. Another member can immediately claim the seat. Try at and inside the two-hour boundary and verify the approved result and credit balance. Keep the second member’s session open and observe the booking control change within the agreed freshness target.
- [ ] <a id="p11-u4"></a>**P11-U4** As a trainer or desk worker, try reserving for yourself. As a member, try canceling someone else’s reservation. Both actions are denied.

**Definition of Done**

Close agent implementation when the phase record contains a last-seat race and a cancellation/rebooking with matching wallet and inventory outcomes, all P11-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P11-U scenario until the user confirms it.

**Handoff Requirements**

Record credit source, debit/return semantics, last-seat evidence, cutoff and availability propagation contract. Update the phase history and acceptance evidence in shared memory.

<a id="p12"></a>

### Phase 12 — Confirm class bookings paid by card

**Status**

Not Started

**Objective**

A member can pay for a paid session in the app and obtain exactly one confirmed seat for a successful payment.

**Dependencies and Prerequisites**

P10–11. D10/D11 govern host changes, gateway, currency, refunds and settlement order. D26 covers the external client. Use a provider sandbox for integration evidence. The later payment method verifies cross-method contention.

**Scope**

Online method on the booking API, gateway interaction, callback/reconciliation and permitted cancellation outcome.

**PRD Requirements**

§§4.2.2–4, 5 mobile, 6.3 book/cancel, 9.3.

**Implementation Plan**

1. Expose the online choice with its approved charge and currency. Coordinate inventory and payment while the member goes through the provider flow.
2. Authenticate and correlate provider results to gym, member, amount and booking. Confirm once on approved success and release or resolve failed/abandoned attempts under D11.
3. Expose status on return to the app, including delayed success, cancellation, approved refund and any settlement conflict. Pass card receipts forward for reporting without treating them as drawer cash.

**Business Rules and Edge Cases**

A successful callback must not overbook a full session. A retry, delayed or duplicate notification cannot charge/confirm twice. Never trust the app’s claim of successful payment.

**Expected Deliverables**

Traceable card checkout and booking outcome, including gateway failure paths.

**Agent Verification Checklist**

- [ ] <a id="p12-a1"></a>**P12-A1** Test last-seat payment contention, untrusted callback, amount mismatch, duplicate/out-of-order event and success after expiry. Race online payment against a credit/included claimant. Exercise a delayed result after host change or seat reallocation and check both customer money and inventory. If desk holds already exist, include a held seat and a competing desk confirmation.
- [ ] <a id="p12-a2"></a>**P12-A2** Reconcile provider sandbox result, one seat, receipt and approved refund. Regression-test included and credit flows.
- [ ] <a id="p12-a3"></a>**P12-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p12-u1"></a>**P12-U1** As a trainee, pay for a paid class with an accepted test card. Reopen the session and see one confirmed seat and the correct amount.
- [ ] <a id="p12-u2"></a>**P12-U2** As a trainee, decline or abandon payment and try again. Check seat, status and charge against the agreed policy. A second member cannot buy an already committed last seat.
- [ ] <a id="p12-u3"></a>**P12-U3** As a paid attendee, cancel within and outside the allowed window. Verify the displayed booking result and agreed refund. Another member cannot see your receipt.

**Definition of Done**

Close agent implementation when the phase record contains a correlated gateway test payment and booking plus a failed or late callback reconciled without double sale, all P12-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P12-U scenario until the user confirms it. Require the mixed-method/host-change outcomes for all methods already delivered.

**Handoff Requirements**

Record gateway and sandbox verification, states, receipt ownership, settlement timing and refund treatment. Update the phase history and acceptance evidence in shared memory.

<a id="p13"></a>

### Phase 13 — Hold a class seat for payment at reception

**Status**

Not Started

**Objective**

A trainee obtains a tentative seat and the desk can confirm it before the hold expires.

**Dependencies and Prerequisites**

P4a, P10–11. Use open-shift collection, the published session and shared inventory. D10–D12 govern host changes, fourth method, privileges, cutoffs and remedies. D18 governs tender attribution, D26 mobile handoff. The later of P12/P13 verifies their interaction when both methods exist.

**Scope**

Mobile desk hold, staff confirmation in Blade, release at expiry, and an attributable receipt in the collecting shift.

**PRD Requirements**

§§3 POS vs member-only booking, 4.2.3–4, 6.3 payment-method discrepancy, 8 MVP paid classes.

**Implementation Plan**

1. Document the approved extension to the booking contract and issue a tentative reservation with a deadline 30 minutes before session start. Include active holds in available capacity.
2. At collection require a permitted open shift in this gym. Confirm payment, shift posting and seat together. With no open shift, refuse collection and leave the pending hold subject to its original deadline. A retry produces one receipt and one confirmation.
3. Expire unconfirmed holds, release capacity for immediate booking and show the updated status. Resolve simultaneous confirmation/expiry deterministically.

**Business Rules and Edge Cases**

Desk confirms an existing hold. Seat creation/cancellation as a member remains restricted. Define requests inside the hold window, late payment and the two-hour cancellation interaction before implementation.

**Expected Deliverables**

A member can obtain a hold, then reception can settle it in an open shift or the unpaid hold can expire.

**Agent Verification Checklist**

- [ ] <a id="p13-a1"></a>**P13-A1** Test before/at/after 30 minutes, near-start creation, expired hold, same seat race, wrong gym and repeated confirmation.
- [ ] <a id="p13-a2"></a>**P13-A2** With no open shift verify no collection, confirmation or posting. Race acceptance with shift close and hold expiry. Compete across available payment methods for the last seat and apply approved host changes to confirmed bookings, a desk hold and, when available, a pending card result. Reconcile seats, wallet, receipts/refunds and redisplayed availability. If P12 arrives later it owns the card/desk regression.
- [ ] <a id="p13-a3"></a>**P13-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p13-u1"></a>**P13-U1** As a member, request a desk hold before its deadline. As reception with no open shift, attempt collection and see refusal and an unconfirmed hold. Open a permitted shift, collect before expiry and retry. The member sees one confirmed seat and the shift shows one receipt.
- [ ] <a id="p13-u2"></a>**P13-U2** As a member with an unpaid hold, wait until the cutoff. Another member can take the released seat. Try requesting a hold inside 30 minutes and verify the approved response.
- [ ] <a id="p13-u3"></a>**P13-U3** As another gym’s receptionist, try confirming the hold. Access is denied. As the original receptionist, repeat a successful confirmation and see only one receipt.

**Definition of Done**

Agent completion requires P13-A/G1–G5 evidence of a refused collection without an open shift, exactly one confirmed seat and receipt in an open shift, and an expired hold released to a new claimant. Record outstanding cross-method and device acceptance for the owning milestone.

**Handoff Requirements**

Record the approved method, eligible operator, cutoffs, active shift, receipt identity, expiry and refund outcomes for P20 and later reporting.

<a id="p14"></a>

### Phase 14 — Build and assign workout guides

**Status**

Not Started

**Objective**

A trainer assembles an exercise split, personalizes it for an assigned trainee and the trainee can retrieve their current routine.

**Dependencies and Prerequisites**

P4–6. Use trainer identity and member assignments. D05 governs permitted discovery, D13 library/active-plan/template behavior and D26 the mobile handoff. D05 also sets visibility after trainer reassignment.

**Scope**

Trainer authoring API, exercise library access/provisioning, split routines, personal/gym templates, assignment and read-only trainee guide.

**PRD Requirements**

§§1.2, 3 build/assign, 4.3.1–2, 6.4 workout-plan, 7 EXERCISES/WORKOUT_PLANS/WORKOUT_DAYS/WORKOUT_EXERCISES, 8 MVP guides.

**Implementation Plan**

1. Provide the approved master/gym library workflow with muscle group, equipment, default sets/reps/rest and video/GIF demos. Author a split with ordered exercises, target defaults, notes and execution cues.
2. Save a program as personal or gym-wide, select it for one-click assignment with personalized adjustments, and persist the current guide for an assigned member. Deliver the trainer’s normal sign-in → assigned-trainee selection path from P5 assignments. Share this path with P15/P16. The first of P14–16 to ship owns the first usable selector.
3. Publish GET /api/v1/trainee/workout-plan and trainer operations with an agreed empty-plan state. The Flutter developer receives split order, prescriptions, media and notes in the export.

**Business Rules and Edge Cases**

Only assigned trainers author for their trainees. Personal template privacy and gym-wide reuse must survive reassignment. No set-by-set weight/rep logging.

**Expected Deliverables**

A trainer’s personalized prescription reaches the correct member as a reference guide.

**Agent Verification Checklist**

- [ ] <a id="p14-a1"></a>**P14-A1** Test library scope, private versus gym-wide visibility, assignment isolation, plan replacement and template edit propagation per D13. Verify the selection list, direct reads and subsequent removal of an assignment.
- [ ] <a id="p14-a2"></a>**P14-A2** Verify ordering, defaults/cues, demos, empty-plan response and denial of member writes or owner coaching access.
- [ ] <a id="p14-a3"></a>**P14-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p14-u1"></a>**P14-U1** As trainer, sign in and select an assigned trainee from your permitted list. Create a split with demos, rest and notes, save both template scopes, use one-click assignment and personalize it. Check reuse by a second trainer and later edits against the chosen D13 behavior.
- [ ] <a id="p14-u2"></a>**P14-U2** As the assigned trainee, open your guide and verify exercises, targets and cues in order. You can read the routine without entering set-by-set results.
- [ ] <a id="p14-u3"></a>**P14-U3** As an unassigned trainer or gym owner, try assigning a plan to this trainee and see denial. As a member without a plan, see the agreed empty result.

**Definition of Done**

Close agent implementation when the phase record contains a personalized split retrieved under the assigned member identity and denied to an unrelated trainer, all P14-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P14-U scenario until the user confirms it. Require normal trainer discovery through assignment before authoring or opening the guide.

**Handoff Requirements**

Record library provisioning, template visibility/version behavior, assignment rules and mobile guide example. Update the phase history and acceptance evidence in shared memory.

<a id="p15"></a>

### Phase 15 — Build and assign diet guides

**Status**

Not Started

**Objective**

A trainer gives an assigned trainee a diet guide with daily targets, structured meals and hydration guidance.

**Dependencies and Prerequisites**

P5–6. Reuse P14 template/selection conventions when available. If P15 is first, deliver the authorized trainee selection here. D05/D13 govern discovery, food source, units and versioning. D26 covers the external guide.

**Scope**

Trainer diet authoring API, food library relationships, meal suggestions, reusable personal/gym templates and trainee read API.

**PRD Requirements**

§§3 build/assign, 4.3.1–2, 6.4 diet-plan, 7 FOODS/DIET_PLANS/DIET_MEALS/DIET_MEAL_ITEMS, 8 MVP guides.

**Implementation Plan**

1. Support calorie ceiling, protein/carbohydrate/fat targets in grams, structured meal options and hydration goals. Use the approved food library boundaries and macro representation.
2. Enable gym-wide and private diet templates and one-click personalized assignment by an authorized trainer. Validate targets and ownership when saving meals and references.
3. Return the active guide at GET /api/v1/trainee/diet-plan, including meals, macro breakdown and hydration. Document no-plan and invalid assignment responses.

**Business Rules and Edge Cases**

Meal recommendations are reference material. Exclude meal-by-meal diaries. Preserve diet and workout guides independently.

**Expected Deliverables**

A trainee receives their customized meals and targets without exposing another member’s guide.

**Agent Verification Checklist**

- [ ] <a id="p15-a1"></a>**P15-A1** Test food/meal relationships, units, invalid targets, private/gym template access, personalization and member read-only access.
- [ ] <a id="p15-a2"></a>**P15-A2** Check one assigned trainee’s update does not alter another’s targets contrary to D13. Regress workout reads.
- [ ] <a id="p15-a3"></a>**P15-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p15-u1"></a>**P15-U1** As trainer, create a guide with calorie ceiling, three macros, meal options and hydration. Save private and gym templates and personalize one for a trainee.
- [ ] <a id="p15-u2"></a>**P15-U2** As that trainee, view the diet guide and confirm the agreed units and meal order. No food diary is required. As a member without a diet, check the empty state.
- [ ] <a id="p15-u3"></a>**P15-U3** As a different gym’s trainer, try using the gym template or assigning to the trainee. As an owner, try editing the diet. Access is denied. Repeat the assignment attempt as an unassigned trainer in the same gym.

**Definition of Done**

Close agent implementation when the phase record contains a saved meal/target plan returned to the intended member with approved units and template visibility, all P15-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P15-U scenario until the user confirms it.

**Handoff Requirements**

Record macro representation, food ownership, template behavior and an exported example including hydration. Update the phase history and acceptance evidence in shared memory.

<a id="p16"></a>

### Phase 16 — Submit daily reflections and coach from a weekly log

**Status**

Not Started

**Objective**

Members can complete the brief daily questionnaire and their assigned trainer can review adherence and leave weekly feedback.

**Dependencies and Prerequisites**

P5–6. Reuse the trainer selector from P14/P15 if already available, otherwise deliver it here under D05. D14 covers local day, calendar and feedback. P14/P15 are required for feedback that changes the corresponding plan. D26 governs mobile evidence.

**Scope**

Daily submission and month history, trainer calendar, weekly feedback or plan adjustment, and first usable trainer accountability API. P17–18 extend the same view.

**PRD Requirements**

§§3 daily logging/review, 4.3.1/3/4 dashboard, 6.4 daily-checkin/daily-checkins/accountability, 7 DAILY_CHECKINS, 8 MVP questionnaire.

**Implementation Plan**

1. Accept POST /api/v1/trainee/daily-checkin with trained_today, conditional 1–10 workout_rating, estimated calories, one diet-adherence status, optional sleep hours/water liters and short reflection. Keep it practical to complete in about 30 seconds.
2. Return own history at GET /api/v1/trainee/daily-checkins?month=…&year=… and assigned-member calendar/history at GET /api/v1/trainer/trainees/{id}/accountability. Supply approved green completed/yellow partial/red missed states.
3. Allow trainer encouragement or plan adjustments on the weekly log, expose feedback to the approved reader and distinguish it from the member’s own reflection. Use approved daily edit and membership/assignment dates.

**Business Rules and Edge Cases**

Support 100% On-Track, Mostly Followed Plan and Cheat Day / Off-Track. Skipping optional wellness fields alone cannot be assumed to define partial. No exercise-set or meal diary.

**Expected Deliverables**

A submitted check-in can be retrieved by month, reviewed by the assigned trainer and followed up in the weekly log.

**Agent Verification Checklist**

- [ ] <a id="p16-a1"></a>**P16-A1** Test both training answers, conditional ratings 1 and 10/out-of-range, all adherence choices, decimals for optional measures, duplicate day and month boundaries.
- [ ] <a id="p16-a2"></a>**P16-A2** Exercise all three calendar states with approved data, feedback permissions and assignment changes. Check the exact PRD payload and history filter.
- [ ] <a id="p16-a3"></a>**P16-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p16-u1"></a>**P16-U1** As trainee, submit a training day with rating, calories, adherence, sleep, water and a note. Submit a rest day without optional wellness values. Find both in their correct month.
- [ ] <a id="p16-u2"></a>**P16-U2** As trainee, enter an invalid rating and retry the same day. See the approved validation/edit outcome. Try a quick complete check-in and report whether the 30-second interaction is achievable in Flutter.
- [ ] <a id="p16-u3"></a>**P16-U3** As assigned trainer, view completed, partial and missed days and leave weekly encouragement or an adjustment. As the intended recipient, read the result. As an unassigned trainer or owner, try opening the same log and see denial. Start at trainer sign-in and select the trainee through the permitted list. Use prepared partial/missed dates and verify the agreed visibility after reassignment.

**Definition of Done**

Close agent implementation when the phase record contains a member reflection retrieved by month and displayed to the assigned trainer with the approved badge and weekly feedback, all P16-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P16-U scenario until the user confirms it. Verify sign-in, authorized trainee discovery and review without a pre-supplied member ID.

**Handoff Requirements**

Record calendar/weekly definitions, consented feedback readers, edit/assignment handling and accountability response extension points. Update the phase history and acceptance evidence in shared memory.

<a id="p17"></a>

### Phase 17 — Track body measurements and compare trends

**Status**

Not Started

**Objective**

A member records weight and circumference and their trainer can compare weight, calories and workout consistency over time.

**Dependencies and Prerequisites**

P5–6, P16. D15 for conversions, missing days, repeated readings and aggregation. D14 controls check-in period alignment. D26 covers device chart evidence.

**Scope**

Body metric entry and history, seven-day moving average, trainer comparison series and client chart contract.

**PRD Requirements**

§§3 body metrics, 4.3.4 metrics and interactive charts, 6.4 body-metric/accountability, 7 BODY_METRICS, 8 MVP progress.

**Implementation Plan**

1. Accept POST /api/v1/trainee/body-metric with weight entry in kg/lbs and supported periodic chest, waist, hips, arms and thighs. Map client units to the documented API including weight_kg and cm measurements.
2. Expose the member’s weight trend and compute the seven-day moving average using approved sample and missing-day rules. Provide comparable calorie averages and workout consistency from daily reflections.
3. Extend the assigned trainer’s accountability view for interactive chart comparison. Return clear units, dates and empty/sparse-series results.

**Business Rules and Edge Cases**

Weight and circumferences can be recorded on different schedules. A missing measurement is not a zero. Enforce approved validation and prevent access after assignment changes as specified.

**Expected Deliverables**

A saved reading becomes a point on a documented, reproducible trend and trainer comparison.

**Agent Verification Checklist**

- [ ] <a id="p17-a1"></a>**P17-A1** Check known seven-day fixtures in kg and lb, fractional values, missing days, period boundaries and repeat submissions.
- [ ] <a id="p17-a2"></a>**P17-A2** Verify all five circumference fields round-trip and chart series align with actual check-in dates. Test another member and trainer cannot read/write them.
- [ ] <a id="p17-a3"></a>**P17-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p17-u1"></a>**P17-U1** As trainee, record weight in both supported units on different days and add all five circumferences periodically. Verify their units and the seven-day trend against supplied example readings.
- [ ] <a id="p17-u2"></a>**P17-U2** As assigned trainer, compare weight, calories and workout consistency across the same dates, including gaps. As an unassigned trainer, try the same comparison and see denial.
- [ ] <a id="p17-u3"></a>**P17-U3** As trainee, submit an invalid measurement and view a period without readings. See a validation message and the agreed empty trend respectively.

**Definition of Done**

Close agent implementation when the phase record contains a known series of weigh-ins reproduced as a seven-day trend alongside correctly dated check-in aggregates, all P17-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P17-U scenario until the user confirms it. Record the numerical sparse-week example and expected chart units under D15.

**Handoff Requirements**

Record units, rounding, date alignment, averaging examples and client chart acceptance. Update the phase history and acceptance evidence in shared memory.

<a id="p18"></a>

### Phase 18 — Share controlled progress photos with a trainer

**Status**

Not Started

**Objective**

A trainee can share a private pose set and their assigned trainer can compare progress over 30, 60 and 90 days.

**Dependencies and Prerequisites**

P5–6, P16. D16 governs cadence, pose completeness, intake contract, authorization lifetime and failure handling. U12 settles storage-only scope for non-photo documents. D25 covers test storage/provider, D26 external compression/viewer evidence. Verify available adapter support and seek approval before adding a dependency.

**Scope**

Photo intake, authorized pre-signed storage, durable upload frequency enforcement and accountability gallery. Flutter developer owns client compression and comparison rendering. Check the selected provider against the available private disk/adapter and the U12 storage scope.

**PRD Requirements**

§§2 storage, 3 photos, 4.3.4, 6.4 progress-photos/accountability, 7 PROGRESS_PHOTOS, 8 MVP progress, 9.6.

**Implementation Plan**

1. Agree the §6.4/§9.6 intake contract before freezing the mobile API. For server-received multipart, specify how actual content is checked before storage authorization. For direct upload, agree enforceable pre-transfer limits, scoped expiring access and private finalization after checking actual bytes. Identify any change to the PRD validation sequence for user approval. Document the selected contract for front/side/back WebP, ≤1080p and ≤5 MB per file.
2. Persist the set for its member, enforce the approved rolling interval in the database and handle simultaneous requests, failed parts and cleanup without allowing a second committed set. Demonstrate private object-storage capability here. U12 requires no non-photo document workflow. The configured S3 disk alone does not establish adapter availability or transfer restrictions.
3. Extend trainer accountability with authorized short-lived access and chronological pairs for 30/60/90-day comparisons. Prevent exposure through copied identifiers, other gyms or publicly readable objects.

**Business Rules and Edge Cases**

§§6.4/9.6 mandate at most one set every seven days; §4.3 also mentions biweekly. Resolve whether a stricter cadence exists. No generic requests-per-minute throttle can enforce the interval.

**Expected Deliverables**

An authorized upload persists privately and yields comparable sets only to authorized viewers.

**Agent Verification Checklist**

- [ ] <a id="p18-a1"></a>**P18-A1** Test exact size/resolution/format limits, falsified size, concurrent uploads, interval boundary, partial sets and expired pre-signed links against approved storage behavior. Show what constrains the transfer before storage, verify actual byte limits at and just over the boundary, cleanup and quota for abandoned transfers, and unreadability of incomplete/rejected objects.
- [ ] <a id="p18-a2"></a>**P18-A2** Test member/assigned trainer versus other members, owner, desk and cross-gym access. Verify comparison order and periods with historical fixtures. Repeat reads after trainer reassignment, including previously issued URLs, against the D16 lifetime decision.
- [ ] <a id="p18-a3"></a>**P18-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p18-u1"></a>**P18-U1** As trainee, upload a valid front/side/back set, then retry before and at the approved interval. Check which set is accepted. Try an oversized, wrong-format or over-resolution image and see rejection.
- [ ] <a id="p18-u2"></a>**P18-U2** As trainee, interrupt one upload and retry. See the approved recovery outcome and quota. With the Flutter developer, confirm client compression occurs before transfer.
- [ ] <a id="p18-u3"></a>**P18-U3** As assigned trainer, compare example pairs at 30, 60 and 90 days. As an unrelated user try viewing them, and try an expired photo link. Private images remain inaccessible.

**Definition of Done**

Close with all P18-A/G1–G5, private storage and transfer-limit evidence under the approved contract, a valid pose set, rolling quota, rejected/abandoned transfer outcomes and an authorized 30/60/90-day comparison. Track Flutter compression and device UAT separately.

**Handoff Requirements**

Record approved intake handshake, quota policy, failure recovery, object authorization and external compression/viewer evidence. Update the phase history and acceptance evidence in shared memory.

<a id="p19"></a>

### Phase 19 — Deliver an optional end-of-day reminder

**Status**

Not Started

**Objective**

A trainee who opts in can receive a reminder to complete the daily check-in on a registered device.

**Dependencies and Prerequisites**

P6, P16. D14/D17 govern local day, consent, timing, suppression and device lifecycle. An FCM test project supports agent verification. D26 names the external iOS/Android acceptance owner and devices.

**Scope**

FCM token registration, preference, scheduled reminder dispatch, device removal/rotation and delivery evidence.

**PRD Requirements**

§§2 queues, 4.3.3 optional reminder, 5 FCM, 6.1 fcm-token.

**Implementation Plan**

1. Expose authenticated POST /api/v1/auth/fcm-token and the approved preference controls. Bind devices to the actual account and support token replacement and sign-out.
2. Queue the optional reminder on the approved local schedule. Use check-in history only as authorized by the reminder policy. Handle transient and invalid-token responses without duplicate logical sends.
3. Hand over payload, navigation target and token/permission lifecycle to the Flutter developer for iOS and Android verification.

**Business Rules and Edge Cases**

8 PM is an example. A device token is not blanket consent. Guard against sending another member’s reflection or notifications to a reassigned device.

**Expected Deliverables**

An opted-in test account produces a verified dispatch to FCM and an opted-out account is excluded. Actual delivery and navigation on iOS/Android are separate human outcomes.

**Agent Verification Checklist**

- [ ] <a id="p19-a1"></a>**P19-A1** Test opt-in/out, local-date boundary, token rotation, logout, invalid and repeated sends with controlled time and a fake provider.
- [ ] <a id="p19-a2"></a>**P19-A2** Use the actual Redis worker and a test FCM project to record one consented dispatch and provider acceptance, retry and opt-out outcomes. Hand off the payload and fixtures. The user's device receipt and navigation evidence belong to P19-U1/U2.
- [ ] <a id="p19-a3"></a>**P19-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p19-u1"></a>**P19-U1** As a trainee with a test device, enable reminders, register the device and wait for the agreed time. Open the notification and reach the correct daily check-in. With the external developer, record receipt and navigation separately on iOS and Android.
- [ ] <a id="p19-u2"></a>**P19-U2** As a trainee, disable reminders or sign out, then have another member use the device. Confirm the former account’s reminders stop. Check already-completed days against the approved rule.
- [ ] <a id="p19-u3"></a>**P19-U3** As a signed-out user, try registering a device token and see refusal.

**Definition of Done**

Close agent implementation when the phase record contains a consented test notification accepted by FCM and an opted-out case excluded from dispatch, with actual device receipt tracked separately, all P19-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P19-U scenario until the user confirms it.

**Handoff Requirements**

Record preference rules, scheduler timezone, FCM project reference (no credentials), retry outcomes and actual device acceptance status. Update the phase history and acceptance evidence in shared memory.

<a id="p20"></a>

### Phase 20 — Operate and reconcile a cash drawer

**Status**

Not Started

**Objective**

A receptionist runs their own shift and the owner can inspect the expected versus counted closeout.

**Dependencies and Prerequisites**

P4a. Extend its open-shift payments and basic close. D18 governs payouts, tender attribution, owner operations and corrections. P5/P11/P13 supply their desk receipts as those methods ship, P12 only if its external card totals belong in the approved report. Integrate existing sources now and require the first later sale from each new source to regress this report.

**Scope**

Extend P4a’s drawer with payouts, PT and other approved source categories, separate card totals, variance and detailed closed reports in Blade.

**PRD Requirements**

§§1.1–1.2, 3 cash drawer & POS, 4.4.2, 7 SHIFT_REGISTERS, 8 enhanced POS.

**Implementation Plan**

1. Extend the existing shift workflow to capture membership, PT, product and other approved receipts and petty-cash payouts using their source and tender. Use the P4a open-shift collection for every reception sale.
2. Associate in-scope desk receipts once and keep external card activity distinguishable according to D18. Validate shift ownership and status for every transaction.
3. At close capture counted cash. Show opening float plus cash receipts less payouts (and approved adjustments), expected/actual, discrepancy and separate card totals. Preserve a reproducible closed report for owner and own-shift review.

**Business Rules and Edge Cases**

Reception operates its own shift. The owner has full shift-management authority within their gym. U11 requires an open shift for collection. D18 specifies the operational actions, concurrent/overnight shifts, corrections and reversals.

**Expected Deliverables**

A human can reconcile a mixed-tender shift against a known drawer count.

**Agent Verification Checklist**

- [ ] <a id="p20-a1"></a>**P20-A1** Verify a 100 opening float + 60 cash − 10 payout gives 150 expected. With 145 counted show a shortage of 5 and list a 40 card sale separately.
- [ ] <a id="p20-a2"></a>**P20-A2** Test duplicate/late entries, competing close/post, refused collections without an open shift, foreign shifts and the approved correction history. Exercise the same-gym owner's permitted operation and peer clerk denial. Reconcile P13 and other sources as each is delivered.
- [ ] <a id="p20-a3"></a>**P20-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p20-u1"></a>**P20-U1** As receptionist, open with 100, record cash sales totaling 60 across membership, PT and products, a 10 payout and a 40 card sale. Close with 145. See expected 150, actual 145, shortage 5 and card 40.
- [ ] <a id="p20-u2"></a>**P20-U2** As an owner, perform the D18-approved operation on another employee’s shift in your gym and inspect its closeout. As a different desk clerk and as another gym's owner, attempt that same operation. Both are refused.
- [ ] <a id="p20-u3"></a>**P20-U3** As receptionist, repeat close or try posting after close. See the approved closed-shift outcome and check a previously confirmed class payment appears only once where applicable.

**Definition of Done**

Close agent implementation when the phase record contains a closed shift whose cash count, variance and card totals independently reconcile with its source entries, all P20-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P20-U scenario until the user confirms it.

**Handoff Requirements**

Record attribution/cutoffs, report arithmetic, closed-shift correction process and sources for payroll/P&L. Update the phase history and acceptance evidence in shared memory.

<a id="p21"></a>

### Phase 21 — Calculate trainer salary and commissions

**Status**

Not Started

**Objective**

An owner can configure pay terms and review a payroll calculation from qualifying sessions and PT receipts.

**Dependencies and Prerequisites**

P4, P10, P20. Use staff, qualifying classes and PT receipts. P11/P12/P13 are inputs only when D19 selects their events as qualifying service. Approve period, rates, attribution, reversals and rounding.

**Scope**

Owner-only fixed pay, per-session commission and PT revenue splits, qualifying-event capture and payroll report.

**PRD Requirements**

§§1.2, 3 staff & commissions, 4.4.3, 8 enhanced payroll.

**Implementation Plan**

1. Let the owner enter approved compensation terms with their effective period and validate the split. Introduce any approved session-completion or PT attribution workflow required to substantiate earnings.
2. Combine the fixed salary, eligible session count × rate and trainer share of applicable PT receipts for the selected period. Preserve source items, corrections and the calculation basis.
3. Show owner a reproducible payroll breakdown and prevent recalculation or retries from counting a session or receipt twice. Make figures available for approved P&L treatment.

**Business Rules and Edge Cases**

60% gym / 40% trainer is an example. Posting a booking alone does not prove a trainer earned commission unless approved. Rights to operate a shift do not grant payroll access.

**Expected Deliverables**

Owner can trace a pay period total to terms, sessions and PT receipts.

**Agent Verification Checklist**

- [ ] <a id="p21-a1"></a>**P21-A1** Use approved fixture terms and independently recompute all three components, period boundaries, rounding and reversals.
- [ ] <a id="p21-a2"></a>**P21-A2** Test rate changes, reruns, cross-gym receipts, denied payroll access for SuperAdmin, desk, trainer and member.
- [ ] <a id="p21-a3"></a>**P21-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p21-u1"></a>**P21-U1** As owner, set test terms and compare a period containing fixed salary, one qualifying session and a PT receipt to your manual calculation. Inspect each contributing item.
- [ ] <a id="p21-u2"></a>**P21-U2** As owner, review a period with no qualifying sessions and a corrected receipt. Reopen the report and verify the approved amount appears once.
- [ ] <a id="p21-u3"></a>**P21-U3** As a trainer, receptionist or platform administrator, try opening gym payroll and see denial.

**Definition of Done**

Close agent implementation when the phase record contains a reproducible pay period with salary, eligible sessions and PT shares tied to approved source items, all P21-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P21-U scenario until the user confirms it.

**Handoff Requirements**

Record qualifying evidence, effective dating, split/rounding, inclusion in P&L and verified payroll example. Update the phase history and acceptance evidence in shared memory.

<a id="p22"></a>

### Phase 22 — Review gym financial reports and profit and loss

**Status**

Not Started

**Objective**

An owner can review their gym’s income, costs and profit or loss for an agreed period.

**Dependencies and Prerequisites**

P20–21. Include other sources selected under D20, such as P5 or P11–13 where recognized. Approve missing expense inputs, recognition and report definitions. Any cross-branch consolidated view needs explicitly approved authorization.

**Scope**

Owner Blade financial reports and P&L, approved adjustments/source entry where existing records are insufficient, gym and permitted branch scope.

**PRD Requirements**

§§1.1–1.2, 3 financial reports & P&L, 4.4.

**Implementation Plan**

1. Agree line items, dates, currencies and sources, including how salary, commissions, refunds, payouts and physical sales are treated. Provide any approved missing expense-capture path in this slice.
2. Build period reporting from attributable financial records. Show income, expenses and profit/loss with the agreed period and branch filters and drill-down evidence.
3. Reconcile totals with shifts, card payments and payroll. Exclude drawer floats, double-counted transfers or unrelated tenant/platform data under the approved definitions.

**Business Rules and Edge Cases**

SuperAdmin may see global SaaS metrics only. Drawer cash variance is not automatically an expense. Reconcile later merchandise using the approved accounting basis in P24.

**Expected Deliverables**

A reproducible owner report with traceable, tenant-isolated figures.

**Agent Verification Checklist**

- [ ] <a id="p22-a1"></a>**P22-A1** Reconcile a multi-tender test period against expenses and payroll. Exercise refunds, period edges, empty period, two branches and duplicate payment sources.
- [ ] <a id="p22-a2"></a>**P22-A2** Test all non-owner roles and another owner are denied gym-level reports and financial details.
- [ ] <a id="p22-a3"></a>**P22-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p22-u1"></a>**P22-U1** As owner, choose a period with known sales, expenses and trainer pay, then compare the report with your manual P&L and the drawer report.
- [ ] <a id="p22-u2"></a>**P22-U2** As owner, change the period or approved branch filter, including a period with no activity. Only the selected scope appears.
- [ ] <a id="p22-u3"></a>**P22-U3** As SuperAdmin, desk, trainer, member and another gym’s owner, attempt to open the gym’s financial report and see denial.

**Definition of Done**

Close agent implementation when the phase record contains a period P&L reconciled to its source transactions and inaccessible to non-owners, all P22-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P22-U scenario until the user confirms it.

**Handoff Requirements**

Record report definitions, source-to-line mapping, accounting period, reconciled example and outstanding exclusions. Update the phase history and acceptance evidence in shared memory.

<a id="p23"></a>

### Phase 23 — Operate a physical turnstile from an attendance decision

**Status**

Not Started

**Objective**

At a gym with approved hardware, a valid admission can actuate its own turnstile and operators can see delivery failures.

**Dependencies and Prerequisites**

P7–9. D06/D21 govern the effect of failed movement/manual passage on restricted visits and attendance. D09 covers offline authority. Obtain the approved device/protocol and safe test procedure.

**Scope**

HTTP webhook controller/integration, device-to-gym association, approved relay actions, delivery result and desk feedback.

**PRD Requirements**

§§2 hardware, 4.1 attendance, 8 enhanced physical turnstile relay, 9.1/4/5.

**Implementation Plan**

1. Implement the approved device setup and controller/integration for the agreed direction of HTTP calls. Bind an authenticated device to its own gym and an identified attendance decision.
2. Deliver only the authorized relay action and validate acknowledgements as supported by the device. Tie retries to the same action and record success/failure for the operator.
3. Verify the approved outage, unlocked/locked and manual handling procedures with an authorized hardware contact before onsite use.

**Business Rules and Edge Cases**

A mechanical failure and a denied membership have different outcomes. An expired code, foreign gym or repeated callback must not cause an unauthorized unlock.

**Expected Deliverables**

A supported relay performs the approved action against an actual attendance event and exposes the outcome.

**Agent Verification Checklist**

- [ ] <a id="p23-a1"></a>**P23-A1** Test valid and rejected scans, device impersonation/foreign gyms, retries, timeouts and duplicate acknowledgements with a test device or simulator.
- [ ] <a id="p23-a2"></a>**P23-A2** Use approved fixtures for a failed opening, confirmed manual passage and a repeated acknowledgement. Reconcile the attendance event, restricted visit balance and occupancy for each, including replay, and regress P7–9. Record actual physical device UAT separately.
- [ ] <a id="p23-a3"></a>**P23-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p23-u1"></a>**P23-U1** As reception at a configured test gate, scan an eligible and then an expired member. Observe the agreed relay action only for the eligible admission.
- [ ] <a id="p23-u2"></a>**P23-U2** As the authorized operator, disconnect the relay, scan and restore connectivity. See the approved failure/fallback feedback without a surprise repeat unlock. Compare attendance, visits remaining and meter with the approved failed-opening example, then repeat for confirmed manual passage and duplicate acknowledgement.
- [ ] <a id="p23-u3"></a>**P23-U3** As a second gym’s operator, try using the first gym’s device. It cannot open that gym’s gate.

**Definition of Done**

Close with P23-A/G1–G5, a verified attendance-to-relay exchange and reconciled failed-opening, manual-passage and repeated-acknowledgement examples under D21. Hardware human acceptance stays pending until confirmed.

**Handoff Requirements**

Record device protocol/model, approved physical behavior, operator procedures and whether real hardware was accepted. Update the phase history and acceptance evidence in shared memory.

<a id="p24"></a>

### Phase 24 — Buy supplements and merchandise through the store API

**Status**

Not Started

**Objective**

A trainee can complete the approved in-app purchase workflow and the gym can fulfill and account for the order.

**Dependencies and Prerequisites**

P6. Agree the D22 catalog, payment and fulfillment path. P12 is required only for a reused online checkout, P4a for reception collections. D18 determines tender attribution and D20 the report treatment. P20/P22 are needed to verify their report integrations when available. D26 covers Flutter acceptance.

**Scope**

Approved catalog/management portal and mobile shopping API, order/fulfillment lifecycle and financial integration. Flutter screens are external.

**PRD Requirements**

§§1.2 POS, 4.4.2 products, 8 enhanced in-app supplement and merchandise store.

**Implementation Plan**

1. Provide the approved actor a way to offer gym products with the agreed price, availability and fulfillment options. Expose only the authorized catalog to member clients.
2. Implement the agreed browsing, purchase, stock/payment and order-result workflow. Confirm or release stock and money consistently when a request fails or is repeated.
3. Let the authorized gym actor complete fulfillment and the purchaser retrieve the result. Connect each sale/refund once to the approved financial source and deliver API examples to Flutter.

**Business Rules and Edge Cases**

The PRD names a store but does not authorize a specific cart, shipping, tax, inventory or refund policy. Determine these before setting acceptance examples in the phase record.

**Expected Deliverables**

A test member completes an agreed product order through to its visible fulfillment and accounting result.

**Agent Verification Checklist**

- [ ] <a id="p24-a1"></a>**P24-A1** Test order totals, unavailable stock and competing orders under approved inventory rules, declined/abandoned payment and repeated requests. If reception collects, assert no charge/post without an open shift and one attributable receipt on retry.
- [ ] <a id="p24-a2"></a>**P24-A2** Reconcile the fulfilled or refunded test order to its approved financial source, then verify P20/P22 reporting when available. Test non-purchaser and cross-tenant access.
- [ ] <a id="p24-a3"></a>**P24-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p24-u1"></a>**P24-U1** As the approved catalog manager, offer a test supplement and merchandise item. As a trainee, find them, place an approved purchase and see price and order status.
- [ ] <a id="p24-u2"></a>**P24-U2** As the permitted fulfillment operator, complete the order. As purchaser, verify the new status. As another member, try reading the order and see denial.
- [ ] <a id="p24-u3"></a>**P24-U3** As a trainee, attempt an unavailable purchase or failed payment and retry. Verify stock, charge and status against the signed-off policy. As owner, confirm the sale is counted once.

**Definition of Done**

Close agent implementation when the phase record contains a purchase followed through fulfillment and financial reconciliation using the approved store rules, all P24-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P24-U scenario until the user confirms it. Record report reconciliation when the receiving report exists, or assign its regression to that report's first delivery.

**Handoff Requirements**

Record confirmed store scope, actor rights, order states, settlement/fulfillment terms, mobile handoff and outstanding UAT. Update the phase history and acceptance evidence in shared memory. If a report does not yet exist, record its owning phase and carry the receipt example into that phase's first verification.

<a id="p25"></a>

### Phase 25 — Send approved WhatsApp reminders

**Status**

Not Started

**Objective**

Eligible recipients receive the approved gym reminder through the chosen WhatsApp gateway.

**Dependencies and Prerequisites**

P1. Each D23 reminder also requires its approved event producer and the staff/member consent path it uses. Provider, permissions, timing, test recipient and approved content are required for that trigger.

**Scope**

Twilio or approved local gateway, recipient consent, approved triggers/content, dispatch and delivery status. FCM remains a separate channel.

**PRD Requirements**

§§1.2, 5 notification context, 8 enhanced WhatsApp bot.

**Implementation Plan**

1. Add the approved opt-in/opt-out path and select recipients from the correct gym and event. Provide only the configuration controls and message templates approved by the user.
2. Deliver through the chosen gateway with authenticated status events where supported. Handle retryable failures, duplicates, stale triggers and opt-out before dispatch.
3. Expose delivery outcomes to authorized operators and verify a real sandbox/test number before claiming delivery.

**Business Rules and Edge Cases**

No PRD-defined campaign frequency, recipients or marketing permission. A phone used for login or FCM opt-in does not authorize WhatsApp reminders.

**Expected Deliverables**

A real approved business event produces one consented reminder with observable outcome.

**Agent Verification Checklist**

- [ ] <a id="p25-a1"></a>**P25-A1** Use controlled time to test trigger, cancellation, opt-out, timing and duplicate events. Verify gateway failure and tenant-specific sender/recipient isolation.
- [ ] <a id="p25-a2"></a>**P25-A2** Check the test-number delivery outcome separately from the API provider’s accepted/queued state.
- [ ] <a id="p25-a3"></a>**P25-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p25-u1"></a>**P25-U1** As an eligible recipient with a test number, opt in and trigger the agreed event. Receive the correct gym’s reminder at the approved time.
- [ ] <a id="p25-u2"></a>**P25-U2** As that recipient, opt out before the next send. No reminder arrives. As the permitted operator, inspect the outcome of an invalid number or unavailable gateway.
- [ ] <a id="p25-u3"></a>**P25-U3** As another gym’s staff member, try reading or triggering this reminder and see denial.

**Definition of Done**

Close agent implementation when the phase record contains an approved, consented test event processed by the gateway, with opt-out and delivery outcome evidenced, all P25-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P25-U scenario until the user confirms it.

**Handoff Requirements**

Record trigger/consent matrix, templates, provider reference, delivery verification and outstanding operator or recipient UAT. Update the phase history and acceptance evidence in shared memory.

<a id="p26"></a>

### Phase 26 — Monitor platform health and global SaaS performance

**Status**

Not Started

**Objective**

A SuperAdmin can review approved platform metrics and system health without access to gyms’ private finances.

**Dependencies and Prerequisites**

P1. Use the sources selected by D24, including P2 for subscription metrics. Use existing Pulse, liveness, dependency health and correlation. Apply U06 bootstrap and existing diagnostic guards. D27 decides the release milestone.

**Scope**

SuperAdmin platform dashboard, aggregate subscription/trial/tenant metrics as approved, health signals and navigation to authorized diagnostics.

**PRD Requirements**

§§1.2 SuperAdmin, 2 architecture, 3 global SaaS only, 4.5, 5.

**Implementation Plan**

1. Define each approved metric’s denominator, reporting period and source. Derive platform aggregates from tenant subscriptions/provisioning and approved events. Distinguish billed organizations from gym tenants when counting Enterprise branches.
2. Present global SaaS figures and system-health status in the platform portal. Reuse existing health/Pulse monitoring under its correct guard and respect its configuration.
3. Test isolation between platform totals and individual gym revenue/payroll, degraded dependencies and restricted diagnostics access.

**Business Rules and Edge Cases**

Operational health monitoring already exists in the template. Business metrics require approved definitions. Never expose a gym P&L through a global metric drill-down.

**Expected Deliverables**

SuperAdmin can reconcile platform figures to known trial/subscription changes and identify an unhealthy dependency.

**Agent Verification Checklist**

- [ ] <a id="p26-a1"></a>**P26-A1** Test multiple gym lifecycle transitions against agreed metrics, empty periods and failure states.
- [ ] <a id="p26-a2"></a>**P26-A2** Regress /up, /api/health, request ID, health throttle and viewPulse authorization/local opt-in. Deny other PRD roles the platform dashboard.
- [ ] <a id="p26-a3"></a>**P26-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] <a id="p26-u1"></a>**P26-U1** As SuperAdmin, open the portal after two test gyms change trial or billing state and verify the global totals against the approved definitions.
- [ ] <a id="p26-u2"></a>**P26-U2** As SuperAdmin, inspect health during a controlled test dependency interruption, then after recovery. Gym-level P&L remains unavailable.
- [ ] <a id="p26-u3"></a>**P26-U3** As owner, desk, trainer or trainee, open a copied platform metrics/diagnostics link. Privileged platform data is denied. Distinguish the privileged dashboard from the public health probe and the configured local Pulse opt-in.

**Definition of Done**

Close agent implementation when the phase record contains platform totals reconciled against the agreed metric definitions and authorized diagnostic views, all P26-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P26-U scenario until the user confirms it.

**Handoff Requirements**

Record metric definitions, health signal sources, regression evidence and release-level reconciliation. Update the phase history and acceptance evidence in shared memory.

## PRD coverage matrix

The rows map requirements to implementation and acceptance evidence. “Planned” describes coverage in this roadmap. No row has been verified in running business code. Decision references gate only the affected behavior. A linked agent or human checklist describes the evidence required. External client delivery and human acceptance remain open.

| PRD Requirement                                                                                                                                             | Assigned Phase(s)                                  | Verification Reference                                                                                                                               | Status                                                                         |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| §1.1 Integrated gym operations and §1.2 five stakeholder journeys                                                                                           | All slices, including 4a                           | Final [F2](#f2) and [F3](#f3) / role rows below                                                                                                      | Planned                                                                        |
| §2 / §5 PHP 8.3+, Laravel 11 REST and Blade; §8 MVP 1–2                                                                                                     | 1, 4, 6                                            | [P1-A2](#p1-a2), [P6-A2](#p6-a2) / U01                                                                                                               | Approved change to Laravel 13                                                  |
| §2 / §5 portal Blade, Livewire/Alpine, Tailwind / SuperAdmin, owner, desk                                                                                   | 1–5 including 4a, 7–10, 13, 20–26                  | [P1-U1](#p1-u1), [P3-U1](#p3-u1), [P7-U1](#p7-u1), [P26-U1](#p26-u1) / [F2](#f2)                                                                     | Planned                                                                        |
| §2.1 single relational DB (PostgreSQL/MySQL), gym_id on every tenant record, global read/write scope and authenticated session/bearer resolver              | 1, all tenant slices                               | [P1-A2](#p1-a2), [G2](#g2), [F4](#f4)                                                                                                                | First-owner scope approved / D03/D05 for later multi-gym identity              |
| §2 / §6 / §8 MVP 2 session and Sanctum mobile auth / v1 trainer/trainee API                                                                                 | 1, 6, 10, 14–19                                    | [P1-A2](#p1-a2), [P6-A1](#p6-a1)/[A2](#p6-a2) / U01                                                                                                  | Approved change to JWT / D05                                                   |
| §2 / §5 Redis counters/60s, Redis async queues and durable DB history                                                                                       | 1, 7–9, 19 and later queued deliveries             | [P1-A4](#p1-a4), [P7-A2](#p7-a2), [P8-A2](#p8-a2), [P19-A2](#p19-a2), [F5](#f5)                                                                      | Planned / worker and endpoint evidence separate                                |
| §2 S3/object storage for private photos and documents                                                                                                       | 18                                                 | [P18-A1](#p18-a1)/[A2](#p18-a2), [F1](#f1)                                                                                                           | U12 confirms storage-only scope for non-photo documents / D16 for photo intake |
| §2 / §5 Flutter iOS and Android, native camera/QR, 60fps                                                                                                    | 6–8, 10–19, 24                                     | [P7-U1](#p7-u1), [P8-U2](#p8-u2), [P18-U2](#p18-u2), [F6](#f6) / U02                                                                                 | API planned / external client acceptance                                       |
| §3 Manage gym subscriptions and billing — SuperAdmin only                                                                                                   | 2                                                  | [P2-A2](#p2-a2)/[A5](#p2-a5)/[U2](#p2-u2)                                                                                                            | D04 approved. P2 pending                                                                  |
| §3 facilities and branding, SuperAdmin creates siblings, owner manages assigned gyms only                                                                   | 1, 3                                               | [P3-A2](#p3-a2)/[U1](#p3-u1)–[U3](#p3-u3)                                                                                                            | U04/U10 approved / D03 for facility fields and selection                       |
| §3 Gym financial reports/P&L — owner only / SuperAdmin global SaaS only                                                                                     | 22, 26                                             | [P22-A2](#p22-a2)/[U3](#p22-u3), [P26-A2](#p26-a2)/[U1](#p26-u1)                                                                                     | Needs D20/D24                                                                  |
| §3 Staff and trainer commissions — owner only                                                                                                               | 4, 21                                              | [P4-A2](#p4-a2), [P21-A2](#p21-a2)                                                                                                                   | Planned / D05/D19                                                              |
| §3 POS and shifts, owner full gym, desk own shift, open shift for every reception collection                                                                | 4a, 5, 11, 13, 20 and 24 when taking desk payments | [P4a-A2](#p4a-a2)/[U1](#p4a-u1), [P5-U5](#p5-u5), [P11-A2](#p11-a2), [P13-U1](#p13-u1), [P20-U2](#p20-u2), [P24-A1](#p24-a1)                         | U11 confirmed / D18 for tender and correction policies                         |
| §3 Scan entry/exit — owner and desk / issue QR — trainee only                                                                                               | 7, 9                                               | [P7-A1](#p7-a1)/[U1](#p7-u1)–[U4](#p7-u4), [P9-U3](#p9-u3)                                                                                           | Planned / D07/D09                                                              |
| §3 Register walk-ins — owner and desk                                                                                                                       | 5                                                  | [P5-U1](#p5-u1)/[U3](#p5-u3)                                                                                                                         | Planned                                                                        |
| §3 Create/host classes — owner or trainer’s own sessions                                                                                                    | 10                                                 | [P10-A2](#p10-a2)/[U2](#p10-u2)                                                                                                                      | Planned                                                                        |
| §3 Build/assign programs — assigned trainer, member view only                                                                                               | 14–15                                              | [P14-A2](#p14-a2)/[U3](#p14-u3), [P15-A1](#p15-a1)/[U3](#p15-u3)                                                                                     | Planned                                                                        |
| §3 Daily/body logging — trainee own, assigned trainer review                                                                                                | 16–17                                              | [P16-A2](#p16-a2)/[U3](#p16-u3), [P17-A2](#p17-a2)/[U2](#p17-u2)                                                                                     | Planned                                                                        |
| §3 Weekly photo upload — member own, assigned trainer review                                                                                                | 18                                                 | [P18-A1](#p18-a1)/[A2](#p18-a2)/[U3](#p18-u3)                                                                                                        | Planned / D16                                                                  |
| §3 Live crowdedness — owner, desk, trainer, member / excludes SuperAdmin                                                                                    | 8                                                  | [P8-U1](#p8-u1), [G2](#g2)                                                                                                                           | Planned                                                                        |
| §3 Book/cancel class seats — member only                                                                                                                    | 11–13                                              | [P11-U4](#p11-u4), [P13-U3](#p13-u3)                                                                                                                 | Planned                                                                        |
| §4.1 sequence and rule 1; §6.2 GET /attendance/qr-code; §9.4 signed 30s QR and stale screenshot tone                                                        | 7, 9                                               | [P7-A1](#p7-a1)/[U1](#p7-u1)/[U3](#p7-u3), [P9-A1](#p9-a1)                                                                                           | Needs D07/D09                                                                  |
| §4.1.2 / §5 USB HID wedge focused field, tablet/mobile camera, POST /api/v1/attendance/scan                                                                 | 7                                                  | [P7-A2](#p7-a2)/[U1](#p7-u1), [F6](#f6)                                                                                                              | Planned / hardware UAT                                                         |
| §4.1 sequence validated gym/status/expiry/freeze, 200 green tone/photo or goodbye, 403 on expired/frozen                                                    | 5, 7                                               | [P5-A1](#p5-a1), [P7-U1](#p7-u1)/[U3](#p7-u3)                                                                                                        | Planned / D06                                                                  |
| §4.1.3 atomic increment/decrement and permanent events; §9.2 scheduled 15 min/120 min configurable fallback                                                 | 7–8                                                | [P7-A2](#p7-a2), [P8-A2](#p8-a2)/[U3](#p8-u3)                                                                                                        | Planned                                                                        |
| §4.1.3 screen view/pull only, zero background traffic/idle battery drain, no sockets, hot read latency/no DB strain, 60s TTL                                | 8                                                  | [P8-A2](#p8-a2)/[U2](#p8-u2), [F5](#f5)/[F6](#f6)                                                                                                    | Needs D08 benchmark / mobile external                                          |
| §4.1.4 / §9.5 over-capacity admission and display / all four thresholds/colors/messages                                                                     | 7–8                                                | [P7-U2](#p7-u2), [P8-A1](#p8-a1)/[U1](#p8-u1)/[U2](#p8-u2)                                                                                           | Planned / D08 fractional boundaries                                            |
| §4.1.4 four weeks of hourly averages, dynamic Flutter gauge and bars beyond 100%                                                                            | 8                                                  | [P8-A1](#p8-a1)/[U2](#p8-u2), [F6](#f6)                                                                                                              | Planned / mobile external                                                      |
| §4.2.1 free/included/paid, host, title, category, room/zone, times and seat capacity                                                                        | 10                                                 | [P10-A1](#p10-a1)/[U1](#p10-u1)/[U2](#p10-u2)                                                                                                        | Planned / D10                                                                  |
| §4.2.2–3 / §9.3 hard cap, last seat concurrency, loser 409, Sold Out / Full                                                                                 | 11–13                                              | [P11-A1](#p11-a1)/[U2](#p11-u2), [P12-A1](#p12-a1), [P13-A1](#p13-a1)/[A2](#p13-a2)                                                                  | Planned                                                                        |
| §4.2.3 two-hour cancellation, immediate reopening, first come, no automated waitlist/pre-auth                                                               | 11–13                                              | [P11-A2](#p11-a2)/[U3](#p11-u3), [P12-U3](#p12-u3), [P13-A1](#p13-a1)/[A2](#p13-a2)                                                                  | Planned / D10/D11                                                              |
| §4.2.4 entitlement immediate / one wallet credit deducted                                                                                                   | 5, 11                                              | [P11-A1](#p11-a1)/[A2](#p11-a2)/[U1](#p11-u1)                                                                                                        | Entitlement planned / credit lifecycle needs D11                               |
| §4.2.4 in-app card confirmation / pay-at-desk tentative until 30 min before class                                                                           | 4a, 12–13                                          | [P12-U1](#p12-u1)/[U2](#p12-u2), [P13-U1](#p13-u1)/[U2](#p13-u2)                                                                                     | Needs D11/D12                                                                  |
| §4.3.1 / §4.3.2 reference blueprints, no workout-set or meal diaries / workout splits, library metadata, targets, demos and cues                            | 14–15                                              | [P14-A1](#p14-a1)/[A2](#p14-a2)/[U1](#p14-u1)/[U2](#p14-u2), [P15-U2](#p15-u2)                                                                       | Planned / library scope D13                                                    |
| §4.3.2 calories, protein/carbs/fat in grams, meals, hydration / personal/gym templates, one-click personalized assignment of either program                 | 14–15                                              | [P14-U1](#p14-u1), [P15-A1](#p15-a1)/[U1](#p15-u1)/[U2](#p15-u2)                                                                                     | Planned / D13                                                                  |
| §4.3.3 end-of-day 30s questionnaire, trained/rating 1–10, calories, three adherence statuses, optional sleep/water and note                                 | 16                                                 | [P16-A1](#p16-a1)/[U1](#p16-u1)/[U2](#p16-u2)                                                                                                        | Planned / mobile UX external                                                   |
| §4.3.3 / §5 optional evening push, FCM to mobile devices                                                                                                    | 19                                                 | [P19-A1](#p19-a1)/[A2](#p19-a2)/[U1](#p19-u1)/[U2](#p19-u2)                                                                                          | Needs D17 and device UAT                                                       |
| §4.3.4 kg/lbs, seven-day moving average, periodic chest/waist/hips/arms/thighs                                                                              | 17                                                 | [P17-A1](#p17-a1)/[A2](#p17-a2)/[U1](#p17-u1)                                                                                                        | Planned / D15                                                                  |
| §4.3.4 / §9.6 front/side/back, weekly or biweekly, WebP ≤1080p and ≤5 MB/file, presigned private S3 and DB rate limit                                       | 18                                                 | [P18-A1](#p18-a1)/[A2](#p18-a2)/[U1](#p18-u1)/[U2](#p18-u2)                                                                                          | Needs D16 / external compression                                               |
| §4.3.4 trainer dashboard/calendar green/yellow/red and check-in history / weekly feedback/adjustments                                                       | 16                                                 | [P16-A2](#p16-a2)/[U3](#p16-u3)                                                                                                                      | Planned / D14                                                                  |
| §4.3.4 interactive weight/calories/consistency chart / side-by-side photos over 30/60/90 days                                                               | 17–18                                              | [P17-U2](#p17-u2), [P18-U3](#p18-u3), [F6](#f6)                                                                                                      | Planned / external rendering                                                   |
| §4.4.1 plan duration, unlimited/restricted visits and freeze policy                                                                                         | 5, 7                                               | [P5-A1](#p5-a1)/[U1](#p5-u1)/[U2](#p5-u2), [P7-U3](#p7-u3)                                                                                           | Planned / D06                                                                  |
| §4.4.2 opening float, cash sales (membership/PT/drinks/supplements), payouts, counted cash/card totals/variance report                                      | 4a, 20                                             | [P4a-U1](#p4a-u1), [P20-A1](#p20-a1)/[A2](#p20-a2)/[U1](#p20-u1)                                                                                     | Planned / D18                                                                  |
| §4.4.3 fixed pay plus per-session commission and PT split                                                                                                   | 21                                                 | [P21-A1](#p21-a1)/[U1](#p21-u1)/[U2](#p21-u2)                                                                                                        | Needs D19                                                                      |
| §4.5.1 Starter 150/3/1, Growth 500/10/1, Enterprise unlimited members/trainers and branches                                                                 | 2–6                                                | [P2-A4](#p2-a4)/[U1](#p2-u1)/[U5](#p2-u5), [P3-U2](#p3-u2), [P4-U2](#p4-u2), [P5-A2](#p5-a2)                                                                                   | D04 approved. D03 applies to facility workflows                                                              |
| §4.5.2 automatic signup trial 14 days, payment failure lock/grace notifications                                                                             | 1–2                                                | [P1-A1](#p1-a1)/[A2](#p1-a2)/[A4](#p1-a4)/[U1](#p1-u1)/[U2](#p1-u2)/[U5](#p1-u5), [P2-A1](#p2-a1)/[A6](#p2-a6)/[U3](#p2-u3)/[U4](#p2-u4)                                       | P1 accepted. D04 approved for P2                        |
| §6 preamble Accept JSON/bearer; §6.1 POST auth/login email/phone password/OTP, POST auth/register via gym_code, GET auth/me membership and assigned trainer | 3, 6                                               | [P3-U4](#p3-u4), [P6-A1](#p6-a1)/[A2](#p6-a2)/[U1](#p6-u1)–[U3](#p6-u3)                                                                              | JWT approved / bootstrap and OTP details D05                                   |
| §6.1 POST auth/fcm-token                                                                                                                                    | 19                                                 | [P19-A1](#p19-a1)/[U1](#p19-u1)/[U3](#p19-u3)                                                                                                        | Planned                                                                        |
| §6.2 GET occupancy/current and sample fields including last_updated_seconds_ago/cache_ttl_seconds/historical_hourly_peak / GET attendance/qr-code           | 7–8                                                | [P7-A1](#p7-a1), [P8-A1](#p8-a1)/[A2](#p8-a2), [G4](#g4)                                                                                             | Needs envelope decision D26                                                    |
| §6.3 GET sessions and sessions/{id} / date/trainer/category filters, bio, seats and sold-out state                                                          | 10–11                                              | [P10-A1](#p10-a1)/[U1](#p10-u1), [P11-U2](#p11-u2)                                                                                                   | Planned                                                                        |
| §6.3 POST sessions/{id}/book and /cancel / included/credit/online and §4.2 desk hold                                                                        | 4a, 11–13                                          | [P11-A1](#p11-a1)/[A2](#p11-a2), [P12-A1](#p12-a1), [P13-A1](#p13-a1)                                                                                | Planned / desk extension D12                                                   |
| §6.4 GET trainee/workout-plan, GET trainee/diet-plan                                                                                                        | 14–15                                              | [P14-A2](#p14-a2), [P15-A1](#p15-a1), [G4](#g4)                                                                                                      | Planned                                                                        |
| §6.4 POST trainee/daily-checkin and GET trainee/daily-checkins by month/year                                                                                | 16                                                 | [P16-A1](#p16-a1)/[A2](#p16-a2)                                                                                                                      | Planned                                                                        |
| §6.4 POST trainee/body-metric and POST trainee/progress-photos (multipart named poses)                                                                      | 17–18                                              | [P17-A2](#p17-a2), [P18-A1](#p18-a1)                                                                                                                 | Photo transport needs D16                                                      |
| §6.4 GET trainer/trainees/{id}/accountability incl calendar, trends, photo gallery, history                                                                 | 16–18                                              | [P16-A2](#p16-a2), [P17-A2](#p17-a2), [P18-A2](#p18-a2)                                                                                              | Planned incrementally                                                          |
| §7 gyms own users/plans/sessions/exercises/foods / users have profiles, attendance, bookings, workout/diet assignments, shifts                              | 1, 4a, 5, 7, 10–11, 14–15, 20                      | [P1-A2](#p1-a2), [P5-A1](#p5-a1), [P7-A1](#p7-a1), [P11-A1](#p11-a1), [P14-A1](#p14-a1), [P15-A1](#p15-a1), [P20-A2](#p20-a2)                        | Planned / library ownership D13                                                |
| §7 sessions contain bookings, plans and profiles link to subscriptions, profiles own daily check-ins, body metrics and photo sets                           | 5, 11, 16–18                                       | [P5-A1](#p5-a1), [P11-A1](#p11-a1), [P16-A2](#p16-a2), [P17-A2](#p17-a2), [P18-A2](#p18-a2)                                                          | Planned                                                                        |
| §7 workout days/exercises/master references, diet meals/items/food references                                                                               | 14–15                                              | [P14-A1](#p14-a1)/[A2](#p14-a2), [P15-A1](#p15-a1)                                                                                                   | Planned                                                                        |
| §8 MVP items 1–4 tenant isolation, roles/portals, member profiles, dynamic QR and dual scanners                                                             | 1, 3–7                                             | [P1-A2](#p1-a2), [P4-A2](#p4-a2), [P5-A1](#p5-a1), [P7-U1](#p7-u1)                                                                                   | Planned / PRD ticks unverified                                                 |
| §8 MVP items 5–7 on-demand meter/auto exit, public/paid scheduling, plans/questionnaire/body progress                                                       | 8–18                                               | [P8-A2](#p8-a2), [P11-A1](#p11-a1), [P12-A1](#p12-a1), [P13-A1](#p13-a1), [P15-A1](#p15-a1), [P16-A2](#p16-a2), [P17-A2](#p17-a2), [P18-A1](#p18-a1) | Planned                                                                        |
| §8 MVP item 8 full Swagger/Scramble API documentation for Flutter developer                                                                                 | Every API slice 6–19, 23–25 as applicable          | [G4](#g4) for each slice, [F7](#f7) full export                                                                                                      | Planned                                                                        |
| §8 enhanced items 1–2 POS shift reports and trainer payroll automation                                                                                      | 4a, 20–21                                          | [P4a-U1](#p4a-u1), [P20-U1](#p20-u1), [P21-U1](#p21-u1)                                                                                              | Planned                                                                        |
| §8 enhanced item 3 physical turnstile HTTP relay                                                                                                            | 23                                                 | [P23-A1](#p23-a1)/[A2](#p23-a2)/[U1](#p23-u1)–[U3](#p23-u3)                                                                                          | Needs D21                                                                      |
| §8 enhanced item 4 Flutter supplement/merchandise store                                                                                                     | 24                                                 | [P24-A1](#p24-a1)/[A2](#p24-a2)/[U1](#p24-u1)–[U3](#p24-u3)                                                                                          | Needs D22 / client external                                                    |
| §8 enhanced item 5 WhatsApp automated reminders via Twilio/local gateway                                                                                    | 25                                                 | [P25-A1](#p25-a1)/[A2](#p25-a2)/[U1](#p25-u1)–[U3](#p25-u3)                                                                                          | Needs D23                                                                      |
| §9.1 desk disconnect, local timestamp queue and automatic reconnect replay                                                                                  | 9                                                  | [P9-A1](#p9-a1)/[A2](#p9-a2)/[U1](#p9-u1)–[U3](#p9-u3)                                                                                               | Needs D09                                                                      |

## Final project verification

Run these checks after the relevant phase checks. Record actual outcomes and outstanding items in shared memory.

- [ ] <a id="f1"></a>**F1 — Scope.** Reconcile matrix rows to PRD §§1–9, approved changes and actual behavior. Verify U12 private object-storage capability at P18. Identify remaining feature, milestone or external evidence by owner under D27.
- [ ] <a id="f2"></a>**F2 — Integrated journeys.** Trace private bootstrap → single-use owner invitation → chosen-tier 336-hour trial → approved conversion/failure/recovery. Test SuperAdmin sibling creation, assigned-owner access, gym code → walk-in/mobile identity and recovery → membership → entry/exit/outage → meter/history. Include a real scheduled auto-exit and over-capacity entry.
- [ ] <a id="f3"></a>**F3 — Integrated journeys continued.** Publish and book classes through all four payment paths including last seat, hold expiry and cancellation. Follow trainer assignment → personalized workout/diet → reflection → measurements/photos → weekly coaching/reminder. Trace receipts through drawer close, payroll, gym P&L and platform-only reporting. Verify store fulfillment, WhatsApp and turnstile against their approved specifications. For every reception collection trace one open-shift receipt and show refusal with no open shift. Include a last-seat race across methods, a host change and the approved settlement/refund outcomes.
- [ ] <a id="f4"></a>**F4 — Security and data integrity.** Exercise all 14 rows and five role columns of §3 across two gyms and relevant branches. Include guests, revoked tokens/sessions, unassigned trainers, foreign IDs/asset URLs, operator/device/provider authenticity, offline replay and cross-tenant jobs. Rehearse migrations on representative disposable data, verify rollback, financial reconciliation, member/seat quotas and duplicate delivery recovery.
- [ ] <a id="f5"></a>**F5 — Regression and operations.** Run the full Pest suite, formatter on changed PHP and asset build. Verify auth/verification/reset, localizations, health, Pulse and correlation. Run integration checks with the selected database, Redis cache and Redis queues, worker/scheduler, storage and sandbox providers. Record load conditions, hot-read latency/DB calls, cache expiry/rebuild, queue delays and reconciliation after failure against approved targets. Report complete protected-request and Redis measurements separately against D08.
- [ ] <a id="f6"></a>**F6 — Real interfaces.** Manually exercise all delivered Blade portals with correct roles, USB wedge, tablet camera, offline/resync, actual relay where approved, real FCM test devices and WhatsApp test recipient. Collect external Flutter iOS/Android evidence for on-demand requests/idle behavior, unclamped charts, QR rotation, 30-second reflection, native camera/compression, push, shopping and 60fps target under the agreed conditions. Mark unavailable hardware/device evidence pending.
- [ ] <a id="f7"></a>**F7 — API and documentation.** Inspect the complete Scramble export and reconcile every §6 method/path, field, headers, auth, errors and limits with observed behavior. Confirm end-to-end receipt by the Flutter developer, contract version, changes to the ERD relationships, and consistency of PRD interpretations, Rules.md, phase status and memory. Link approved divergences rather than silently modifying the source PRD.
- [ ] <a id="f8"></a>**F8 — Acceptance and release.** Collect named human confirmations for each UAT item. Triage each defect, unresolved business decision, external integration, performance target and pending test with an owner and affected milestone. Report agent completion, human acceptance, external Flutter status and release readiness separately. Record the user's readiness decision against the PRD.

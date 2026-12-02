# GMS implementation memory

Use this file to recover state between sessions. Verify claims against the [PRD](PRD.md), [coding rules](../Rules.md), [phase roadmap](Implementation-Phases.md), actual code and tests. Last planning baseline **2026-12-02**, Git **`96a677b`** on `main`. This baseline records source inspection and explicit user decisions. It contains no business implementation or runtime certification.

## Current project state

- **Current phase:** none in execution. Phase 1 is the first delivery target. Its affected work is **Blocked** pending legacy-account/tenant assignment, first SuperAdmin and invitation-lifecycle details (D03–D05).
- **Completed phases:** none. **Pending:** Phases 2–26 are Not Started. Later feature-specific blockers are listed by phase in the decision register. A decision that affects one workflow need not block unrelated work.
- **Acceptance:** every phase UAT and the release checklist remain unchecked. No external mobile, accounts, hardware, sandbox integration or production environment was verified.
- **Recommended next action:** before implementing P1, show the owner-activation workflow using U03–U05, obtain the remaining invitation and legacy-role rules, and record them here. Inspect the current auth/roles and migrations again. Establish baseline tests when dependencies are available. This planning request does not authorize starting a phase.

### Repository evidence to revisit

| Area | Verified evidence | How the next agent should use it |
|---|---|---|
| Backend and version baseline | `composer.json` requires PHP ^8.3 and Laravel ^13.17. `composer.lock` records Laravel v13.39.0, jwt-auth v2.9.3, Scramble v0.13.52, Pulse v1.11.0, Spatie settings 3.10.0 and Livewire v4.4.10. `composer show --direct` reported no installed dependencies. | Treat versions as locked, not runtime-tested. Livewire is transitive. Confirm installed versions before coding and obtain approval for new direct dependencies. |
| Identity/roles | `routes/api/auth.php`, `config/auth.php`, `app/Models/User.php`, `app/Enums/Auth/UserRole.php`, admin registration controller and seeder. JWT currently carries role / User has no gym association. Admin and user are the only enum values. | Extend existing auth safely. Do not equate starter admins with platform admins. The starter register-admin endpoint is privileged and issues credentials according to its existing contract. It is not trainee signup or gym provisioning. |
| Browser access | `routes/web.php`, `app/Http/Controllers/Web/AuthController.php`, `resources/views/auth/login.blade.php`, `app/Providers/MonitoringServiceProvider.php`. | Reuse session auth, CSRF and role controls. Default post-login destination is Pulse. The Pulse gate allows admins and an explicit local opt-in. No gym/desk/platform management screens were found. |
| Contracts and OTP | `routes/api.php` loads auth and health; `bootstrap/app.php`, API response concern, UserResource, Scramble header extension, locale/tracing middleware and rate limit config are present. `app/Services/Auth/OtpService.php` and its notification handle hashed, purpose-bound email codes for verify/reset. | Preserve named guard/limit behavior and explicit public fields. Add versioned endpoints per slice. Login OTP and phone delivery are new uses. Require approved proof to bind a prior walk-in. |
| Schema / settings | `database/migrations`, `database/settings`, `app/Settings/BusinessSettings.php`, user factory and seeder. Starter infrastructure covers users/role, OTP, jobs/cache, settings and Pulse. Business settings class has no domain properties. | Introduce reversible, tenant-scoped records where first consumed. A global setting cannot be assumed safe for gym-specific business limits. Existing data migration policy is open. |
| Runtime scaffolding | `compose.yml` defines app/web, MySQL 8, Redis 7, worker and scheduler. `routes/console.php` has no business schedules. `.env.example` selects database cache/queue and local files. `config/filesystems.php` defines an S3 disk. | Configure and verify the PRD Redis cache/queue behavior as slices consume it. An S3 configuration entry is not an operational private bucket or an approved upload flow. |
| Testing and clients | `tests/Feature` includes admin registration, web/JWT auth, verification/reset, localization, rate limiting and monitoring. `phpunit.xml` selects SQLite memory, array cache and sync queue. Vite/Tailwind assets exist. No Flutter project or gym business feature files were found. | Start from those tests. Supplement SQLite/fakes for locking, Redis, device, storage and gateway evidence. Flutter is delivered externally under U02. |
| Project rules | `AGENTS.md` and `docs/Rules.md` are present. No `.ai/rules` directory was found at this baseline. | Recheck scoped rules in each future checkout. Do not create architecture layers or change deployment merely because a phase is planned. |

## Phase implementation history

No implementation entries. For each completed **or interrupted** phase, append or update one dated record using the following fields. Never replace pending evidence with a prediction.

- **Identity and status** — phase number, date, agent, commit/branch, agent state, last verified checkpoint and next concrete step.
- **Business behavior** — what a permitted actor can now do through which entry point, limits enforced, failure outcomes and remaining scope.
- **Change map** — significant files/migrations, auth/tenant boundary, integration points, dependencies introduced or changed, and decisions with lasting impact.
- **Verification** — actual commands, environment, results/counts and evidence. Include failure modes, rollback/concurrency results as relevant, known gaps and regression results.
- **Human UAT** — scenario IDs, pending/confirmed/rejected, date and actual human confirmation. Separate backend, Blade, hardware and external Flutter evidence.
- **Handoff** — unresolved issues and owners, safe continuation, next phase connections and contract/export version. Never store tokens, photos, personal records or provider secrets in these notes.

## Architectural and technical decisions

- **U01 — Laravel 13 and JWT. Confirmed by user, 2026-12-02.** Asked whether to retain or change the template stack. User chose “Keep Laravel 13 and JWT.” Use the existing JWT guard for tenant-bound APIs and the web guard for Blade. This preserves the template’s guard behavior and test contracts and changes the technology references in PRD §§2/5/6/8. Affects auth, migration, Flutter contract and every protected endpoint. Evidence: `composer.lock`, `config/auth.php`, `routes/api/auth.php`, `bootstrap/app.php` and `docs/Rules.md`.
- **U02 — Deliver Blade plus APIs here. Flutter is external. Confirmed by user, 2026-12-02.** The user confirmed that this team builds the Blade portals and hands Flutter development to another developer. This repository owns the platform/owner/desk portals, web scanner, REST services and API handoff for trainer/member clients. The external developer implements Flutter on iOS/Android. API verification and device acceptance are separately recorded. Applies to P1–26 and release sign-off.
- **U04 — Enterprise branches are separate gym tenants with shared billing. Confirmed by user, 2026-12-02.** The chosen separation keeps branch operational records scoped to a gym tenant while the organization shares its subscription. Affects P1–5, tenant context, attendance/cache keys, sessions, assigned members, reporting and billing counts. Cross-branch privileges still need explicit rules. No implementing schema exists yet.
- **Roadmap organization — planning choice.** The 26 vertical slices and incremental expansion of `me`, availability and trainer accountability are dependency/verification choices. No specific design for provider SDKs, accounting policies or unapproved business rules follows from that ordering.

## Approved exceptions and pattern deviations

No exception to `docs/Rules.md` or the template's architecture was approved during planning. U01 is an explicitly approved divergence from the **PRD stack wording** and is recorded above. U02 defines delivery ownership. Preserve confirmed decisions until the user explicitly supersedes them. For any new exception record the rule and component, reason, alternative, scope, approving user/date, risks and future obligation. Future agents must preserve the approved deviation and consult the user before refactoring or reversing it.

## User decisions and clarifications

- **U03 — Trial starts when the owner accepts a SuperAdmin invitation. Confirmed by user, 2026-12-02.** This establishes the actor and exact business event starting the PRD’s 14 days. Sending the invite alone does not consume trial time. Use in P1 onboarding, P2 notices and P26 counts.
- **U05 — Apply the tier selected at signup during the trial. Confirmed by user, 2026-12-02.** The user selected “Use the tier chosen at signup.” The accepted registration must carry that tier’s entitlements into member/trainer/location enforcement in P1–5. Avoid assigning Starter or unlimited privileges implicitly.
- U01, U02 and U04 above are also confirmed user decisions. The PRD remains the source for durations, seat limits, role permissions and other explicit behavior. PRD examples (money, splits, schedule times, freeze allowances) do not establish defaults. No answers beyond U01–U05 have been inferred.

## Open decisions requiring user consultation

Each item is a question for the product owner. All are **open for the listed details**. Each entry identifies the affected slices. Resolve only the needed part before proceeding. Record the chosen alternative, reason (or “reason not stated” when appropriate), date, approver and scope here and update the affected plan/UAT. An integration may additionally require a test account or hardware. Approval of a policy and availability of a provider are separate facts.

### D03 — Tenant, facility and legacy data

**Affected phases:** 1, 3–10, 20–26. **Status:** Pending clarification.

U04 establishes separate gym tenants under shared Enterprise billing. Decide how a person authorized at several gym tenants selects one, whether memberships or staff travel, and which owner may create or manage sibling tenants. Specify branding/capacity fields, gym-code issuance and source of opening facility data. Confirm how existing admin/user rows acquire platform or tenant privileges and how the first SuperAdmin is established without promoting all starter admins. Separate tenant IDs must remain meaningful in every data path.

### D04 — Trial, quotas and collections

**Affected phases:** 1–6, 26. **Status:** Pending clarification.

U03/U05 settle the trial trigger and tier. Specify invite delivery, expiry/reissue, duplicate acceptance and timezone for the 14-day end. Define conversion pricing/currency/gateway, payer for shared Enterprise billing, owner-visible status, active-member/trainer counts and downgrade when over cap. Select immediate lock or timed grace, affected roles/operations, notices, recovery and repeat trials. Immediate lock interrupts operations. Grace preserves them while collection is retried. Agree on a testable transition table.

### D05 — Roles and identity

**Affected phases:** 1, 4–7. **Status:** Pending clarification.

Decide legacy-account mapping, invitation and revocation, member/staff uniqueness across gyms, desk/owner/trainer landing scopes and role combinations. Specify login combinations for email/phone and password/OTP, OTP channel/provider, member identity proof/linking and profile-edit permissions. Existing OTPs are for email verification/reset. Confirm that login/register can bootstrap without a bearer token despite §6’s blanket header rule, and which new routes require it. Define tenant binding for JWT and the browser scanner. Avoid sharing credentials between portals and devices.

### D06 — Membership and assignments

**Affected phases:** 3, 5–8, 11. **Status:** Pending clarification.

Who defines plans, assigns trainers, changes profiles/photos and freezes or renews plans? Specify overlapping subscriptions, calendar-month boundaries, freeze allowance and whether expiry moves, activation/payment proof, visit depletion and re-entry, eligibility on exit after expiry/freeze, and counts on reactivation. A profile may exist without an active subscription. Specify no-membership/no-trainer responses and member photo origin/visibility. Example durations are required options. The quoted freeze allowance is illustrative.

### D07 — QR issuance and replay

**Affected phases:** 7, 9, 23. **Status:** Pending clarification.

§4.1 describes device generation and §6.2 server issuance. Choose an authoritative signing flow, device binding and allowed time skew. Define same-window screenshot/replay behavior versus a legitimate fast exit; 30-second expiry alone cannot prevent a live screenshot. Specify scanner/operator credentials, reaction to stale/invalid codes and duplicate keys for retried reads. Recommend a server-issued short-lived payload if the Flutter client can obtain it on demand.

### D08 — Occupancy definitions and measurements

**Affected phases:** 3, 7–9. **Status:** Pending clarification.

Two Redis key spellings occur in §4.1. Select one tenant/branch-scoped key (routine technical choice once scope is known). Agree on hot/cache miss/stale behavior including no-DB reads, measurement of sub-millisecond API vs <2 ms Redis example, percentile, load, network boundary and recovery. Define fractional bands 40–41/75–76, zero capacity, time zones, four-week hourly average (time-weighted headcount or sampled averages), missing hours and freshness. Define automatic-exit event time for history.

### D09 — Offline authority

**Affected phases:** 9, 23. **Status:** Pending clarification.

Choose capture-only versus permitted provisional door access. Define how stale signatures are checked at capture, trusted time/device identity, maximum age, buffering/retention and discard policy. Specify sync conflicts with a second scanner, changed membership, shift/user change or an automatic exit. Capture-only preserves server authority. Provisional access keeps the door operating with reconciliation risk.

### D10 — Session lifecycle

**Affected phases:** 10–13, 21. **Status:** Pending clarification.

Define who may see schedules/bios, how trainers and rooms are identified, edit/cancel/overlap rules after bookings, class eligibility, facility timezone, exact two-hour cutoff and response for a repeat booking. Specify how open screens learn a seat reopened, including freshness target. The ban on background polling/WebSockets concerns occupancy. It does not select a sessions transport.

### D11 — Credits and online payments

**Affected phases:** 5, 10–13, 20–22, 24. **Status:** Pending clarification.

Define included class passes and how credits are earned/bought, expire and are restored. Select gateway, currency/tax, source of truth, seat hold while paying, late callback and customer refund/cancellation rules. Authorize payment flow/tests including last-seat collision. Reserving before payment reduces paid-but-full cases. It temporarily removes a seat. Agree receipt visibility and reporting ownership.

### D12 — Pay at desk

**Affected phases:** 13, 20. **Status:** Pending clarification.

§4.2 requires desk holds but §6.3 lists only included/credit/online. Approve the method value/contract, who confirms it, cash/card evidence and handling of requests at/inside 30 minutes and at the two-hour cancellation cutoff. Determine how MVP payments work before shift reconciliation (e.g. Standalone receipt later attributable to a shift). If an open drawer is mandatory, move P20 ahead of P13 and remove the receipt dependency on P13 before proceeding.

### D13 — Programming content

**Affected phases:** 14–15. **Status:** Pending clarification.

Clarify shared master exercise library vs §7 gym-owned exercises/foods, content source/licensing, who curates it, personal/gym template access and whether assignments are snapshots or receive later edits. Define active or multiple plans per member and reassignment. Confirm diet grams vs percentages ('ratios ... In grams'), permitted units/targets, food item selection and whether hydration is numeric or guidance. Snapshot assignment preserves personal overrides. Linked plans propagate changes.

### D14 — Daily accountability

**Affected phases:** 16–17, 19. **Status:** Pending clarification.

Define local day and week, edit/backfill/multiple submissions, required values, rating on rest days, calorie bounds, note length, partial/completed/missed classification, unassigned days and assignment history visibility. Define who reads trainer feedback and whether a plan adjustment means an annotation or changes the active plan. These choices change calendar colors and compliance totals.

### D15 — Body metric calculations

**Affected phases:** 17. **Status:** Pending clarification.

Approve weight unit conversion/rounding, supported circumference units, plausible ranges, multiple readings in a day, seven-day missing-data denominator, calorie averaging and workout consistency formula. Averages over observations and over calendar days yield different trends. Provide one expected chart for a sparse week.

### D16 — Photo interval and storage contract

**Affected phases:** 18. **Status:** Pending clarification.

§§6.4/9.6 specify a rolling seven-day database limit, §4.3 allows biweekly. Is seven days universal or may a gym choose a stricter interval? Specify pose completeness, replacement/deletion and retry quotas. Choose client-to-storage pre-sign/finalize or server-validated multipart with a secure storage flow. Reconcile §9.6 validation before issuing keys with verifying actual bytes after upload. Confirm exact byte/pixel units, retention, link lifetime, reading permissions and S3 policy/provider.

### D17 — Push reminders

**Affected phases:** 19. **Status:** Pending clarification.

Approve opt-in/out surface, timezone, schedule (8 PM is illustrative), quiet/completed-day handling, multiple devices and delivery target. Provide FCM sandbox access through the proper secret channel and a mobile test contact. Device registration and provider acceptance alone do not prove OS delivery.

### D18 — Cash accounting

**Affected phases:** 13, 20, 22, 24. **Status:** Pending clarification.

Who may open/operate/close another shift, post a payout, correct or reopen a closed shift? Decide permissible concurrent/overnight shifts, rounding/currency, returns and source for card totals including online vs desk and historical receipts. Define how membership/PT/product payments link to the business event. Mixed tenders or reversals affect both the drawer and P&L.

### D19 — Payroll basis

**Affected phases:** 21–22. **Status:** Pending clarification.

Define pay period, fixed salary proration, when a session earns commission, PT attribution, gym/trainer split, cancellations, refunds, rounding and retroactive rate changes. Specify evidence of completed service if required. A booked class and a delivered class can produce different payroll. Identify who can confirm service without granting payroll access.

### D20 — Gym accounts

**Affected phases:** 22, 24, 26. **Status:** Pending clarification.

Define report set, cash vs accrual recognition, income/cost sources (including expenses not captured at POS), dates, branch consolidation, currency, tax, discounts, refunds, salary and variance treatment. Agree on a sample P&L with expected totals before claiming report accuracy.

### D21 — Turnstile

**Affected phases:** 23. **Status:** Pending clarification.

Obtain supported device, webhook direction/spec, trust model, acknowledgement/retry semantics, physical operating constraints, outage/manual operation and authorized configuration role. Device-initiated decisions and server-command relays have different failure behavior. Test on an approved safe setup before onsite acceptance.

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

**Affected phases:** 1, 3, 18 and release. **Status:** Pending clarification.

§2 mentions documents in object storage without a document workflow. Specify document types, owner, readers, retention, entry point and acceptance criteria, or explicitly confirm infrastructure-only scope. Assign a complete business slice or amend an existing one when confirmed. Identify the approved external services. Obtain required permission before changing dependencies or introducing base directories. Verify the target database with the project owner where database-specific behavior matters. Compose MySQL is an available PRD option. That does not establish production deployment.

### D26 — Mobile contract and performance

**Affected phases:** 6–8, 10–19 and release. **Status:** Pending clarification.

§6.2 shows bare top-level occupancy fields, while Rules.md requires a data envelope. Recommend the standard envelope with the listed fields inside data and confirm with the user/client before freezing the contract. Specify the boundary for Flutter’s 60fps target, test device set, mobile UAT owner and delivery/sign-off process. Keep the documentation export aligned with working APIs and each platform’s observed result.

## Known issues, conflicts and technical debt

These are planning findings. No runtime defect or test failure is claimed.

| Finding | Impact and next action |
|---|---|
| §8 MVP checkmarks conflict with the repository baseline. | Treat every gym feature as pending until its slice has implementation, test evidence and separate UAT state. Preserve the PRD as supplied. |
| §2/§5/§6 framework/auth conflict with template. | Resolved by U01. Audit existing app clients and starter tests during migration of roles and tenant binding. Preserve privileged unversioned registration, refresh, logout and Pulse boundaries unless an explicit change is approved. |
| Example v1 occupancy response has no standard envelope. Browser session scanner calls an API route. | Resolve D05/D26 without bypassing role checks, session CSRF or Rules.md resource envelopes. Collaborate with Flutter developer on the documented client contract. |
| Offline local timestamps, 30-second signatures and automatic exits can disagree. | P7/P9 need approved replay/conflict rules. §4.1 also uses two spellings for one occupancy counter. Select one scoped key and recovery model in P7/P8. |
| Desk payment missing from booking methods / included/credits named without policy / photo transport/cadence conflict. | Resolve D11/D12 before desk sales and D16 before uploads. Preserve individual requirement rows and update verified API export. |
| No operational evidence for an S3 policy, FCM, payments, SaaS billing, relay or WhatsApp gateway. | Acquire approved sandbox resources during P2/P12/P18/P19/P23/P25. Do not record successful delivery from configuration alone. |
| No installed Composer dependencies in the planning checkout. | No runtime tests or API exports were run. Establish the suite baseline before coding and verify installed versions and deployment settings. |
| MVP diagram mentions object documents and §8 growth names several features without workflows. | D25 gates any non-photo document scope. D21–D23 require approved acceptance examples before implementation. |
| Device UI and delivered-client performance depend on an external developer. | Keep device UAT pending until evidence is supplied. Do not mark product readiness based on backend-only evidence. |

## Cross-phase dependencies

- **Tenant/organization identity.** P1 establishes a single current gym per tenant operation. P2 bills the shared account. P3 enforces one location on Starter/Growth and separate gym tenants for Enterprise. P4/5 enforce trainer/member limits on every state transition that consumes a slot. P26 must choose whether each global metric counts billing accounts or gym tenants.
- **Who may see whom.** P4’s staff and P5’s member/assignment records drive P6 identity, P7 eligibility and P14–18 assigned-member reads. Recheck assignment/role changes for existing JWTs, cached resources, background work and photo access. Shared billing alone cannot authorize cross-branch access.
- **Attendance.** P7’s permanent event history backs P8’s Redis count, hourly series and automatic checkouts, P9’s replay and P23’s relay. Keep a single event identity across recovery and distinguish a retry from a real exit. A failed relay can require a separate operator outcome.
- **Class money and inventory.** P10 defines the session. P11 owns seat accounting. P12 and P13 add payment-specific confirmation to the same inventory. D12 must establish a viable payment record before P13 can ship ahead of P20. If open-shift settlement is mandatory, revise both dependencies with the user before P13. P20 consumes receipts once, P21 uses qualifying services/PT receipts, P22 uses agreed financial sources and P24 extends them for merchandise.
- **Trainer/mobile reads.** P14 and P15 each deliver a complete assigned reference plan. P16 introduces the real calendar/history endpoint. P17 and P18 add series/gallery to it while preserving existing consumers. P19 depends on identity, consent and reflection state. Export the actual API at each delivery.
- **Integrations and delivery.** P23 needs the attendance decision and offline policy. P24 needs the approved payment/fulfillment route. P25 depends on the event that the user chooses. P26 uses subscription/health sources. Global financial visibility is limited to SaaS. A later report, chart or physical device is never a substitute for the earlier slice’s own working path.

## Handoff notes and maintenance

1. Resume with `docs/Rules.md`, relevant PRD sections, full phase roadmap, this memory and the actual code/tests. Inspect other files whenever scope or behavior is unclear. Check the working tree, current commit, outstanding changes and prior phase evidence before editing.
2. Ask the user when different interpretations change behavior, permissions, financial outcomes, acceptance criteria or business-impacting architecture. Explain options, implications and a recommendation when appropriate. Record the actual answer and update the affected phase, matrix and UAT. An unanswered prompt or a recommended option is not approval.
3. Update this memory **after every phase, before ending an incomplete session, on any significant decision or new blocker, on user approval/clarification, and before a handoff or context switch**. Sync current state and status in the plan, completion evidence and user UAT independently.
4. Keep entries compact and factual. Mark superseded decisions with replacement ID, date and affected state. Investigate disagreements among code, PRD, Rules.md and decisions. Pause the disputed path, keep independent work moving and retain history. Preserve approved pattern exceptions unless explicitly superseded.
5. Next agent should start with D03–D05 details for P1 and existing auth/web/role tests. No code changes, deployment, dependency installation, tests, migrations, feature sign-off or external delivery occurred during this planning task.

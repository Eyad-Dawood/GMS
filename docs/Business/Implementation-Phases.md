# GMS implementation phases

This is the implementation roadmap for PRD v1.0.0. Each numbered phase ends in a usable business workflow with its own persistence, authorization, failure handling and verification. The numbers in §8 of the PRD denote **release groups**. The numbers below denote **implementation slices**. A checked box in the PRD is a scope reference until repository evidence and acceptance support it.

Read the [PRD](PRD.md), [coding rules](../Rules.md) and [implementation memory](Implementation-Memory.md). The memory contains the decision register (D03–D26), confirmed decisions (U-series), dependency notes and the current handoff. References such as §4.1.3 mean rule 3 in PRD §4.1. P7-A1 means the first agent check in Phase 7. P7-U1 is its first human scenario. G and F identify shared implementation gates and final checks.

## Delivery boundary and starting point

- **This repository** delivers the Laravel 13 REST API using JWT, the SuperAdmin, owner and front-desk Blade portals, the browser scanner, jobs and integrations. The user explicitly approved Laravel 13/JWT in place of PRD Laravel 11/Sanctum. Preserve the starter's web session and JWT contracts. Reuse the existing Vite/Tailwind pipeline and the locked Livewire dependency for the specified web stack as appropriate.
- **Another developer** delivers Flutter for iOS and Android. For each mobile story, build the complete server behavior, publish an executable API contract and supply representative inputs, outputs, failures and fixtures. Test it as the intended role through a request client. Track device-only UAT separately, including dynamic QR rendering, native camera, pull-to-refresh, charts, photo compression, 60fps and FCM delivery. Flutter source changes are outside this repository's delivery.
- **Existing** at baseline `96a677b` are admin/user roles, an email/password JWT API under unversioned `/api/auth`, admin-only admin registration, verification/reset email OTP, Blade session login/logout, an explicit user resource, EN/AR errors, limits, tracing, Pulse, health probes, Spatie settings scaffold, Compose MySQL/Redis/worker/scheduler and Pest feature tests. The browser defaults to Pulse after login. Tests exercise the starter contracts. Composer reported no installed dependencies. The existing tests were inspected but not run.
- **Extend** role assignment, portal routing, member identity, tenant-bound auth, ownership, notifications and per-gym settings in their first consuming slice. **Build** the gym/branch boundary, SaaS billing, memberships, attendance, booking, coaching, cash/payroll/reporting and growth integrations. The starter does not define gym-scoped models, a v1 mobile surface or these portals. Inspect the specific evidence and lockfile notes in shared memory.
- Use existing web/API conventions for non-mobile workflows. §6 specifies mobile endpoints, but omits several necessary trainer writes, staff operations and integration callbacks. Implement only those needed to complete an approved workflow. Read API paths in the matrix relative to `/api/v1/` unless shown in full.

- **Onboarding decisions.** The SuperAdmin invites the owner. Acceptance starts the 14-day trial at the tier chosen at signup. Enterprise branches are separate gym tenants under one billing account. Operational access across those tenants still requires explicit rules (U03–U05).

## Starting a phase in a fresh context

1. Read `docs/Rules.md`, then the relevant sections of `docs/Business/PRD.md`.
2. Read this roadmap and `docs/Business/Implementation-Memory.md`, including superseded decisions and unfinished work. Read AGENTS.md and any applicable scoped project rules and skills.
3. Inspect current routes, models, migrations, views, services, configuration, tests, previous implementations and lockfiles. Check exact installed versions before relying on package APIs. Seek additional files whenever summaries or context leave doubt.
4. Confirm the prerequisites in the phase, the availability of real data sources/test integrations, and the approval state of each affected decision. A phase dependency refers to a verified capability. Respect any outstanding human acceptance affecting the next step.
5. If a requirement or architecture choice changes a business outcome, present the specific question, feasible options, trade-offs and a reasoned recommendation. Obtain explicit approval and record the source, rationale, scope and affected phases. Mark only dependent work blocked. Continue independent work. Investigate conflicts among the PRD, code, rules and recorded decisions before proceeding.

## Gates for every implementing agent

These gates apply in addition to the phase-specific agent checks. The phase is the unit of change. Add the UI or incoming API, validation, authorization, business workflow, schema changes and tests together.

- **G1 — Structure.** Read sibling implementations first. Use feature route files, named web routes, CSRF session forms, dedicated transport-specific Form Requests, thin controllers, focused domain services for stateful rules, and Laravel relationships for ownership. Reuse existing primitives, limiters and configuration. Runtime business settings must respect gym scope. New dependencies, base directories and exceptions require the applicable approval.
- **G2 — Permission evidence.** Exercise the allowed and denied cells of the relevant §3 row. Test guest, wrong role, right role in another gym, unassigned trainer/other member or another clerk's shift as applicable. Exercise direct requests as well as navigation. Include tenant-bound jobs, cache keys, exports, related-record IDs, assets and callback contexts wherever the phase uses them.
- **G3 — Persistence and regression.** Add reversible migrations with correct ownership/constraints. Test fresh and populated paths and rollback on disposable data. Preserve SQLite suite compatibility. Commit related business writes atomically. Test retries, concurrency and partial failures where relevant. Demonstrate locking/Redis/queue/S3 behavior in representative integration environments when fakes or SQLite cannot establish it. Record exact commands/results and test data references. Run affected Pest feature tests (`php artisan test --compact` with the relevant paths/filter), adjacent regressions and `vendor/bin/pint --dirty --format agent` after PHP changes.
- **G4 — Contract and client handoff.** Use the Rules.md JSON resource allowlists and envelopes, paginated links/meta where needed, existing token envelope, localized EN/AR messages, request ID, media/language headers, appropriate rate tiers and existing error rendering. For each new/changed API, inspect Scramble's actual exported methods/paths, security, inputs, responses, examples where needed for handoff and referenced schemas against a real call. Preserve health and legacy auth contracts. Give the external developer the verified contract version, error and edge examples and acceptance fixtures.
- **G5 — Completion record.** Update status, verification references and implementation memory before handoff, even if incomplete. Allowed phase statuses are **Not Started**, **In Progress**, **Blocked**, **Completed**. Keep human UAT separately as pending, confirmed or rejected per scenario, with confirmer/date/evidence. Agent verification may complete a slice with human UAT pending. Release acceptance stays open. A failed UAT that reveals a defect reopens the phase. Never check a human box on the user's behalf without their explicit confirmation.

## How to run human acceptance

Use a disposable gym A and gym B with the appropriate role accounts, subscriptions and assignments. Use test money, hardware and recipients for integrations. Each Pn-Un item gives role, setup/action and observable result. For a mobile story, the user can exercise the verified API collection/request examples as that role. The external developer demonstrates the named device behavior for human sign-off. Supply dates, test identities and preloaded history in the handoff without storing credentials here. Where an outcome depends on Dxx, record the approved expected values in memory and refine the UAT before starting that work. Never interpret an unanswered decision as permission.

## Sequence and release checkpoints

P1–6 establish a real gym, roles and membership before admission or paid activity. P7–9 deliver attendance and crowdedness. P10–13 deliver group sessions including the four payment paths. P14–19 complete trainer programs, accountability and the reminder. Evaluate the §8 MVP launch items, API export and all applicable §9 safeguards at that point. Record the release owner's actual decision. P20–25 cover the named growth items and owner finances. P26 completes platform reporting, whose indicators require approved definitions. If the user designates the global dashboard or owner P&L as a launch requirement, include its phase in the launch checkpoint and verify its prerequisites. Owner financials, SaaS billing and the global dashboard are required by §§1/3/4 even where §8 gives no release milestone. Sequence is a planning decision, not a revision to product priority.

## Phase index

1. [Open a gym on a 14-day trial](#p1)
2. [Manage SaaS subscriptions and billing failures](#p2)
3. [Manage facility branding and branches](#p3)
4. [Staff the gym and grant operational access](#p4)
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

Blocked — remaining invitation and legacy-account decisions in D03–D05.

**Objective**

A SuperAdmin invites a gym owner. When the owner accepts and selects a signup tier, the gym starts a 14-day trial and the owner enters its isolated back office.

**Dependencies and Prerequisites**

Existing web session login, enum roles, factories and seeded admin. U03–U05 settle invitation, tenant and trial-tier policy. Resolve remaining D03–D05 migration, invitation lifecycle and session boundaries before dependent work.

**Scope**

First facility, owner link, trial dates, platform and owner Blade landing pages, and the tenant boundary first consumed by these screens. P2 handles billing events and P3 extends facilities.

**PRD Requirements**

§§1.1–1.2, 2 diagram and 2.1, 3 facilities, 4.5.2, 5, 7 GYMS–USERS, 8 MVP items 1–2.

**Implementation Plan**

1. Give the SuperAdmin an invitation workflow. Give the invited owner a validated acceptance and tier-selection form. On successful acceptance provision the gym tenant, billing association, owner role and 14-day trial together. Apply the selected tier’s limits from activation. Show the correct trial end and tier in the portals.
2. Bind tenant context from the authenticated actor. Apply the PRD’s IdentifyTenant / BelongsToGym behavior on tenant reads, writes and related records. Make the platform management path explicitly authorized and narrowly scoped.
3. Adapt browser navigation, named routes, CSRF and role checks. Validate the existing admin/user data transition and Pulse gate against the approved mapping before migrating.

**Business Rules and Edge Cases**

An unaccepted invitation starts no trial. The same acceptance cannot create another trial. Reject untrusted role/gym overrides. A missing tenant cannot fall back to an unrestricted query. Resolve delivery, invalid/expired invites and existing-owner handling before implementation.

**Expected Deliverables**

An owner can return to their own gym after sign-in. A SuperAdmin can locate it through the platform portal.

**Agent Verification Checklist**

- [ ] **P1-A1** Prove only a SuperAdmin can invite, no trial begins on issue, and accepting once creates exactly one linked tenant, owner, billing record and selected-tier trial. Test all three selectable tiers, replay and partial failure.
- [ ] **P1-A2** With two gyms, exercise direct links, changed form IDs, create/update queries and unauthenticated access. Test migration/backfill/rollback on populated starter accounts and regress web login, legacy JWT and Pulse.
- [ ] **P1-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P1-U1** As SuperAdmin, invite an owner. As that owner, accept and select a signup tier. Sign out and back in and see the correct gym, chosen tier and trial ending 14 days from acceptance.
- [ ] **P1-U2** As an invited owner, try incomplete details, an invalid invite and then a repeat of a successful acceptance. See the appropriate error or existing result and a single trial. As an uninvited visitor, try starting a trial and see no access.
- [ ] **P1-U3** As an owner of gym A, open gym B’s copied management link. Access is denied. As SuperAdmin, locate both gyms without seeing their private operational data.
- [ ] **P1-U4** As a different invited owner, choose a different tier. Its trial shows that tier’s PRD limits. A pending invitation alone shows no running trial.

**Definition of Done**

Close agent implementation when the phase record contains an invitation acceptance with its recorded time, tier, trial end and correctly scoped owner session, all P1-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P1-U scenario until the user confirms it.

**Handoff Requirements**

Record role mapping, provisioning actor, trial start calculation, legacy transition, tenant boundary and portal entry points. Update the phase history and acceptance evidence in shared memory.

<a id="p2"></a>

### Phase 2 — Manage SaaS subscriptions and billing failures

**Status**

Not Started

**Objective**

The SuperAdmin can manage a gym’s tier and a gym owner can see the approved outcome of trial expiry or failed payment.

**Dependencies and Prerequisites**

P1. D04 for pricing, trial conversion, cap semantics, downgrade, billing integration, grace/lock and recovery. U03/U05 determine trial origin and initial tier. U04 defines shared Enterprise billing.

**Scope**

Platform billing and subscription state, entitlement limits, owner notices and access enforcement. Consumer features enforce their respective limits as they arrive.

**PRD Requirements**

§§1.2, 3 subscriptions, 4.5.1–2, 5 queues.

**Implementation Plan**

1. Expose a SuperAdmin subscription workflow and owner-facing status. Persist Starter (150 active members/3 trainers/1 location), Growth (500/10/1) and Enterprise (unlimited members/trainers, multiple branches). Trials inherit the signup selection (U05). Enterprise bills separate gym tenants under a shared account (U04).
2. Implement approved trial conversion, billing updates and failure notification/lock workflow with authenticated provider events or the approved billing input. Apply the outcome across portal, API and queued actions as specified.
3. Handle repeated and out-of-order notifications and recovery without double charging, duplicating a notice or reopening the wrong gym.

**Business Rules and Edge Cases**

Only SuperAdmin manages SaaS billing. Owner reads their permitted status. Do not equate tenant billing with a member’s gym membership or invent Enterprise location caps.

**Expected Deliverables**

A gym changes tiers and follows an auditable, repeatable subscription lifecycle.

**Agent Verification Checklist**

- [ ] **P2-A1** Test tier boundaries, trial expiry, failed collection, recovery and invalid/out-of-order events with a controlled clock and provider doubles.
- [ ] **P2-A2** Test disallowed roles and each currently available tenant entry point in the approved billing states. Repeat these checks for new portal and API workflows as they ship.
- [ ] **P2-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P2-U1** As SuperAdmin, change a test gym between all three tiers and confirm its limits. Verify a second gym stays on its original tier.
- [ ] **P2-U2** As an owner, view your subscription status and try to change another gym’s billing. The platform controls are denied.
- [ ] **P2-U3** As an owner with a trial ending or test payment declined, observe the approved notices, access restrictions and restoration after resolution.

**Definition of Done**

Close agent implementation when the phase record contains a billing transition history showing the approved failure and recovery behavior alongside the resulting access, all P2-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P2-U scenario until the user confirms it.

**Handoff Requirements**

Record the approved billing state transitions, limits, event source, notification evidence and downstream entitlement check. Update the phase history and acceptance evidence in shared memory.

<a id="p3"></a>

### Phase 3 — Manage facility branding and branches

**Status**

Not Started

**Objective**

Owners maintain their own facilities and SuperAdmins can manage facilities across gyms within the purchased tier.

**Dependencies and Prerequisites**

P1–2. D03 for gym versus branch ownership, shared members, permissions and occupancy settings.

**Scope**

Blade create/manage facilities, branding, room or zone references where needed, comfort capacity and location limits.

**PRD Requirements**

§§1.2, 2.1, 3 facilities & branding, 4.1.4, 4.2.1, 4.5.1, 7 GYMS.

**Implementation Plan**

1. Provide permitted facility and branding forms and persist validated changes in the correct tenant. Expose the correct name/branding when the portal is reopened.
2. Apply the tier’s location allowance atomically. Each Enterprise branch is a separate gym tenant tied to the same billing account under U04. Provide only the approved facility selection and management rights across those tenants. Capture comfort capacity and the gym-specific checkout threshold.
3. Ensure branch selection constrains later readers and writers, including background work. Carry room/zone scope into the scheduling handoff.

**Business Rules and Edge Cases**

Starter and Growth have one location. Capacity is a comfort denominator. Resolve null/zero capacity and unit of measurement before admitting such values. Shared billing alone grants no data access across branches.

**Expected Deliverables**

Working facility management and tenant-specific capacity settings visible to authorized users.

**Agent Verification Checklist**

- [ ] **P3-A1** Test at-cap and competing branch creation, wrong-gym edits, invalid capacity and independent settings across two facilities. Prove Enterprise gym IDs have separate operational data and one billing relationship.
- [ ] **P3-A2** Verify owner and SuperAdmin read/write permissions and denial for desk, trainer and member.
- [ ] **P3-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P3-U1** As an owner, edit your facility name, branding and comfort capacity. Reopen it and see the saved values. Try invalid capacity and see the approved validation.
- [ ] **P3-U2** As a Starter or Growth owner, try to add a second location and see the limit. As an authorized Enterprise owner, add a branch. Switch between the separate gyms you may manage and verify distinct branding/capacity under the shared subscription.
- [ ] **P3-U3** As SuperAdmin, manage a selected gym’s branding. As front desk, try the same management link and see access denied.

**Definition of Done**

Close agent implementation when the phase record contains two isolated Enterprise facilities sharing one billing account and a rejected second Starter/Growth location, all P3-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P3-U scenario until the user confirms it.

**Handoff Requirements**

Record branch scope, capacity validation, settings isolation and which facility fields are consumed downstream. Update the phase history and acceptance evidence in shared memory.

<a id="p4"></a>

### Phase 4 — Staff the gym and grant operational access

**Status**

Not Started

**Objective**

An owner can add and manage desk staff and trainers, who enter only their assigned responsibilities.

**Dependencies and Prerequisites**

P1–3. D03/D05 for branch scope, invitation, deactivation, credentials and quota counting.

**Scope**

Owner staff management in Blade, staff roles and trainer roster. Member-to-trainer assignment arrives with member profiles in P5.

**PRD Requirements**

§§1.2, 2.1, 3 staff & commissions and role boundaries, 4.5.1, 8 MVP role authentication.

**Implementation Plan**

1. Implement the approved staff onboarding and management workflow, assigning roles server-side and scoping trainers to the appropriate facility.
2. Enforce the tier’s trainer limit on creation, activation or role changes that consume a slot. Provide the desk portal entry point and an authenticated trainer identity for later API workflows.
3. Apply approved revocation to existing access and prevent changing roles through unrelated profile inputs.

**Business Rules and Edge Cases**

Only owner manages their staff. Platform facility authority grants no staff-management privilege. Enforce 3/10/unlimited trainer slots at the approved counting point.

**Expected Deliverables**

Owners can maintain a roster and desk staff can sign in to their own gym.

**Agent Verification Checklist**

- [ ] **P4-A1** Exercise last trainer slot, concurrent adds, role changes and deactivation under each tier.
- [ ] **P4-A2** Test non-owner staff writes, cross-gym staff IDs, returning sessions and attempts to promote oneself.
- [ ] **P4-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P4-U1** As an owner, onboard a desk worker and trainer, then verify each can access their approved entry point and cannot manage staff.
- [ ] **P4-U2** As an owner with 3 Starter or 10 Growth trainers, try to add one more. See the limit. With Enterprise, exceed the Growth count successfully.
- [ ] **P4-U3** As an owner, change a staff member’s approved access and confirm it takes effect. As another gym’s owner or SuperAdmin, try to edit that roster and see denial.

**Definition of Done**

Close agent implementation when the phase record contains an owner-managed roster, an independently usable desk account and a trainer-limit denial, all P4-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P4-U scenario until the user confirms it.

**Handoff Requirements**

Record staff lifecycle, trainer quota transitions, role destinations and access revocation semantics. Update the phase history and acceptance evidence in shared memory.

<a id="p5"></a>

### Phase 5 — Register walk-ins and administer memberships

**Status**

Not Started

**Objective**

An owner or receptionist can identify a walk-in, enroll them in a gym plan and answer membership-status inquiries.

**Dependencies and Prerequisites**

P2–4. D05–D06 for identity linking, enrollment, policy authority, photo, assignments, freeze dates and visit accounting.

**Scope**

Gym plan offering, member profile management, active membership, freeze/expiry and assigned trainer. Desk cash settlement is separately scoped in P20.

**PRD Requirements**

§§1.1–1.2, 3 walk-ins and staff, 4.1 scan inputs, 4.2.4 eligibility, 4.4.1, 4.5.1, 6.1 me, 7 membership relationships, 8 MVP profiles.

**Implementation Plan**

1. Let the authorized plan manager define 1-, 3-, 6- and 12-month offers, unlimited or restricted visits and approved freeze policies. Record class entitlement if provided by the offer.
2. Provide the owner/desk walk-in, profile lookup and membership workflow. Persist the selected plan and dates, approved identification/photo and trainer assignment through the permitted actor. Expose clear status to permitted desk inquiries.
3. Apply active-member tier caps at every transition into the counted population. Coordinate enrollment, renewal, freeze and expiry under approved rules so later checks use one consistent eligibility result.

**Business Rules and Edge Cases**

A 14-day freeze on a three-month plan is an example. Distinguish registration from paid/active membership. One tenant’s trainer cannot be assigned to another tenant’s member.

**Expected Deliverables**

Staff can enroll, locate and manage a real test member through the portal and see correct membership eligibility.

**Agent Verification Checklist**

- [ ] **P5-A1** Test date boundaries, freeze allowance/exhaustion, restricted vs unlimited entitlement, profile ownership/assignment and permission to edit each field.
- [ ] **P5-A2** Test Starter 150/151 and Growth 500/501, Enterprise beyond 500, and two activations for one slot, including alternate entry paths.
- [ ] **P5-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P5-U1** As the authorized plan manager, create each duration and a limited and unlimited plan. As an owner and then as desk staff, register a walk-in and find their profile and correct membership status.
- [ ] **P5-U2** As authorized staff, freeze and resume an eligible membership and try to exceed its allowance. Look up an expired membership and see it distinguished from a frozen one.
- [ ] **P5-U3** As the authorized assignment actor, select a trainer from this gym. Another gym’s trainer is unavailable. As a trainer, try registering a walk-in and see denial.
- [ ] **P5-U4** As staff at the active-member limit, attempt another activation. See the cap for Starter/Growth and successful activation under Enterprise.

**Definition of Done**

Close agent implementation when the phase record contains a walk-in profile with a dated entitlement, a trainer assignment where applicable and independently reproducible status, all P5-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P5-U scenario until the user confirms it.

**Handoff Requirements**

Record plan/visit/freeze rules, entitlement source, profile/photo fields, trainer assignment authority and the relation used by mobile identity. Update the phase history and acceptance evidence in shared memory.

<a id="p6"></a>

### Phase 6 — Join a gym and sign in through the mobile API

**Status**

Not Started

**Objective**

A trainee joins with a gym code and a trainee or trainer can authenticate and retrieve the correct gym context.

**Dependencies and Prerequisites**

P1, P4–5. U01 JWT and U02 Flutter handoff. D05/D06 for phone/OTP, duplicates, account linking and identity disclosure.

**Scope**

Versioned mobile register, login and me endpoints. Extend existing purpose-bound OTP, throttles and resources where applicable. Device registration belongs to P19.

**PRD Requirements**

§§2.1, 3 roles, 5 clients, 6 preamble and 6.1 login/register/me, 8 MVP auth and Swagger.

**Implementation Plan**

1. Accept approved public enrollment by gym_code, validate identity and issue only the intended trainee role. Link a prior walk-in using the approved proof or return the approved duplicate outcome.
2. Support the agreed email/phone plus password or OTP paths for applicable roles. Authenticate protected calls with tenant-bound JWT. Preserve existing email verification, reset, refresh/logout and generic unknown-user protections.
3. Return own profile, active membership status and assigned trainer (including agreed absent values). Export and inspect the v1 JSON contract for the Flutter developer.

**Business Rules and Edge Cases**

Login and self-registration bootstrap identity. PRD’s blanket bearer requirement needs an explicit public/protected contract. A gym code identifies the gym and cannot prove ownership of a walk-in identity.

**Expected Deliverables**

A mobile developer can register, authenticate and read a scoped profile using the documented API.

**Agent Verification Checklist**

- [ ] **P6-A1** Prove valid and invalid gym codes, forged roles, principal binding, duplicate/linking, throttling, wrong-purpose/expired/reused OTP and allowed login identifiers.
- [ ] **P6-A2** Verify old and new token contracts, claims, revocation and empty/assigned me fields with two gyms and both locales.
- [ ] **P6-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P6-U1** As a new trainee, register with the supplied gym code and sign in using each approved method. Read your profile and verify gym, membership status and assigned trainer.
- [ ] **P6-U2** As a prior walk-in, use the approved account-linking process. Verify the same membership remains. Try an invalid code or someone else’s details and see the approved refusal.
- [ ] **P6-U3** As a trainer, sign in and check your own identity. As a signed-out or logged-out user, try the protected profile call and see access denied. Try a used or expired login code and see it rejected.

**Definition of Done**

Close agent implementation when the phase record contains a versioned API exchange from gym-code signup through login and retrieval of the same scoped profile, all P6-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P6-U scenario until the user confirms it.

**Handoff Requirements**

Record mobile contract/version, credential matrix, linking rules, token/session lifecycle and developer handoff evidence. Update the phase history and acceptance evidence in shared memory.

<a id="p7"></a>

### Phase 7 — Admit and check out members with a rotating QR

**Status**

Not Started

**Objective**

A member can present a short-lived code and an authorized desk operator can record entry or exit with either scanner.

**Dependencies and Prerequisites**

P3–6. D06–D07 for visit charge, active-to-ineligible checkout, signing, replay, scanner authentication and photo. Confirm Redis operational settings.

**Scope**

Member QR API, Blade listening field, supported tablet camera, online scan result, durable attendance history and atomic occupancy updates. Offline sync is P9.

**PRD Requirements**

§§1.1–1.2, 3 scan/QR, 4.1 sequence and rules 1–4, 5 hardware, 6.2 QR, 7 ATTENDANCE_LOGS, 8 MVP QR, 9.4–5.

**Implementation Plan**

1. Provide trainee-only GET /api/v1/attendance/qr-code and document 30-second rotation of member_uuid:timestamp:signature under the approved issuance design. Give the mobile developer a timed example without secrets.
2. Wire USB HID keyboard input and camera reads into the Blade scanner. Authenticate the operator at POST /api/v1/attendance/scan under the approved session/API boundary. Check signature, age, gym, membership state, expiry, freeze and visit balance.
3. For a valid first scan persist check-in, adjust restricted visits as approved and increment the gym counter. For a valid subsequent exit persist checkout and decrement. Return 200 with green tone and member photo on admission or goodbye feedback on exit. Return 403 and a reason for expired/frozen access, and signal a stale code audibly.

**Business Rules and Edge Cases**

A paying eligible member can enter at 100/100. Serialize competing changes for a member. A retried request must not flip an entry into an unintended exit. Recover a failed cache update from permanent events.

**Expected Deliverables**

Online QR issuance and both web scanner inputs complete an auditable entry/exit cycle.

**Agent Verification Checklist**

- [ ] **P7-A1** Exercise the 30-second boundary, altered/foreign codes, repeat requests, wrong staff role, exhausted visits and an expiry/freeze during an open visit against approved rules.
- [ ] **P7-A2** Test admission of member 101, simultaneous scans, atomic counter updates and recovery if Redis fails after the database write. Check real wedge and camera input in the browser.
- [ ] **P7-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P7-U1** As a trainee, request a rotating code. As desk staff, scan it with a USB scanner for entry, then scan a valid exit code by camera. See green feedback and the correct photo on entry, then a goodbye on exit.
- [ ] **P7-U2** As an owner, scan an eligible member when occupancy is 100/100. Entry succeeds and occupancy reaches 101. As a trainer, try operating the desk scanner and see denial. As a staff member, try requesting a personal member QR and see denial.
- [ ] **P7-U3** As reception, scan an expired screenshot, a code from another gym, and codes for expired, frozen and visit-exhausted members. See the correct denial and hear the stale-code alert. None adds an entry.
- [ ] **P7-U4** As reception, submit the same captured scan twice after a response delay. See one attendance change. A separate intentional exit follows the approved rescan rule.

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

- [ ] **P8-A1** Test thresholds including 40/41/75/76/100/101 and fractional decisions, timestamps, empty history, hour/day boundaries, branch isolation and graph values above 100%.
- [ ] **P8-A2** Measure cache hits, TTL, DB activity and latency under the agreed load. Race manual exit against the scheduled task and rerun it. Verify the non-default gym threshold.
- [ ] **P8-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P8-U1** As owner, desk, trainer and trainee, view your gym’s meter and refresh it after a scan. See count, capacity, percentage, band, freshness and four-week hourly averages. As SuperAdmin, try the live gym meter and see denial.
- [ ] **P8-U2** As a trainee, compare quiet, moderate, peak and above-capacity sample hours. Verify colors/messages and that values such as 105% fit the gauge and chart. Leave the screen idle and confirm with the client tester that it makes no repeat requests.
- [ ] **P8-U3** As reception, leave a test visit open past the gym’s threshold and the next 15-minute run. Refresh and see one fewer visitor. Manually checking out near that run must not remove two.

**Definition of Done**

Close agent implementation when the phase record contains a timed Redis read, an above-capacity sample, a four-week series and one automatic exit on the scheduler, all P8-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P8-U scenario until the user confirms it.

**Handoff Requirements**

Record aggregation window, scheduled clock, cache key/TTL and rebuild method, measured results and external mobile rendering/idle UAT status. Update the phase history and acceptance evidence in shared memory.

<a id="p9"></a>

### Phase 9 — Reconcile front-desk scans after an outage

**Status**

Not Started

**Objective**

Reception can capture scans during a network interruption and see their reconciliation on reconnection.

**Dependencies and Prerequisites**

P7–8. D09 must settle offline door policy, stale-token evidence, local data and conflicts before enabling offline capture.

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

- [ ] **P9-A1** Test disconnect before/after acknowledgement, partial batch failure, browser reload, expired login, duplicate sync, out-of-order exit and stale captures.
- [ ] **P9-A2** Assert accepted events agree with history, auto-checkout, consumed visits and the recovered Redis count.
- [ ] **P9-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P9-U1** As reception, disconnect a signed-in scanner, capture an entry and exit, reload, then reconnect. See pending status followed automatically by the approved outcome for each event.
- [ ] **P9-U2** As reception, reconnect twice, including after an interrupted sync. The history and occupancy show each accepted action once.
- [ ] **P9-U3** As another gym’s operator on the same device, sign in with the original buffer still pending. You cannot view or apply that gym’s records. As the original operator, review a rejected or stale capture.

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

P3–6. D10 on scheduling authority, overlap, edits, trainer bio, time zone and currency.

**Scope**

Owner portal and trainer authoring API, tenant session persistence, searchable member API. Booking writes start in P11.

**PRD Requirements**

§§1.2, 3 create/host, 4.2.1, 5 Flutter, 6.3 list/detail, 7 GYMS–SESSIONS, 8 MVP scheduling.

**Implementation Plan**

1. Collect title, category, trainer, room/zone, start/end, seat cap and free/included or paid price. Validate within the gym and save through owner Blade or authenticated trainer API.
2. Give owners their own gym’s sessions and trainers control of their own sessions. Apply approved changes to published sessions.
3. Expose GET /api/v1/sessions filtered by date, trainer and category and GET /api/v1/sessions/{id} with remaining seats, trainer bio and full status. Document empty results and errors.

**Business Rules and Edge Cases**

Class capacity is a hard seat limit independent of gym comfort capacity. Enforce valid timing, capacity and trainer/room ownership.

**Expected Deliverables**

Publish a free class and paid class and retrieve both from the member API.

**Agent Verification Checklist**

- [ ] **P10-A1** Test filters separately and together, invalid time range, price/capacity, trainer reassignment and tenant-scoped details.
- [ ] **P10-A2** Exercise owner/own-trainer writes, another trainer, receptionist, member and SuperAdmin denials.
- [ ] **P10-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P10-U1** As owner, publish a paid class. As trainer, publish a free class you host. As a member, filter by date, trainer and category and inspect times, room, price, trainer bio and seats.
- [ ] **P10-U2** As trainer, try editing another trainer’s class. As front desk, try creating one. See denial. As owner, submit invalid times or capacity and see a field error.
- [ ] **P10-U3** As a member in another gym, search for the class and open its copied reference. Its details stay private.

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

P5–6, P10. D10–D11 for eligibility, credit issuance/returns, cancellation boundary and how viewers see availability.

**Scope**

Atomic booking and cancellation, included and one-credit methods, wallet supply under approved rules, sold-out display and availability release.

**PRD Requirements**

§§3 book/cancel, 4.2.2–4, 6.3 book/cancel, 7 SESSION_BOOKINGS, 8 MVP seats, 9.3.

**Implementation Plan**

1. Provide the approved way to issue/read class credits. Verify active entitlement or sufficient wallet balance, then commit one seat and any one-credit deduction together.
2. Expose POST /api/v1/sessions/{id}/book and POST /api/v1/sessions/{id}/cancel. Show confirmation, disable booking at capacity with “Sold Out / Full” and return 409 “Session just sold out” to the losing last-seat claimant.
3. Apply the two-hour cancellation rule and approved credit handling. Make released capacity immediately claimable first-come, first-served. Deliver the agreed availability update mechanism for session viewers.

**Business Rules and Edge Cases**

No automated waitlist or payment pre-authorization for a waitlist. Guard double taps, duplicate bookings, retries, insufficient funds, wrong-gym and other members’ reservations.

**Expected Deliverables**

A member books, sees a real seat/credit change, and releases an eligible seat to the public pool.

**Agent Verification Checklist**

- [ ] **P11-A1** On a lock-capable database race two verified users for seat 30. Assert one booked, one 409, total 30 and no loser debit.
- [ ] **P11-A2** Test both methods, empty wallet, repeated reserve/cancel, before/at/after the cutoff and a new claimant immediately after cancellation.
- [ ] **P11-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P11-U1** As a member with class passes, book an included seat. As another member with one credit, book a credit seat and see the balance drop by one. Try without entitlement or credit and see refusal.
- [ ] **P11-U2** As two members looking at the last seat, claim it together. Only one receives confirmation. The other sees sold out and the booking control becomes unavailable at full capacity.
- [ ] **P11-U3** As a booked member, cancel before the cutoff. Another member can immediately claim the seat. Try at and inside the two-hour boundary and verify the approved result and credit balance.
- [ ] **P11-U4** As a trainer or desk worker, try reserving for yourself. As a member, try canceling someone else’s reservation. Both actions are denied.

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

P10–11. D11 for provider, payment lifecycle, currency, refunds and hold/settlement order. Use a provider sandbox for UAT.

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

- [ ] **P12-A1** Test last-seat payment contention, untrusted callback, amount mismatch, duplicate/out-of-order event and success after expiry.
- [ ] **P12-A2** Reconcile provider sandbox result, one seat, receipt and approved refund. Regression-test included and credit flows.
- [ ] **P12-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P12-U1** As a trainee, pay for a paid class with an accepted test card. Reopen the session and see one confirmed seat and the correct amount.
- [ ] **P12-U2** As a trainee, decline or abandon payment and try again. Check seat, status and charge against the agreed policy. A second member cannot buy an already committed last seat.
- [ ] **P12-U3** As a paid attendee, cancel within and outside the allowed window. Verify the displayed booking result and agreed refund. Another member cannot see your receipt.

**Definition of Done**

Close agent implementation when the phase record contains a correlated gateway test payment and booking plus a failed or late callback reconciled without double sale, all P12-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P12-U scenario until the user confirms it.

**Handoff Requirements**

Record gateway and sandbox verification, states, receipt ownership, settlement timing and refund treatment. Update the phase history and acceptance evidence in shared memory.

<a id="p13"></a>

### Phase 13 — Hold a class seat for payment at reception

**Status**

Not Started

**Objective**

A trainee obtains a tentative seat and the desk can confirm it before the hold expires.

**Dependencies and Prerequisites**

P4, P10–11. D12 on fourth payment method, desk privileges, cutoff and settlement evidence. D11 for any shared cancellation rules.

**Scope**

Mobile request for pay-at-desk, staff confirmation in Blade, expiry/release and a durable receipt usable independently of future drawer reporting.

**PRD Requirements**

§§3 POS vs member-only booking, 4.2.3–4, 6.3 payment-method discrepancy, 8 MVP paid classes.

**Implementation Plan**

1. Document the approved extension to the booking contract and issue a tentative reservation with a deadline 30 minutes before session start. Include active holds in available capacity.
2. Let only approved reception/owner actors confirm payment and turn the hold into one confirmed seat. Preserve the payment reference for the later POS slice.
3. Expire unconfirmed holds, release capacity for immediate booking and show the updated status. Resolve simultaneous confirmation/expiry deterministically.

**Business Rules and Edge Cases**

Desk confirms an existing hold. Seat creation/cancellation as a member remains restricted. Define requests inside the hold window, late payment and the two-hour cancellation interaction before implementation.

**Expected Deliverables**

Members and reception can complete or expire a desk-paid reservation without waiting for full shift reconciliation.

**Agent Verification Checklist**

- [ ] **P13-A1** Test before/at/after 30 minutes, near-start creation, expired hold, same seat race, wrong gym and repeated confirmation.
- [ ] **P13-A2** Match one receipt to one confirmed seat. Verify automatic release does not create a second sale or credit.
- [ ] **P13-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P13-U1** As a member, request pay-at-desk ahead of the deadline and see a tentative seat and expiry. As reception, collect the agreed amount and confirm. The member sees confirmation.
- [ ] **P13-U2** As a member with an unpaid hold, wait until the cutoff. Another member can take the released seat. Try requesting a hold inside 30 minutes and verify the approved response.
- [ ] **P13-U3** As another gym’s receptionist, try confirming the hold. Access is denied. As the original receptionist, repeat a successful confirmation and see only one receipt.

**Definition of Done**

Close agent implementation when the phase record contains a confirmed desk receipt and an independently expired hold whose seat became available, all P13-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P13-U scenario until the user confirms it.

**Handoff Requirements**

Record approved method name and access, deadline treatment, receipt identity and how later shifts recognize prior payments. Update the phase history and acceptance evidence in shared memory.

<a id="p14"></a>

### Phase 14 — Build and assign workout guides

**Status**

Not Started

**Objective**

A trainer assembles an exercise split, personalizes it for an assigned trainee and the trainee can retrieve their current routine.

**Dependencies and Prerequisites**

P4–6. D13 for master versus gym libraries, content ownership, active-plan and template update semantics.

**Scope**

Trainer authoring API, exercise library access/provisioning, split routines, personal/gym templates, assignment and read-only trainee guide.

**PRD Requirements**

§§1.2, 3 build/assign, 4.3.1–2, 6.4 workout-plan, 7 EXERCISES/WORKOUT_PLANS/WORKOUT_DAYS/WORKOUT_EXERCISES, 8 MVP guides.

**Implementation Plan**

1. Provide the approved master/gym library workflow with muscle group, equipment, default sets/reps/rest and video/GIF demos. Author a split with ordered exercises, target defaults, notes and execution cues.
2. Save a program as personal or gym-wide, select it for one-click assignment with personalized adjustments, and persist the current guide for an assigned member.
3. Publish GET /api/v1/trainee/workout-plan and trainer operations with an agreed empty-plan state. The Flutter developer receives split order, prescriptions, media and notes in the export.

**Business Rules and Edge Cases**

Only assigned trainers author for their trainees. Personal template privacy and gym-wide reuse must survive reassignment. No set-by-set weight/rep logging.

**Expected Deliverables**

A trainer’s personalized prescription reaches the correct member as a reference guide.

**Agent Verification Checklist**

- [ ] **P14-A1** Test library scope, private versus gym-wide visibility, assignment isolation, plan replacement and template edit propagation per D13.
- [ ] **P14-A2** Verify ordering, defaults/cues, demos, empty-plan response and denial of member writes or owner coaching access.
- [ ] **P14-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P14-U1** As trainer, create a split using exercises with demos, rest and notes. Save personal and gym templates. Assign a personalized copy to your trainee and check what a second trainer can reuse.
- [ ] **P14-U2** As the assigned trainee, open your guide and verify exercises, targets and cues in order. You can read the routine without entering set-by-set results.
- [ ] **P14-U3** As an unassigned trainer or gym owner, try assigning a plan to this trainee and see denial. As a member without a plan, see the agreed empty result.

**Definition of Done**

Close agent implementation when the phase record contains a personalized split retrieved under the assigned member identity and denied to an unrelated trainer, all P14-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P14-U scenario until the user confirms it.

**Handoff Requirements**

Record library provisioning, template visibility/version behavior, assignment rules and mobile guide example. Update the phase history and acceptance evidence in shared memory.

<a id="p15"></a>

### Phase 15 — Build and assign diet guides

**Status**

Not Started

**Objective**

A trainer gives an assigned trainee a diet guide with daily targets, structured meals and hydration guidance.

**Dependencies and Prerequisites**

P4–6, P14 template/assignment conventions. D13 for food sourcing, grams versus ratios and versioning.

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

- [ ] **P15-A1** Test food/meal relationships, units, invalid targets, private/gym template access, personalization and member read-only access.
- [ ] **P15-A2** Check one assigned trainee’s update does not alter another’s targets contrary to D13. Regress workout reads.
- [ ] **P15-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P15-U1** As trainer, create a guide with calorie ceiling, three macros, meal options and hydration. Save private and gym templates and personalize one for a trainee.
- [ ] **P15-U2** As that trainee, view the diet guide and confirm the agreed units and meal order. No food diary is required. As a member without a diet, check the empty state.
- [ ] **P15-U3** As a different gym’s trainer, try using the gym template or assigning to the trainee. As an owner, try editing the diet. Access is denied.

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

P4–6. D14 for local day, completion badges, edits and feedback visibility. Plans in P14–15 when approved feedback changes a plan.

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

- [ ] **P16-A1** Test both training answers, conditional ratings 1 and 10/out-of-range, all adherence choices, decimals for optional measures, duplicate day and month boundaries.
- [ ] **P16-A2** Exercise all three calendar states with approved data, feedback permissions and assignment changes. Check the exact PRD payload and history filter.
- [ ] **P16-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P16-U1** As trainee, submit a training day with rating, calories, adherence, sleep, water and a note. Submit a rest day without optional wellness values. Find both in their correct month.
- [ ] **P16-U2** As trainee, enter an invalid rating and retry the same day. See the approved validation/edit outcome. Try a quick complete check-in and report whether the 30-second interaction is achievable in Flutter.
- [ ] **P16-U3** As assigned trainer, view completed, partial and missed days and leave weekly encouragement or an adjustment. As the intended recipient, read the result. As an unassigned trainer or owner, try opening the same log and see denial.

**Definition of Done**

Close agent implementation when the phase record contains a member reflection retrieved by month and displayed to the assigned trainer with the approved badge and weekly feedback, all P16-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P16-U scenario until the user confirms it.

**Handoff Requirements**

Record calendar/weekly definitions, consented feedback readers, edit/assignment handling and accountability response extension points. Update the phase history and acceptance evidence in shared memory.

<a id="p17"></a>

### Phase 17 — Track body measurements and compare trends

**Status**

Not Started

**Objective**

A member records weight and circumference and their trainer can compare weight, calories and workout consistency over time.

**Dependencies and Prerequisites**

P5–6, P16. D15 for conversions, missing days, repeated readings and aggregation.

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

- [ ] **P17-A1** Check known seven-day fixtures in kg and lb, fractional values, missing days, period boundaries and repeat submissions.
- [ ] **P17-A2** Verify all five circumference fields round-trip and chart series align with actual check-in dates. Test another member and trainer cannot read/write them.
- [ ] **P17-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P17-U1** As trainee, record weight in both supported units on different days and add all five circumferences periodically. Verify their units and the seven-day trend against supplied example readings.
- [ ] **P17-U2** As assigned trainer, compare weight, calories and workout consistency across the same dates, including gaps. As an unassigned trainer, try the same comparison and see denial.
- [ ] **P17-U3** As trainee, submit an invalid measurement and view a period without readings. See a validation message and the agreed empty trend respectively.

**Definition of Done**

Close agent implementation when the phase record contains a known series of weigh-ins reproduced as a seven-day trend alongside correctly dated check-in aggregates, all P17-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P17-U scenario until the user confirms it.

**Handoff Requirements**

Record units, rounding, date alignment, averaging examples and client chart acceptance. Update the phase history and acceptance evidence in shared memory.

<a id="p18"></a>

### Phase 18 — Share controlled progress photos with a trainer

**Status**

Not Started

**Objective**

A trainee can share a private pose set and their assigned trainer can compare progress over 30, 60 and 90 days.

**Dependencies and Prerequisites**

P5–6, P16. D16 for weekly/biweekly conflict, transport, pose completeness, retention and partial upload outcomes. Private S3-compatible test storage required for integration evidence.

**Scope**

Photo intake, authorized pre-signed storage, durable upload frequency enforcement and accountability gallery. Flutter developer owns client compression and comparison rendering.

**PRD Requirements**

§§2 storage, 3 photos, 4.3.4, 6.4 progress-photos/accountability, 7 PROGRESS_PHOTOS, 8 MVP progress, 9.6.

**Implementation Plan**

1. Document POST /api/v1/trainee/progress-photos with front/side/back and the approved multipart/pre-sign sequence. Validate declared size before issuing scoped, expiring keys and enforce actual content, WebP, ≤1080p and ≤5 MB per file at storage/finalization. Hand off compression-before-upload to Flutter.
2. Persist the set for its member, enforce the approved rolling interval in the database and handle simultaneous requests, failed parts and cleanup without allowing a second committed set.
3. Extend trainer accountability with authorized short-lived access and chronological pairs for 30/60/90-day comparisons. Prevent exposure through copied identifiers, other gyms or publicly readable objects.

**Business Rules and Edge Cases**

§§6.4/9.6 mandate at most one set every seven days; §4.3 also mentions biweekly. Resolve whether a stricter cadence exists. No generic requests-per-minute throttle can enforce the interval.

**Expected Deliverables**

An authorized upload persists privately and yields comparable sets only to authorized viewers.

**Agent Verification Checklist**

- [ ] **P18-A1** Test exact size/resolution/format limits, falsified size, concurrent uploads, interval boundary, partial sets and expired pre-signed links against approved storage behavior.
- [ ] **P18-A2** Test member/assigned trainer versus other members, owner, desk and cross-gym access. Verify comparison order and periods with historical fixtures.
- [ ] **P18-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P18-U1** As trainee, upload a valid front/side/back set, then retry before and at the approved interval. Check which set is accepted. Try an oversized, wrong-format or over-resolution image and see rejection.
- [ ] **P18-U2** As trainee, interrupt one upload and retry. See the approved recovery outcome and quota. With the Flutter developer, confirm client compression occurs before transfer.
- [ ] **P18-U3** As assigned trainer, compare example pairs at 30, 60 and 90 days. As an unrelated user try viewing them, and try an expired photo link. Private images remain inaccessible.

**Definition of Done**

Close agent implementation when the phase record contains a private three-pose set, an enforced repeat-upload denial and an authorized 30/60/90-day comparison, all P18-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P18-U scenario until the user confirms it.

**Handoff Requirements**

Record approved intake handshake, quota policy, failure recovery, object authorization and external compression/viewer evidence. Update the phase history and acceptance evidence in shared memory.

<a id="p19"></a>

### Phase 19 — Deliver an optional end-of-day reminder

**Status**

Not Started

**Objective**

A trainee who opts in can receive a reminder to complete the daily check-in on a registered device.

**Dependencies and Prerequisites**

P6, P16. D17 for consent, timezone, timing, suppression and multi-device behavior. Requires FCM test project and a cooperating mobile developer for delivery UAT.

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

An opted-in test account receives the intended reminder and an opted-out account is excluded.

**Agent Verification Checklist**

- [ ] **P19-A1** Test opt-in/out, local-date boundary, token rotation, logout, invalid and repeated sends with controlled time and a fake provider.
- [ ] **P19-A2** Record provider acceptance separately from actual OS delivery. Exercise test devices with the external developer.
- [ ] **P19-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P19-U1** As a trainee with a test device, enable reminders, register the device and wait for the agreed time. Open the notification and reach the correct daily check-in.
- [ ] **P19-U2** As a trainee, disable reminders or sign out, then have another member use the device. Confirm the former account’s reminders stop. Check already-completed days against the approved rule.
- [ ] **P19-U3** As a signed-out user, try registering a device token and see refusal.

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

P4–5, P12–13 for class receipts. D18 for shift ownership, tender attribution, corrections and cash/card accounting.

**Scope**

Opening float, sales and payouts, counted close, end-of-shift report and owner oversight in Blade.

**PRD Requirements**

§§1.1–1.2, 3 cash drawer & POS, 4.4.2, 7 SHIFT_REGISTERS, 8 enhanced POS.

**Implementation Plan**

1. Let the approved operator open a shift with opening cash, then capture membership sales, PT sessions, drinks/supplements and petty cash with the correct tender and gym.
2. Associate in-scope desk receipts once and keep external card activity distinguishable according to D18. Validate shift ownership and status for every transaction.
3. At close capture counted cash. Show opening float plus cash receipts less payouts (and approved adjustments), expected/actual, discrepancy and separate card totals. Preserve a reproducible closed report for owner and own-shift review.

**Business Rules and Edge Cases**

Front desk has own-shift access. Owner has full gym shift access. Resolve overlapping shifts, refunds, reopening and what a payment with no open shift does before enabling those paths.

**Expected Deliverables**

A human can reconcile a mixed-tender shift against a known drawer count.

**Agent Verification Checklist**

- [ ] **P20-A1** Verify a 100 opening float + 60 cash − 10 payout gives 150 expected. With 145 counted show a shortage of 5 and list a 40 card sale separately.
- [ ] **P20-A2** Test duplicate/late entries and competing close/post, denied foreign shifts, immutability or approved correction history and integration with desk-paid bookings.
- [ ] **P20-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P20-U1** As receptionist, open with 100, record cash sales totaling 60 across membership, PT and products, a 10 payout and a 40 card sale. Close with 145. See expected 150, actual 145, shortage 5 and card 40.
- [ ] **P20-U2** As owner, open another employee’s closeout for your gym. As desk staff, try opening or posting to another employee’s shift and see denial.
- [ ] **P20-U3** As receptionist, repeat close or try posting after close. See the approved closed-shift outcome and check a previously confirmed class payment appears only once where applicable.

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

P4, P10–13, P20. D19 for qualifying service, attendance/completion evidence, rates, splits, period and rounding.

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

- [ ] **P21-A1** Use approved fixture terms and independently recompute all three components, period boundaries, rounding and reversals.
- [ ] **P21-A2** Test rate changes, reruns, cross-gym receipts, denied payroll access for SuperAdmin, desk, trainer and member.
- [ ] **P21-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P21-U1** As owner, set test terms and compare a period containing fixed salary, one qualifying session and a PT receipt to your manual calculation. Inspect each contributing item.
- [ ] **P21-U2** As owner, review a period with no qualifying sessions and a corrected receipt. Reopen the report and verify the approved amount appears once.
- [ ] **P21-U3** As a trainer, receptionist or platform administrator, try opening gym payroll and see denial.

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

P5, P11–13, P20–21. D20 for accounting basis, expense sources, revenue recognition and report definitions. For Enterprise, any consolidated view crosses separate tenant scopes and requires explicit authorization.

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

- [ ] **P22-A1** Reconcile a multi-tender test period against expenses and payroll. Exercise refunds, period edges, empty period, two branches and duplicate payment sources.
- [ ] **P22-A2** Test all non-owner roles and another owner are denied gym-level reports and financial details.
- [ ] **P22-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P22-U1** As owner, choose a period with known sales, expenses and trainer pay, then compare the report with your manual P&L and the drawer report.
- [ ] **P22-U2** As owner, change the period or approved branch filter, including a period with no activity. Only the selected scope appears.
- [ ] **P22-U3** As SuperAdmin, desk, trainer, member and another gym’s owner, attempt to open the gym’s financial report and see denial.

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

P7–9. D21 for provider/protocol, direction, device authentication, offline policy, physical safety and operator behavior.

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

- [ ] **P23-A1** Test valid and rejected scans, device impersonation/foreign gyms, retries, timeouts and duplicate acknowledgements with a test device or simulator.
- [ ] **P23-A2** Reconcile the relay result and attendance history without duplicate entry. Record physical device UAT separately.
- [ ] **P23-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P23-U1** As reception at a configured test gate, scan an eligible and then an expired member. Observe the agreed relay action only for the eligible admission.
- [ ] **P23-U2** As the authorized operator, disconnect the relay, scan and restore connectivity. See the approved failure/fallback feedback without a surprise repeat unlock.
- [ ] **P23-U3** As a second gym’s operator, try using the first gym’s device. It cannot open that gym’s gate.

**Definition of Done**

Close agent implementation when the phase record contains a verified attendance-to-relay exchange and a recorded failure outcome on the agreed test integration, all P23-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P23-U scenario until the user confirms it.

**Handoff Requirements**

Record device protocol/model, approved physical behavior, operator procedures and whether real hardware was accepted. Update the phase history and acceptance evidence in shared memory.

<a id="p24"></a>

### Phase 24 — Buy supplements and merchandise through the store API

**Status**

Not Started

**Objective**

A trainee can complete the approved in-app purchase workflow and the gym can fulfill and account for the order.

**Dependencies and Prerequisites**

P6, P20, P22. P12 if online payments are chosen. D22 must define catalog, sellers, stock, payment and fulfillment before implementation.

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

- [ ] **P24-A1** Test order totals, unavailable stock and competing orders under approved inventory rules, declined/abandoned payment and repeated requests.
- [ ] **P24-A2** Reconcile one fulfilled or refunded order against P20/P22 and test non-purchaser and cross-tenant access.
- [ ] **P24-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P24-U1** As the approved catalog manager, offer a test supplement and merchandise item. As a trainee, find them, place an approved purchase and see price and order status.
- [ ] **P24-U2** As the permitted fulfillment operator, complete the order. As purchaser, verify the new status. As another member, try reading the order and see denial.
- [ ] **P24-U3** As a trainee, attempt an unavailable purchase or failed payment and retry. Verify stock, charge and status against the signed-off policy. As owner, confirm the sale is counted once.

**Definition of Done**

Close agent implementation when the phase record contains a purchase followed through fulfillment and financial reconciliation using the approved store rules, all P24-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P24-U scenario until the user confirms it.

**Handoff Requirements**

Record confirmed store scope, actor rights, order states, settlement/fulfillment terms, mobile handoff and outstanding UAT. Update the phase history and acceptance evidence in shared memory.

<a id="p25"></a>

### Phase 25 — Send approved WhatsApp reminders

**Status**

Not Started

**Objective**

Eligible recipients receive the approved gym reminder through the chosen WhatsApp gateway.

**Dependencies and Prerequisites**

P1, P4–6 and the phase supplying each approved trigger (e.g. P10–13 for classes). D23 for events, sender, provider, permissions, consent and timing.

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

- [ ] **P25-A1** Use controlled time to test trigger, cancellation, opt-out, timing and duplicate events. Verify gateway failure and tenant-specific sender/recipient isolation.
- [ ] **P25-A2** Check the test-number delivery outcome separately from the API provider’s accepted/queued state.
- [ ] **P25-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P25-U1** As an eligible recipient with a test number, opt in and trigger the agreed event. Receive the correct gym’s reminder at the approved time.
- [ ] **P25-U2** As that recipient, opt out before the next send. No reminder arrives. As the permitted operator, inspect the outcome of an invalid number or unavailable gateway.
- [ ] **P25-U3** As another gym’s staff member, try reading or triggering this reminder and see denial.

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

P1–2 and sources required by D24. Existing Pulse, liveness, dependency health and request correlation. Verify approved role mapping.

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

- [ ] **P26-A1** Test multiple gym lifecycle transitions against agreed metrics, empty periods and failure states.
- [ ] **P26-A2** Regress /up, /api/health, request ID, health throttle and viewPulse authorization/local opt-in. Deny other PRD roles the platform dashboard.
- [ ] **P26-A3** Complete G1–G5 for this slice. Record actual tests, applicable migrations, regressions, Rules.md review and acceptance handoff in [shared memory](Implementation-Memory.md).

**User Acceptance Testing Checklist**

- [ ] **P26-U1** As SuperAdmin, open the portal after two test gyms change trial or billing state and verify the global totals against the approved definitions.
- [ ] **P26-U2** As SuperAdmin, inspect health during a controlled test dependency interruption, then after recovery. Gym-level P&L remains unavailable.
- [ ] **P26-U3** As owner, desk, trainer or trainee, open a copied platform metrics/diagnostics link. Privileged platform data is denied.

**Definition of Done**

Close agent implementation when the phase record contains platform totals reconciled against the agreed metric definitions and authorized diagnostic views, all P26-A and G1–G5 evidence passes, and applicable decisions are resolved. Human acceptance remains pending for each P26-U scenario until the user confirms it.

**Handoff Requirements**

Record metric definitions, health signal sources, regression evidence and release-level reconciliation. Update the phase history and acceptance evidence in shared memory.

## PRD coverage matrix

The rows map requirements to implementation and acceptance evidence. “Planned” describes coverage in this roadmap. No row has been verified in running business code. Entries marked “Needs” or “clarification” block only the named behavior pending a decision recorded in memory. External client delivery and human acceptance remain open.

| PRD Requirement | Assigned Phase(s) | Verification Reference | Status |
|---|---|---|---|
| §1.1 Integrated gym operations and §1.2 five stakeholder journeys | 1–26 | Final F2 and F3 / role rows below | Planned |
| §2 / §5 PHP 8.3+, Laravel 11 REST and Blade; §8 MVP 1–2 | 1, 4, 6 | [P1-A2](#p1), [P6-A2](#p6) / U01 | Approved change to Laravel 13 |
| §2 / §5 portal Blade, Livewire/Alpine, Tailwind / SuperAdmin, owner, desk | 1–5, 7–10, 13, 20–26 | [P1-U1](#p1), [P3-U1](#p3), [P7-U1](#p7), [P26-U1](#p26) / F2 | Planned |
| §2.1 single relational DB (PostgreSQL/MySQL), gym_id on every tenant record, global read/write scopes, session/bearer resolver | 1, all tenant slices | [P1-A2](#p1), shared gate G2, F4 | Planned / D03/D05 |
| §2 / §6 / §8 MVP 2 session and Sanctum mobile auth / v1 trainer/trainee API | 1, 6, 10, 14–19 | [P1-A2](#p1), [P6-A1](#p6)/A2 / U01 | Approved change to JWT / D05 |
| §2 / §5 Redis counters/60s and Redis async queues, persistent DB history | 7–9, 18–19, 23, 25 | [P7-A2](#p7), [P8-A2](#p8), [P19-A1](#p19), F5 | Planned |
| §2 S3/object storage for private progress photos and documents | 18 / provisional 3 for other facility documents | [P18-A1](#p18)/A2 / F1, D25 | Photos planned / document workflows need clarification |
| §2 / §5 Flutter iOS and Android, native camera/QR, 60fps | 6–8, 10–19, 24 | [P7-U1](#p7), [P8-U2](#p8), [P18-U2](#p18), F6 / U02 | API planned / external client acceptance |
| §3 Manage gym subscriptions and billing — SuperAdmin only | 2 | [P2-A2](#p2)/U1–U3 | Planned / D04 |
| §3 Create/manage facilities and branding — SuperAdmin all, owner own | 1, 3 | [P3-A2](#p3)/U1–U3 | Planned / D03 |
| §3 Gym financial reports/P&L — owner only / SuperAdmin global SaaS only | 22, 26 | [P22-A2](#p22)/U3, [P26-A2](#p26)/U1 | Needs D20/D24 |
| §3 Staff and trainer commissions — owner only | 4, 21 | [P4-A2](#p4), [P21-A2](#p21) | Planned / D05/D19 |
| §3 POS and shifts — owner full gym, desk own shift | 13, 20 | [P13-U2](#p13)/U3, [P20-A2](#p20)/U2 | Planned / D12/D18 |
| §3 Scan entry/exit — owner and desk / issue QR — trainee only | 7, 9 | [P7-A1](#p7)/U1–U4, [P9-U3](#p9) | Planned / D07/D09 |
| §3 Register walk-ins — owner and desk | 5 | [P5-U1](#p5)/U3 | Planned |
| §3 Create/host classes — owner or trainer’s own sessions | 10 | [P10-A2](#p10)/U2 | Planned |
| §3 Build/assign programs — assigned trainer, member view only | 14–15 | [P14-A2](#p14)/U3, [P15-A1](#p15)/U3 | Planned |
| §3 Daily/body logging — trainee own, assigned trainer review | 16–17 | [P16-A2](#p16)/U3, [P17-A2](#p17)/U2 | Planned |
| §3 Weekly photo upload — member own, assigned trainer review | 18 | [P18-A1](#p18)/A2/U3 | Planned / D16 |
| §3 Live crowdedness — owner, desk, trainer, member / excludes SuperAdmin | 8 | [P8-U1](#p8), G2 | Planned |
| §3 Book/cancel class seats — member only | 11–13 | [P11-U4](#p11), [P13-U3](#p13) | Planned |
| §4.1 sequence and rule 1; §6.2 GET /attendance/qr-code; §9.4 signed 30s QR and stale screenshot tone | 7, 9 | [P7-A1](#p7)/U1/U3, [P9-A1](#p9) | Needs D07/D09 |
| §4.1.2 / §5 USB HID wedge focused field, tablet/mobile camera, POST /api/v1/attendance/scan | 7 | [P7-A2](#p7)/U1, F6 | Planned / hardware UAT |
| §4.1 sequence validated gym/status/expiry/freeze, 200 green tone/photo or goodbye, 403 on expired/frozen | 5, 7 | [P5-A1](#p5), [P7-U1](#p7)/U3 | Planned / D06 |
| §4.1.3 atomic increment/decrement and permanent events; §9.2 scheduled 15 min/120 min configurable fallback | 7–8 | [P7-A2](#p7), [P8-A2](#p8)/U3 | Planned |
| §4.1.3 screen view/pull only, zero background traffic/idle battery drain, no sockets, hot read latency/no DB strain, 60s TTL | 8 | [P8-A2](#p8)/U2, F5/F6 | Needs D08 benchmark / mobile external |
| §4.1.4 / §9.5 over-capacity admission and display / all four thresholds/colors/messages | 7–8 | [P7-U2](#p7), [P8-A1](#p8)/U1/U2 | Planned / D08 fractional boundaries |
| §4.1.4 four weeks of hourly averages, dynamic Flutter gauge and bars beyond 100% | 8 | [P8-A1](#p8)/U2, F6 | Planned / mobile external |
| §4.2.1 free/included/paid, host, title, category, room/zone, times and seat capacity | 10 | [P10-A1](#p10)/U1/U2 | Planned / D10 |
| §4.2.2–3 / §9.3 hard cap, last seat concurrency, loser 409, Sold Out / Full | 11–13 | [P11-A1](#p11)/U2, [P12-A1](#p12), [P13-A1](#p13) | Planned |
| §4.2.3 two-hour cancellation, immediate reopening, first come, no automated waitlist/pre-auth | 11–13 | [P11-A2](#p11)/U3, [P12-U3](#p12), [P13-A1](#p13) | Planned / D10/D11 |
| §4.2.4 entitlement immediate / one wallet credit deducted | 5, 11 | [P11-A1](#p11)/A2/U1 | Entitlement planned / credit lifecycle needs D11 |
| §4.2.4 in-app card confirmation / pay-at-desk tentative until 30 min before class | 12–13 | [P12-U1](#p12)/U2, [P13-U1](#p13)/U2 | Needs D11/D12 |
| §4.3.1 / §4.3.2 reference blueprints, no workout-set or meal diaries / workout splits, library metadata, targets, demos and cues | 14–15 | [P14-A1](#p14)/A2/U1/U2, [P15-U2](#p15) | Planned / library scope D13 |
| §4.3.2 calories, protein/carbs/fat in grams, meals, hydration / personal/gym templates, one-click personalized assignment of either program | 14–15 | [P14-U1](#p14), [P15-A1](#p15)/U1/U2 | Planned / D13 |
| §4.3.3 end-of-day 30s questionnaire, trained/rating 1–10, calories, three adherence statuses, optional sleep/water and note | 16 | [P16-A1](#p16)/U1/U2 | Planned / mobile UX external |
| §4.3.3 / §5 optional evening push, FCM to mobile devices | 19 | [P19-A1](#p19)/A2/U1/U2 | Needs D17 and device UAT |
| §4.3.4 kg/lbs, seven-day moving average, periodic chest/waist/hips/arms/thighs | 17 | [P17-A1](#p17)/A2/U1 | Planned / D15 |
| §4.3.4 / §9.6 front/side/back, weekly or biweekly, WebP ≤1080p and ≤5 MB/file, presigned private S3 and DB rate limit | 18 | [P18-A1](#p18)/A2/U1/U2 | Needs D16 / external compression |
| §4.3.4 trainer dashboard/calendar green/yellow/red and check-in history / weekly feedback/adjustments | 16 | [P16-A2](#p16)/U3 | Planned / D14 |
| §4.3.4 interactive weight/calories/consistency chart / side-by-side photos over 30/60/90 days | 17–18 | [P17-U2](#p17), [P18-U3](#p18), F6 | Planned / external rendering |
| §4.4.1 plan duration, unlimited/restricted visits and freeze policy | 5, 7 | [P5-A1](#p5)/U1/U2, [P7-U3](#p7) | Planned / D06 |
| §4.4.2 opening float, cash sales (membership/PT/drinks/supplements), payouts, counted cash/card totals/variance report | 20 | [P20-A1](#p20)/A2/U1 | Planned / D18 |
| §4.4.3 fixed pay plus per-session commission and PT split | 21 | [P21-A1](#p21)/U1/U2 | Needs D19 |
| §4.5.1 Starter 150/3/1, Growth 500/10/1, Enterprise unlimited members/trainers and branches | 2–5 | [P2-U1](#p2), [P3-U2](#p3), [P4-U2](#p4), [P5-A2](#p5) | Planned / D03/D04 |
| §4.5.2 automatic signup trial 14 days, payment failure lock/grace notifications | 1–2 | [P1-A1](#p1)/U1, [P2-A1](#p2)/U3 | Planned / D04 |
| §6 preamble Accept JSON/bearer; §6.1 POST auth/login email/phone password/OTP, POST auth/register via gym_code, GET auth/me membership and assigned trainer | 6 | [P6-A1](#p6)/A2/U1–U3 | JWT approved / bootstrap and OTP details D05 |
| §6.1 POST auth/fcm-token | 19 | [P19-A1](#p19)/U1/U3 | Planned |
| §6.2 GET occupancy/current and sample fields including last_updated_seconds_ago/cache_ttl_seconds/historical_hourly_peak / GET attendance/qr-code | 7–8 | [P7-A1](#p7), [P8-A1](#p8)/A2, G4 | Needs envelope decision D26 |
| §6.3 GET sessions and sessions/{id} / date/trainer/category filters, bio, seats and sold-out state | 10–11 | [P10-A1](#p10)/U1, [P11-U2](#p11) | Planned |
| §6.3 POST sessions/{id}/book and /cancel / included/credit/online and §4.2 desk hold | 11–13 | [P11-A1](#p11)/A2, [P12-A1](#p12), [P13-A1](#p13) | Planned / desk extension D12 |
| §6.4 GET trainee/workout-plan, GET trainee/diet-plan | 14–15 | [P14-A2](#p14), [P15-A1](#p15), G4 | Planned |
| §6.4 POST trainee/daily-checkin and GET trainee/daily-checkins by month/year | 16 | [P16-A1](#p16)/A2 | Planned |
| §6.4 POST trainee/body-metric and POST trainee/progress-photos (multipart named poses) | 17–18 | [P17-A2](#p17), [P18-A1](#p18) | Photo transport needs D16 |
| §6.4 GET trainer/trainees/{id}/accountability incl calendar, trends, photo gallery, history | 16–18 | [P16-A2](#p16), [P17-A2](#p17), [P18-A2](#p18) | Planned incrementally |
| §7 gyms own users/plans/sessions/exercises/foods / users have profiles, attendance, bookings, workout/diet assignments, shifts | 1, 5, 7, 10–11, 14–15, 20 | [P1-A2](#p1), [P5-A1](#p5), [P7-A1](#p7), [P11-A1](#p11), [P14-A1](#p14), [P15-A1](#p15), [P20-A2](#p20) | Planned / library ownership D13 |
| §7 sessions contain bookings, plans and profiles link to subscriptions, profiles own daily check-ins, body metrics and photo sets | 5, 11, 16–18 | [P5-A1](#p5), [P11-A1](#p11), [P16-A2](#p16), [P17-A2](#p17), [P18-A2](#p18) | Planned |
| §7 workout days/exercises/master references, diet meals/items/food references | 14–15 | [P14-A1](#p14)/A2, [P15-A1](#p15) | Planned |
| §8 MVP items 1–4 tenant isolation, roles/portals, member profiles, dynamic QR and dual scanners | 1, 3–7 | [P1-A2](#p1), [P4-A2](#p4), [P5-A1](#p5), [P7-U1](#p7) | Planned / PRD ticks unverified |
| §8 MVP items 5–7 on-demand meter/auto exit, public/paid scheduling, plans/questionnaire/body progress | 8–18 | [P8-A2](#p8), [P11-A1](#p11), [P12-A1](#p12), [P13-A1](#p13), [P15-A1](#p15), [P16-A2](#p16), [P17-A2](#p17), [P18-A1](#p18) | Planned |
| §8 MVP item 8 full Swagger/Scramble API documentation for Flutter developer | Every API slice 6–19, 23–25 as applicable | G4 for each slice, F7 full export | Planned |
| §8 enhanced items 1–2 POS shift reports and trainer payroll automation | 20–21 | [P20-U1](#p20), [P21-U1](#p21) | Planned |
| §8 enhanced item 3 physical turnstile HTTP relay | 23 | [P23-A1](#p23)/A2/U1–U3 | Needs D21 |
| §8 enhanced item 4 Flutter supplement/merchandise store | 24 | [P24-A1](#p24)/A2/U1–U3 | Needs D22 / client external |
| §8 enhanced item 5 WhatsApp automated reminders via Twilio/local gateway | 25 | [P25-A1](#p25)/A2/U1–U3 | Needs D23 |
| §9.1 desk disconnect, local timestamp queue and automatic reconnect replay | 9 | [P9-A1](#p9)/A2/U1–U3 | Needs D09 |

## Final project verification

Run these checks after the relevant phase checks. Record actual outcomes and outstanding items in shared memory.

- [ ] **F1 — Scope.** Reconcile every matrix row against PRD §§1–9, approved changes and the current routes/data model. Expand D25 into an approved document workflow or obtain confirmation of infrastructure-only scope. Identify every remaining unimplemented, blocked or externally owned requirement.
- [ ] **F2 — Integrated journeys.** Walk through SuperAdmin invitation → owner acceptance with chosen tier → 14-day trial → paid tier/failure/recovery → facility/branch → staff → walk-in/self-registration → active/frozen/expired membership → entry/exit/outage → meter/history. Verify a capacity overflow and auto-checkout using real scheduled execution.
- [ ] **F3 — Integrated journeys continued.** Publish and book classes through all four payment paths including last seat, hold expiry and cancellation. Follow trainer assignment → personalized workout/diet → reflection → measurements/photos → weekly coaching/reminder. Trace receipts through drawer close, payroll, gym P&L and platform-only reporting. Verify store fulfillment, WhatsApp and turnstile against their approved specifications.
- [ ] **F4 — Security and data integrity.** Exercise all 14 rows and five role columns of §3 across two gyms and relevant branches. Include guests, revoked tokens/sessions, unassigned trainers, foreign IDs/asset URLs, operator/device/provider authenticity, offline replay and cross-tenant jobs. Rehearse migrations on representative disposable data, verify rollback, financial reconciliation, member/seat quotas and duplicate delivery recovery.
- [ ] **F5 — Regression and operations.** Run the full Pest suite, formatter on changed PHP and asset build. Verify auth/verification/reset, localizations, health, Pulse and correlation. Run integration checks with the selected database, Redis cache and Redis queues, worker/scheduler, storage and sandbox providers. Record load conditions, hot-read latency/DB calls, cache expiry/rebuild, queue delays and reconciliation after failure against approved targets.
- [ ] **F6 — Real interfaces.** Manually exercise all delivered Blade portals with correct roles, USB wedge, tablet camera, offline/resync, actual relay where approved, real FCM test devices and WhatsApp test recipient. Collect external Flutter iOS/Android evidence for on-demand requests/idle behavior, unclamped charts, QR rotation, 30-second reflection, native camera/compression, push, shopping and 60fps target under the agreed conditions. Mark unavailable hardware/device evidence pending.
- [ ] **F7 — API and documentation.** Inspect the complete Scramble export and reconcile every §6 method/path, field, headers, auth, errors and limits with observed behavior. Confirm end-to-end receipt by the Flutter developer, contract version, changes to the ERD relationships, and consistency of PRD interpretations, Rules.md, phase status and memory. Link approved divergences rather than silently modifying the source PRD.
- [ ] **F8 — Acceptance and release.** Collect named human confirmations for each UAT item. Triage each defect, unresolved business decision, external integration, performance target and pending test with an owner and affected milestone. Report agent completion, human acceptance, external Flutter status and release readiness separately. Record the user's readiness decision against the PRD.

# Product Requirements Document (PRD)
## Gym Management System SaaS (GMS)

**Document Version:** 1.0.0  
**Target Architecture:** Multi-Tenant B2B SaaS  
**Backend:** PHP 8.3+ / Laravel 11 (REST API + Blade Admin)  
**Frontend Clients:** Web Portals (Laravel Blade + Livewire/Alpine + Tailwind) & Mobile Apps (Flutter for iOS/Android)  
**Date:** November 2026  

---

## 1. Executive Summary & SaaS Vision

### 1.1 Product Overview
The **Gym Management System (GMS)** is a multi-tenant B2B SaaS platform designed for independent and commercial local gyms. It empowers gym owners to digitize memberships, track real-time occupancy via dynamic QR codes, automate public and paid class bookings, streamline trainer workflows (workout/diet plans and trainee progress), and monitor financials with cash-drawer shift reconciliation.

### 1.2 Target Audience & Stakeholders
1. **SaaS SuperAdmin:** Manages tenant onboarding, subscription tiers, platform metrics, and system health.
2. **Gym Owner (Tenant Admin):** Operates gym finances, memberships, trainer commissions, class schedules, and facility capacity.
3. **Front Desk / Receptionist:** Handles walk-in registrations, POS cash sales, manual inquiries, and check-in/check-out scanning.
4. **Trainer:** Builds customized workout routines and diet plans from a shared library, schedules public/paid group sessions, and monitors trainee metrics.
5. **Trainee / Member:** Checks real-time gym crowdedness, scans their dynamic QR code for entry/exit, reserves class seats, and follows workout/diet plans on their Flutter mobile app.

---

## 2. System Architecture & Multi-Tenancy

```mermaid
flowchart TD
    subgraph Clients["Client Layer"]
        SA_Web["SaaS Admin Portal\n(Laravel Blade)"]
        GO_Web["Gym Owner & Front Desk Portal\n(Laravel Blade + Livewire)"]
        Flutter_App["Trainee & Trainer App\n(Flutter iOS / Android)"]
        Hardware_Scan["Front Desk USB 2D Scanner / Tablet Camera"]
    end

    subgraph API_Gateway["Application Layer (Laravel 11)"]
        Auth_Sanctum["Auth Guard (Sanctum / Sessions)"]
        Tenant_Scope["Tenant Scope Middleware\n(gym_id resolver)"]
        API_Controllers["REST API Controllers\n(v1/trainee, v1/trainer)"]
        Blade_Controllers["Web Controllers\n(Admin, Owner, FrontDesk)"]
    end

    subgraph Data_Layer["Storage & Cache"]
        DB[(PostgreSQL / MySQL\nSingle DB + Tenant Scoping)]
        Redis[(Redis: In-Memory Occupancy Cache\n60s TTL & Job Queues)]
        Storage[(S3 / Object Storage:\nProgress Photos & Documents)]
    end

    Clients --> Auth_Sanctum
    Auth_Sanctum --> Tenant_Scope
    Tenant_Scope --> API_Controllers
    Tenant_Scope --> Blade_Controllers
    API_Controllers --> DB
    Blade_Controllers --> DB
    API_Controllers --> Redis
```

### 2.1 Multi-Tenancy Isolation Model
- **Pattern:** Single Database with Tenant Scoping (`gym_id` on all tenant-specific tables).
- **Enforcement:**
  - A global model trait (`BelongsToGym`) automatically applies Eloquent global scopes (`where gym_id = current_tenant_id`) to every read and write query.
  - Custom middleware (`IdentifyTenant`) resolves tenant context from the authenticated user's session or bearer token.
  - Route isolation: Web portals resolve tenant context via authenticated session, while API requests carry authenticated tenant bindings via Laravel Sanctum tokens.

---

## 3. User Roles & Permissions Matrix

| Capability / Feature | SaaS SuperAdmin | Gym Owner | Front Desk | Trainer | Trainee / Member |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Manage Gym Subscriptions & Billing** | ✅ Full | ❌ | ❌ | ❌ | ❌ |
| **Create / Manage Gym Facilities & Branding** | ✅ Full | ✅ Own Gym | ❌ | ❌ | ❌ |
| **View Gym Financial Reports & P&L** | ❌ (Global SaaS only) | ✅ Own Gym | ❌ | ❌ | ❌ |
| **Manage Staff & Trainer Commissions** | ❌ | ✅ Own Gym | ❌ | ❌ | ❌ |
| **Cash Drawer & POS Shift Management** | ❌ | ✅ Full | ✅ Own Shift | ❌ | ❌ |
| **Scan Trainee In/Out (Dual Scanner/Web)** | ❌ | ✅ | ✅ Primary | ❌ | ❌ |
| **Register Walk-in Members** | ❌ | ✅ | ✅ | ❌ | ❌ |
| **Create & Host Public/Paid Sessions** | ❌ | ✅ | ❌ | ✅ Own Sessions | ❌ |
| **Build & Assign Workout / Diet Plans** | ❌ | ❌ | ❌ | ✅ Assigned Members | ❌ (View Only) |
| **Daily Check-In & Body Metric Logging** | ❌ | ❌ | ❌ | ✅ Review Assigned | ✅ Log Daily |
| **Upload Progress Photos (Rate-Limited)** | ❌ | ❌ | ❌ | ✅ Review Assigned | ✅ Weekly Upload |
| **View Live Crowdedness Meter** | ❌ | ✅ | ✅ | ✅ | ✅ |
| **Book / Cancel Public Class Seats** | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Generate Dynamic Access QR Code** | ❌ | ❌ | ❌ | ❌ | ✅ |

---

## 4. Detailed Feature Specifications

### 4.1 On-Demand QR Check-in & Occupancy Tracking
```mermaid
sequenceDiagram
    autonumber
    actor Trainee as Trainee (Flutter)
    actor Scanner as Front Desk (PC/Tablet)
    participant API as Laravel Backend
    participant Redis as Redis Cache
    participant DB as Database

    Trainee->>Trainee: Opens App (Generates Dynamic QR with TOTP/Token)
    Trainee->>Scanner: Presents QR at Gym Entrance
    Scanner->>API: Scans via USB Barcode Gun / Camera (POST /api/v1/attendance/scan)
    API->>DB: Validate Gym ID, Membership Status, Expiration & Freezes
    alt Active Member & Not Checked In
        API->>DB: Record Check-In Log
        API->>Redis: INCR gym_occupancy:{gym_id} & Update Cache
        API-->>Scanner: 200 OK (Access Granted: Green Tone + Member Photo)
    else Active Member & Already Checked In
        API->>DB: Record Check-Out Log
        API->>Redis: DECR gym_occupancy:{gym_id} & Update Cache
        API-->>Scanner: 200 OK (Goodbye / Check-Out Logged)
    else Expired or Frozen Membership
        API-->>Scanner: 403 Forbidden (Alert: Membership Expired 2 days ago)
    end

    Note over Trainee,Redis: On-Demand Fetch (Zero WebSocket / Background Polling Overhead)
    Trainee->>API: GET /api/v1/occupancy/current (On Screen View or Pull-to-Refresh)
    API->>Redis: Check cached count (gym:{id}:occupancy, 60s TTL)
    Redis-->>API: Instant response (< 2ms)
    API-->>Trainee: 200 OK (e.g. 42/80 'Moderate', last_updated: '25s ago')
```

#### Key Rules & Logic:
1. **Dynamic QR Generation:** The Trainee app generates a time-based rotating QR payload (`member_uuid:timestamp:signature`) refreshed every 30 seconds. Prevents screenshots and pass-sharing.
2. **Dual Scanner Support:**
   - **USB 2D Scanner:** Standard keyboard wedge emulation sends scanned string directly into the focused listener field on the Laravel Blade check-in screen.
   - **Camera Scan:** Built-in scanner on tablet/mobile camera via HTML5 QR / Flutter camera plugin.
3. **Occupancy Storage & 60-Second Redis Cache:**
   - Occupancy count maintained via atomic Redis counters (`INCR` / `DECR`) backed by permanent database event logs.
   - Mobile endpoints serve the headcount directly from Redis with a 60-second TTL cache, guaranteeing sub-millisecond API response times with zero database strain.
   - **No WebSockets or Background Polling:** The mobile app queries occupancy strictly when the screen is viewed or when the user pulls to refresh. Zero idle battery drain and zero unnecessary server traffic.
   - **Auto-Checkout Fallback:** A scheduled job runs every 15 minutes; if a trainee hasn't scanned out within 120 minutes (configurable per gym), the system logs an automatic checkout to prevent occupancy inflation.
4. **Crowdedness Visual Gauge & Soft Capacity Principle:**
   - **Soft Capacity Model:** Gym capacity is treated as a comfort/traffic guideline, **never a hard lockout**. If a gym reaches 100/100 capacity, member #101 scanning in is granted access normally (displaying 101/100 or 101%). Valid paying members are never turned away at the door.
   - **Status Ranges:**
     - **Quiet / Low (0% - 40%):** Green badge ("Plenty of equipment available").
     - **Moderate (41% - 75%):** Yellow badge ("Normal activity").
     - **Peak / Crowded (76% - 100%):** Orange badge ("High traffic, wait times likely").
     - **Over Capacity (> 100%):** Dark Red badge ("Extremely Crowded / Over Capacity, e.g. 105%").
   - **Historical Graph & Frontend Rendering:**
     - Flutter gauge and historical bar charts must scale dynamically above 100% without clamping, progress-bar overflows, or rendering bugs.
     - Hourly average occupancy over the past 4 weeks displayed in Flutter so members can plan off-peak workouts.

---

### 4.2 Group Class & Public Session Booking Engine
1. **Session Creation:**
   - Trainers or Gym Owners define sessions: Title, Category (e.g. HIIT, Spin, Yoga, Cardio), Trainer, Room/Zone, Start/End Time, Seat Capacity (e.g., 30 chairs), Pricing (Free/Included or Paid Add-on, e.g., \$10 / 150 EGP).
2. **Seat Reservation & Concurrency:**
   - Database row-level locking or Redis atomic counters (`DECR seats_available`) prevent race conditions during high-demand class bookings.
3. **Sold Out & Real-Time Availability (First-Come, First-Served):**
   - When a session reaches capacity (e.g. 30/30 seats booked), the booking button is disabled and displays **"Sold Out / Full"**.
   - If an attendee cancels their reservation (allowed up to 2 hours prior to class start), the seat immediately re-opens in real-time for any other member to claim on a first-come, first-served basis.
   - *(Note: Automated waitlists with payment pre-authorizations are intentionally excluded from MVP to avoid operational and refund complexities).*
4. **Hybrid Payment Flow:**
   - **Included in Plan:** If member's tier permits class passes, seat is confirmed immediately.
   - **Class Packs / Credits:** Deducts 1 session credit from the member's wallet.
   - **Online Gateway:** In-app card payment triggers booking confirmation.
   - **Pay-at-Desk:** Holds seat tentatively until 30 minutes before session; must be confirmed at reception.

---

### 4.3 Trainer Program Builder & Trainee Accountability System (B2B Focused)

#### 1. Core Architectural Principle: No Consumer Micro-Logging
- **B2B Alignment:** Trainees do **not** log set-by-set workouts (weight/reps) or meal-by-meal food diaries in this app. Trainees already prefer specialized consumer apps (e.g., Hevy, Strong, MyFitnessPal, MacroFactor). Avoiding micro-logging eliminates app clutter, reduces mobile development complexity, and maximizes daily member adherence.
- **Plans as Reference Blueprints:** Trainers build structured routines and nutritional targets that trainees view inside the Flutter app as clean, accessible guides.

#### 2. Trainer Program Builder:
- **Workout Plan Builder:**
  - Structure routines by splits (e.g., Push / Pull / Legs, Full Body 3-Day).
  - Select exercises from a master exercise database (muscle group, equipment, default sets/reps/rest, and demo video/GIF links).
  - Add trainer notes and execution cues per exercise.
- **Diet Plan Builder:**
  - Set target daily caloric ceiling (e.g., 2,400 kcal) and macronutrient ratios (Protein, Carbs, Fats in grams).
  - Outline structured meal recommendations (e.g., Meal 1: Breakfast options, Pre-workout snack, Meal 3: Dinner guidelines) and hydration goals.
- **Reusable Templates:** Trainers can save programs as gym-wide or personal templates and assign them to trainees with 1-click personalized adjustments.

#### 3. Trainee Daily Accountability Check-In (End-of-Day Reflection):
At the end of each day (e.g., via an 8:00 PM optional push notification reminder), the Flutter app provides a rapid 30-second check-in questionnaire:
- **Did you train today?** (Yes / No toggle).
  - If Yes: **Workout Rating:** Slider from 1 (poor/fatigued) to 10 (peak energy/performance).
- **Estimated Calories Consumed:** Simple number input (e.g., 2,200 kcal).
- **Diet Adherence:** Single-select status (`100% On-Track`, `Mostly Followed Plan`, `Cheat Day / Off-Track`).
- **Wellness Metrics (Optional):** Sleep hours (e.g., 7.5 hrs), Water intake (liters).
- **Daily Reflection / Trainer Note:** Short freeform text box (e.g., "Felt knee tightness on leg press, good recovery overall").

#### 4. Body Metrics & Controlled Progress Photo Tracking:
- **Daily / Periodic Body Weight:** Fast numeric weight entry (kg/lbs) with a 7-day moving average trend line to filter out normal daily water weight spikes.
- **Body Circumference Tracking:** Periodic measurements (chest, waist, hips, arms, thighs).
- **Progress Photos with Strict Storage Limits:**
  - Trainees upload standard pose photos (Front, Side, Back).
  - **Strict Upload Frequency Limit:** Maximum 1 set of photos allowed every 7 days (or bi-weekly) to prevent photo bloat.
  - **Storage & Compression Safeguards:** Flutter client compresses images to WebP (max 1080p resolution) prior to upload. S3 bucket policies and backend validation restrict image size to $\le 5\text{MB}$ per file with pre-signed secure URLs.
- **Trainer Review Dashboard:**
  - Trainers view a chronological calendar with green (completed), yellow (partial), and red (missed) daily check-in badges.
  - Interactive charts comparing body weight trends against daily caloric averages and workout consistency.
  - Side-by-side progress photo viewer for visual transformation comparisons over 30, 60, and 90 days.
  - In-app feedback: Trainer can leave encouragement or plan adjustments directly on the trainee's weekly log.

---

### 4.4 Gym Financial Suite & Shift Reconciliation
1. **Membership Lifecycle:**
   - Flexible duration plans (1 month, 3 months, 6 months, 1 year).
   - Session limits (unlimited vs restricted visits).
   - Freeze policies (e.g., up to 14 days freeze per 3-month plan).
2. **Cash Drawer / POS Shift Reconciliation:**
   - Staff starts shift: Inputs opening cash balance (e.g. \$100 float).
   - Throughout shift: Records cash payments (memberships, PT sessions, drinks/supplements) and cash payouts (petty cash).
   - Staff closes shift: Inputs counted cash; system generates an **End-of-Shift Report** showing expected vs actual cash, card totals, and discrepancies.
3. **Trainer Payroll & Commission:**
   - Tracks fixed salary + per-session commissions + personal training split (e.g., 60% gym / 40% trainer).

---

### 4.5 SaaS Monetization & Tenant Provisioning
1. **Subscription Tiers for Gyms:**
   - **Starter:** Up to 150 active members, 3 trainers, 1 location.
   - **Growth:** Up to 500 active members, 10 trainers, 1 location.
   - **Enterprise:** Unlimited members, unlimited trainers, multi-branch support.
2. **Automated Provisioning:**
   - 14-day free trial on signup.
   - Automatic account lock or grace period notifications if gym owner subscription fails.

---

## 5. Technical Stack & Architecture

| Tier | Component | Technology Selection | Justification |
| :--- | :--- | :--- | :--- |
| **Backend** | Framework | PHP 8.3 / Laravel 11 | Robust ecosystem, rapid SaaS development, native queue workers, Sanctum auth. |
| **Database** | Primary Storage | PostgreSQL / MySQL | Relational integrity, JSONB support for workout logs, transactional consistency. |
| **Cache & Queues**| In-Memory Cache & Queues | Redis | Sub-millisecond occupancy caching (60s TTL), atomic counters, and async queue workers. |
| **Web UI** | Admin & Owner Portal | Laravel Blade + Livewire + Tailwind | Fast server-side rendering, zero hydration overhead for backoffice staff. |
| **Mobile App** | Trainee & Trainer Client | Flutter (Dart) | Single codebase for iOS and Android, 60fps native performance, native camera/QR. |
| **Notifications** | Push Alerts | Firebase Cloud Messaging (FCM) | Reliable cross-platform push notifications to Flutter mobile devices. |
| **Hardware** | Barcode / QR | USB HID 2D Scanner / Web Camera | Cost-effective; works with any budget scanner out of the box. |

---

## 6. REST API Design for Flutter Frontend Developer

All mobile endpoints require `Accept: application/json` and `Authorization: Bearer <sanctum_token>`.

### 6.1 Authentication & Gym Context
- `POST /api/v1/auth/login` (Email/Phone + Password or OTP)
- `POST /api/v1/auth/register` (Trainee self-registration with `gym_code`)
- `GET  /api/v1/auth/me` (Profile, active membership status, assigned trainer)
- `POST /api/v1/auth/fcm-token` (Register device token for push notifications)

### 6.2 On-Demand Occupancy & QR Access
- `GET  /api/v1/occupancy/current` (Fetched on screen view or pull-to-refresh; served from Redis 60s cache; supports >100% capacity)
  ```json
  {
    "gym_name": "PowerFit Gym",
    "current_occupancy": 102,
    "max_capacity": 100,
    "occupancy_percentage": 102.0,
    "status": "over_capacity",
    "last_updated_seconds_ago": 18,
    "cache_ttl_seconds": 60,
    "historical_hourly_peak": [
      {"hour": "06:00", "avg_occupancy": 20},
      {"hour": "18:00", "avg_occupancy": 105}
    ]
  }
  ```
- `GET  /api/v1/attendance/qr-code`
  - Generates dynamic signed QR token valid for 30 seconds.

### 6.3 Public Sessions & Classes
- `GET  /api/v1/sessions` (Filter by date, trainer, category)
- `GET  /api/v1/sessions/{id}` (Details, remaining seats, trainer bio, sold out status)
- `POST /api/v1/sessions/{id}/book` (Payment method: `included`, `credit`, `online`)
- `POST /api/v1/sessions/{id}/cancel` (Releases seat back to the public pool)

### 6.4 Trainer Programs & Trainee Accountability (REST API)
- `GET  /api/v1/trainee/workout-plan` (Active routine split, exercises, target sets/reps, video demo links)
- `GET  /api/v1/trainee/diet-plan` (Target calories, macro breakdown, meal suggestions & hydration targets)
- `POST /api/v1/trainee/daily-checkin`
  ```json
  {
    "trained_today": true,
    "workout_rating": 8,
    "calories_estimated": 2300,
    "diet_adherence": "mostly_followed",
    "sleep_hours": 7.5,
    "water_liters": 3.0,
    "notes": "Good energy, slight chest soreness"
  }
  ```
- `GET  /api/v1/trainee/daily-checkins` (Historical list for calendar view; query params: `?month=11&year=2026`)
- `POST /api/v1/trainee/body-metric`
  ```json
  {
    "weight_kg": 82.4,
    "waist_cm": 84.0,
    "chest_cm": 104.0,
    "arms_cm": 38.5
  }
  ```
- `POST /api/v1/trainee/progress-photos` (Multipart upload: `front`, `side`, `back` images; strictly rate-limited to 1 upload set per 7 days)
- `GET  /api/v1/trainer/trainees/{id}/accountability` (Trainer view: compliance calendar, weight trends, photo gallery, check-in history)

---

## 7. Database Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    GYMS ||--o{ USERS : "has"
    GYMS ||--o{ MEMBERSHIP_PLANS : "offers"
    GYMS ||--o{ SESSIONS : "hosts"
    GYMS ||--o{ EXERCISES : "owns"
    GYMS ||--o{ FOODS : "owns"

    USERS ||--o{ MEMBER_PROFILES : "has"
    USERS ||--o{ ATTENDANCE_LOGS : "logs"
    USERS ||--o{ SESSION_BOOKINGS : "books"
    USERS ||--o{ WORKOUT_PLANS : "assigned"
    USERS ||--o{ DIET_PLANS : "assigned"
    USERS ||--o{ SHIFT_REGISTERS : "operates"

    SESSIONS ||--o{ SESSION_BOOKINGS : "contains"
    MEMBERSHIP_PLANS ||--o{ MEMBER_SUBSCRIPTIONS : "instantiates"
    MEMBER_PROFILES ||--o{ MEMBER_SUBSCRIPTIONS : "holds"
    MEMBER_PROFILES ||--o{ DAILY_CHECKINS : "submits"
    MEMBER_PROFILES ||--o{ BODY_METRICS : "logs"
    MEMBER_PROFILES ||--o{ PROGRESS_PHOTOS : "uploads"

    WORKOUT_PLANS ||--o{ WORKOUT_DAYS : "contains"
    WORKOUT_DAYS ||--o{ WORKOUT_EXERCISES : "contains"
    EXERCISES ||--o{ WORKOUT_EXERCISES : "referenced_in"

    DIET_PLANS ||--o{ DIET_MEALS : "contains"
    DIET_MEALS ||--o{ DIET_MEAL_ITEMS : "contains"
    FOODS ||--o{ DIET_MEAL_ITEMS : "referenced_in"
```

---

## 8. Implementation Roadmap

### Phase 1: MVP Core (Launch Readiness)
- [x] Multi-tenant architecture & tenant scoping middleware in Laravel 11.
- [x] Role authentication (Sanctum) & Web admin layouts (Blade + Tailwind).
- [x] Member profile management & walk-in registration.
- [x] Dynamic QR generation & Front-desk dual scanner check-in/out engine.
- [x] Live occupancy meter with On-Demand Redis caching (60s TTL), Pull-to-Refresh & 2-hr auto-checkout.
- [x] Public & paid group session scheduling with seat limits (First-Come, First-Served; Sold Out status).
- [x] Trainer workout/diet plan reference guides, trainee daily accountability questionnaire, and rate-limited body progress tracking.
- [x] Complete REST API documentation (Swagger/Scramble) for Flutter developer.

### Phase 2: Enhanced Operations & Growth
- [ ] Front Desk POS shift reconciliation & cash drawer balance reports.
- [ ] Trainer commission & payroll split automation.
- [ ] Physical turnstile relay integration via HTTP webhook controllers.
- [ ] In-app supplement and merchandise store in Flutter.
- [ ] WhatsApp automated reminder bot via Twilio / local gateway.

---

## 9. Edge Cases & Safeguards

1. **Internet Disconnection at Gym Desk:**
   - If gym loses connection, the front-desk scanner logs timestamps to local browser storage/cache and synchronizes automatically once connection restores.
2. **Member Forgets to Scan Out:**
   - Handled gracefully by the 2-hour automatic checkout task. Prevents overnight inflated occupancy counts.
3. **Simultaneous Last-Seat Bookings:**
   - Atomic database locking ensures that if two trainees tap "Book" at the exact same millisecond for seat #30, one reservation succeeds, while the second receives an immediate `409 Conflict` response (*"Session just sold out"*).
4. **QR Code Sharing / Screenshots:**
   - Prevented by TOTP expiring every 30 seconds; expired tokens produce an invalid/stale error sound at the front desk.
5. **Soft Capacity Overflows (e.g. 101/100):**
   - Active members are always admitted even when current occupancy meets or exceeds the configured capacity. Check-in logs succeed, counters increment normally, and the UI status gracefully shifts to `over_capacity` with values >100% displayed without crashing or clamping graphs.
6. **Progress Photo Storage & Abuse Safeguards:**
   - Trainees are restricted by a backend database throttle to maximum 1 progress photo set upload every 7 days.
   - Mobile Flutter client compresses images to WebP ($\le 1080p$), and the server validates a strict $\le 5\text{MB}$ file limit before issuing pre-signed S3 storage keys. Protects gym storage and bandwidth costs.

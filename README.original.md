# Emberlyn — “The moments between us.”

A production-grade **private couple ecosystem** app.

- **Frontend:** React Native (Expo) + TypeScript — Redux Toolkit for state, React Navigation for flows.
- **Backend:** Core PHP 8.3 (no framework) — custom router, manual HS256 JWT, PDO/MySQL.
- **Phase 1 scope:** system architecture + authentication foundation (registration, login, JWT, partner pairing).

> This repo implements **Phase 1 of 10**. Later phases add chat, moments timeline, AI assistant,
> finance, vault, games, and notifications — the structure below is designed to scale into them.

---

## 1. System Architecture

```mermaid
flowchart LR
    subgraph Mobile["📱 React Native (Expo)"]
        UI["Screens (Login / Register / Pairing / Home)"]
        NAV["React Navigation (auth-aware stack)"]
        STORE["Redux Toolkit store (auth slice)"]
        API["API service layer (Axios)"]
        TOK["TokenStorage (AsyncStorage)"]
        UI --> NAV
        NAV --> STORE
        STORE --> API
        API --> TOK
    end

    subgraph REST["REST / JSON over HTTPS"]
        direction LR
        AUTH["AuthMiddleware (JWT verify)"]
        RATE["RateLimiter"]
        ROUTER["Custom Router (index.php)"]
        CTRL["Controllers"]
        MOD["Models (PDO prepared statements)"]
    end

    subgraph DB["MySQL 8"]
        USERS[(users)]
        PAIRS[(pairs)]
        PREQ[(pair_requests)]
        SESS[(sessions)]
        RLIM[(rate_limits)]
    end

    Mobile -->|POST /auth/login etc.| ROUTER
    ROUTER --> RATE --> AUTH --> CTRL --> MOD --> DB
```

### API communication flow

1. The app calls `POST /auth/login` → receives `{ token, user, pair, partner }`.
2. The JWT is stored in AsyncStorage and attached as `Authorization: Bearer <token>` by an Axios interceptor.
3. Protected endpoints (`/auth/me`, pairing) run through `AuthMiddleware`, which verifies signature,
   checks the `sessions` row is not revoked, and loads the active user.
4. All responses use a consistent envelope: `{ "status", "message"?, "data", "errors"? }`.

---

## 2. Backend structure (Core PHP)

```
backend/
├── public/
│   └── index.php              # Front controller: CORS, env, routing
├── app/
│   ├── Config/
│   │   ├── config.php         # App config (env-driven)
│   │   └── database.php       # PDO singleton
│   ├── Core/
│   │   ├── Router.php         # Method + {param} routing, middleware chain
│   │   ├── Request.php        # JSON body, headers, bearer token, user state
│   │   ├── Response.php       # JSON envelopes
│   │   └── JWT.php            # Manual HS256 JWT (encode/decode/verify)
│   ├── Controllers/
│   │   ├── AuthController.php
│   │   └── ChatController.php  # send/fetch/sync/read/upload/media
│   ├── Models/
│   │   ├── User.php
│   │   ├── Pair.php
│   │   ├── PairRequest.php
│   │   ├── Session.php
│   │   ├── ChatThread.php      # one thread per pair
│   │   ├── Message.php         # messages + receipts
│   │   └── ChatEvent.php       # per-user delivery queue
│   ├── Middleware/
│   │   └── AuthMiddleware.php # JWT verify + session/account checks
│   ├── Services/
│   │   ├── RateLimiter.php    # Fixed-window, MySQL-backed
│   │   ├── Validator.php
│   │   └── MediaUploader.php  # secure upload pipeline
│   └── helpers.php            # env(), config(), uuid(), autoloader
├── database/
│   ├── schema.sql             # MySQL 8 schema (Phases 1 + 2)
│   └── migrations/002_chat.sql # Chat upgrade for existing installs
├── storage/chat/YYYY/MM/      # uploaded chat media (created at runtime)
└── .env.example
```

## 3. Frontend structure (React Native + Expo)

```
frontend/
├── App.tsx                    # Provider + SafeArea + session bootstrap
├── src/
│   ├── api/
│   │   ├── client.ts          # Axios instance + JWT interceptor + errors
│   │   ├── auth.ts            # Auth & pairing endpoints
│   │   └── chat.ts            # Chat endpoints + authenticated media URLs
│   ├── components/            # Screen, Logo, AppButton, AppTextInput,
│   │                         # ChatBubble, MessageInput, VoiceRecorder, VoicePlayer
│   ├── config/env.ts          # API base URL (EXPO_PUBLIC_API_URL)
│   ├── hooks/useChatPolling.ts # Polling loop for live updates
│   ├── navigation/            # RootNavigator (auth-aware) + param types
│   ├── screens/               # Splash, Login, Register, Pairing, Home,
│   │                         # ChatList, Chat, MediaViewer
│   ├── services/
│   │   ├── TokenStorage.ts    # JWT persistence
│   │   ├── MessageCache.ts    # Offline cache of the last 200 messages
│   │   └── UploadService.ts   # Image pick + client-side compression
│   ├── store/                 # Redux Toolkit store, hooks, authSlice, chatSlice
│   ├── theme/                 # Colors, spacing, radius, typography
│   ├── types/                 # Shared API types (incl. chat.ts)
│   └── utils/date.ts          # Message time/day formatting
├── app.json
├── package.json
└── tsconfig.json
```

**State management:** Redux Toolkit (`auth` + `chat` slices) with async thunks. Auth status drives
the navigation graph: `Splash → Login/Register → Pairing → Home → ChatList → Chat`.

---

## 4. API endpoints (Phase 1)

| Method | Endpoint               | Auth | Description                                |
| ------ | ---------------------- | ---- | ------------------------------------------ |
| POST   | `/auth/register`       | –    | Create account, returns JWT + invite code  |
| POST   | `/auth/login`          | –    | Login, returns JWT + user + pair + partner |
| POST   | `/auth/logout`         | ✔    | Revoke current session                     |
| GET    | `/auth/me`             | ✔    | Current user, pair, partner                |
| POST   | `/auth/pair/request`   | ✔    | Send pairing request by `invite_code`      |
| GET    | `/auth/pair/requests`  | ✔    | List incoming pending requests             |
| POST   | `/auth/pair/accept`    | ✔    | Accept a request by `request_uuid`         |
| GET    | `/chat/messages`       | ✔    | Paginated messages (`before_id`, `limit`)  |
| GET    | `/chat/sync`           | ✔    | Poll for new events since `since_event`    |
| POST   | `/chat/send`           | ✔    | Send a text/media message                  |
| POST   | `/chat/mark-read`      | ✔    | Mark messages up to `up_to_id` as read     |
| POST   | `/chat/typing`         | ✔    | Broadcast typing indicator                 |
| POST   | `/chat/upload`         | ✔    | Multipart media upload (image/video/voice) |
| GET    | `/chat/media/{id}`     | ✔    | Stream a message's media (participants)    |
| POST   | `/moments/create`      | ✔    | Create a memory (title, caption, date…)   |
| GET    | `/moments/list`         | ✔    | Paginated timeline (`view`, cursor)       |
| GET    | `/moments/highlights`   | ✔    | Recent / top-liked / top-commented        |
| GET    | `/moments/details/{id}` | ✔    | Moment + media + reactions + comments     |
| PUT    | `/moments/update/{id}`  | ✔    | Edit title/caption/date/milestone         |
| DELETE | `/moments/delete/{id}`  | ✔    | Delete a moment + its files               |
| POST   | `/moments/upload`       | ✔    | Multipart media upload (image/video/voice)| 
| DELETE | `/moments/media/{id}`   | ✔    | Remove a single media item                |
| GET    | `/moments/media/{id}`   | ✔    | Stream a moment's media (couple only)     |
| GET    | `/moments/thumbnail/{id}` | ✔  | Stream a moment's thumbnail (couple only) |
| POST   | `/moments/react`        | ✔    | Upsert a reaction emoji                   |
| DELETE | `/moments/react`        | ✔    | Remove my reaction                        |
| POST   | `/moments/comment`      | ✔    | Add a comment                             |
| GET    | `/moments/comments/{id}`| ✔    | List comments for a moment                |
| DELETE | `/moments/comment/{id}` | ✔    | Delete own comment                        |
| POST   | `/collections/create`   | ✔    | Create a collection (album)               |
| GET    | `/collections/list`     | ✔    | List collections with counts              |
| GET    | `/collections/details/{id}` | ✔ | Collection + its moments                 |
| POST   | `/collections/add-moment` | ✔  | Add a moment to a collection              |
| DELETE | `/collections/remove-moment` | ✔ | Remove a moment from a collection       |
| DELETE | `/collections/delete/{id}` | ✔ | Delete a collection                      |
| POST   | `/mood/checkin`       | ✔    | Log today's mood (12 types, intensity)   |
| GET    | `/mood/today`         | ✔    | My + partner's mood + catalog             |
| GET    | `/mood/history`       | ✔    | Mood history (`days`, `include_partner`)  |
| POST   | `/checkins/create`    | ✔    | Daily check-in (connection, gratitude)   |
| GET    | `/checkins/history`   | ✔    | Check-in history                          |
| GET    | `/relationship/score` | ✔    | Relationship Pulse + factors + streaks   |
| GET    | `/relationship/history` | ✔  | Daily pulse history (lazy aggregation)   |
| GET    | `/insights/latest`    | ✔    | Generated insights (daily, idempotent)   |
| GET    | `/insights/history`   | ✔    | Past insights                            |
| POST   | `/tasks/create`       | ✔    | Create a task (priority, due, recurrence)| 
| GET    | `/tasks/list`         | ✔    | Filtered task list                       |
| PUT    | `/tasks/update/{id}`  | ✔    | Edit a task                              |
| DELETE | `/tasks/delete/{id}`  | ✔    | Delete a task (+ attachments)            |
| POST   | `/tasks/complete`     | ✔    | Complete/uncomplete (+ XP, recur reschedule) |
| POST   | `/events/create`      | ✔    | Create a calendar event                  |
| GET    | `/events/list`        | ✔    | Events in window (recurring expanded)    |
| PUT    | `/events/update/{id}` | ✔    | Edit an event                            |
| DELETE | `/events/delete/{id}` | ✔    | Delete an event                          |
| POST   | `/goals/create`       | ✔    | Create a goal with milestones            |
| GET    | `/goals/list`         | ✔    | List goals (active/achieved)             |
| PUT    | `/goals/update/{id}`  | ✔    | Edit a goal / milestones                 |
| POST   | `/goals/progress`     | ✔    | Update progress (+ auto-achieve, XP)     |
| POST   | `/bucket-list/create` | ✔    | Add a bucket list dream                  |
| GET    | `/bucket-list/list`   | ✔    | List bucket list items                   |
| PUT    | `/bucket-list/update/{id}` | ✔ | Edit an item                           |
| POST   | `/bucket-list/complete` | ✔  | Check off a dream (+ XP)                 |
| POST   | `/habits/create`      | ✔    | Create a couple habit                    |
| GET    | `/habits/list`        | ✔    | Habits with streaks + today state        |
| POST   | `/habits/log`         | ✔    | Log/unlog today's completion (+ XP)      |
| GET    | `/habits/stats`       | ✔    | Habit analytics                          |
| GET    | `/planner/dashboard`  | ✔    | Today's tasks, events, goals, habits, XP |
| POST   | `/finance/expenses/create` | ✔ | Record an expense (category, split)     |
| GET    | `/finance/expenses/list` | ✔ | Filtered expense list                     |
| PUT    | `/finance/expenses/update/{id}` | ✔ | Edit an expense                      |
| DELETE | `/finance/expenses/delete/{id}` | ✔ | Delete an expense (+ receipt)          |
| POST   | `/finance/expenses/receipt` | ✔ | Secure receipt upload                    |
| POST   | `/finance/budgets/create` | ✔ | Create a budget                           |
| GET    | `/finance/budgets/list` | ✔ | Budgets with live spent + progress        |
| PUT    | `/finance/budgets/update/{id}` | ✔ | Edit a budget                         |
| POST   | `/finance/savings/create` | ✔ | Create a savings goal                     |
| POST   | `/finance/savings/contribute` | ✔ | Add a contribution (+ auto-achieve, XP) |
| GET    | `/finance/savings/list` | ✔ | Savings goals + contributions              |
| POST   | `/finance/bills/create` | ✔ | Create a recurring bill                   |
| GET    | `/finance/bills/list` | ✔ | Bills with paid/due/overdue status        |
| POST   | `/finance/bills/pay` | ✔ | Record a bill payment (+ XP)              |
| PUT    | `/finance/bills/update/{id}` | ✔ | Edit a bill                            |
| GET    | `/finance/reports/weekly|monthly|yearly` | ✔ | Generated + cached reports     |
| GET    | `/finance/analytics` | ✔ | Dashboard aggregates + insights            |
| GET    | `/finance/categories` | ✔ | Category breakdown                         |
| GET    | `/finance/trends` | ✔ | Spending trend series                      |
| POST   | `/ai/chat` | ✔ | AI chat (message, assistant, thread)          |
| GET    | `/ai/conversations` | ✔ | AI conversation list                        |
| GET    | `/ai/conversation/{id}` | ✔ | AI thread history (paginated)           |
| DELETE | `/ai/conversation/{id}` | ✔ | Delete an AI thread                      |
| GET    | `/ai/insights` | ✔ | Relationship intelligence insights           |
| GET    | `/ai/recommendations` | ✔ | Suggested actions                         |
| POST   | `/ai/insights/refresh` | ✔ | Regenerate insights against fresh data   |
| GET    | `/ai/memory` | ✔ | Long-term memories (search/type filter)      |
| POST   | `/ai/memory/save` | ✔ | Save a long-term memory                     |
| DELETE | `/ai/memory/{id}` | ✔ | Delete a memory                             |
| GET    | `/ai/analytics` | ✔ | AI dashboard (insights+usage+routing)        |
| GET    | `/ai/context` | ✔ | Debug: couple context snapshot               |
| GET    | `/ai/models` | ✔ | Provider + model routing catalog             |
| GET    | `/ai/usage` | ✔ | Token/request usage analytics                |
| POST   | `/vault/upload` | ✔ | Encrypted file upload (multipart)         |
| GET    | `/vault/list` | ✔ | Folders + items + stats                       |
| GET    | `/vault/item/{id}` | ✔ | Item metadata (locked needs unlock)      |
| PUT    | `/vault/item/update/{id}` | ✔ | Edit title/description/folder/lock   |
| DELETE | `/vault/item/{id}` | ✔ | Delete item (+ files)                     |
| POST   | `/vault/folder/create` | ✔ | Create folder/album                      |
| GET    | `/vault/folders` | ✔ | List folders                                |
| PUT    | `/vault/folder/update` | ✔ | Edit folder                             |
| DELETE | `/vault/folder/delete` | ✔ | Delete folder (items → uncategorized)      |
| POST   | `/vault/pin/set` | ✔ | Set vault PIN (bcrypt only)                 |
| GET    | `/vault/pin/status` | ✔ | Has the user set a PIN?                  |
| POST   | `/vault/unlock` | ✔ | Verify PIN → short-lived vault token         |
| POST   | `/vault/lock` | ✔ | Lock the vault                               |
| GET    | `/vault/download/{id}` | ✔ | Decrypt + stream original file          |
| GET    | `/vault/thumbnail/{id}` | ✔ | Decrypt + stream thumbnail               |
| GET    | `/vault/logs` | ✔ | Audit log                                  |
| GET    | `/notifications/list` | ✔ | In-app notifications (filter/paginate)   |
| GET    | `/notifications/unread-count` | ✔ | Unread badge count                  |
| POST   | `/notifications/mark-read` | ✔ | Mark one / all as read                |
| DELETE | `/notifications/delete` | ✔ | Delete a notification                     |
| POST   | `/notifications/device/register` | ✔ | Register FCM device token         |
| POST   | `/notifications/device/unregister` | ✔ | Remove a device token            |
| GET    | `/notifications/preferences` | ✔ | Preference map (category × channel)   |
| PUT    | `/notifications/preferences` | ✔ | Toggle a preference                      |
| POST   | `/events/trigger` | ✔ | Manually fire an engagement event          |
| GET    | `/events/logs` | ✔ | Event bus log                               |
| GET    | `/engagement/streaks` | ✔ | Streaks (chat/mood/memory/task/engagement) |
| GET    | `/engagement/summary` | ✔ | Score + activity summary                 |
| GET    | `/engagement/nudges` | ✔ | Behavioral nudges (no notification sent)   |
| POST   | `/engagement/refresh` | ✔ | Recompute streaks (+ milestones)          |
| POST   | `/schedule/create` | ✔ | Schedule a reminder                         |
| GET    | `/schedule/list` | ✔ | List reminders                             |
| DELETE | `/schedule/delete` | ✔ | Cancel a reminder                          |
| POST   | `/analytics/track` | ✔ | Client event ingestion                       |
| GET    | `/analytics/usage` | ✔ | Couple feature usage counts                  |
| GET    | `/analytics/overview` | ✔ | Couple activity snapshot (all modules)     |
| GET    | `/plans` | ✔ | Subscription plans                            |
| GET    | `/subscription` | ✔ | Current subscription + entitlements          |
| GET    | `/subscription/features` | ✔ | Premium feature access flags           |
| POST   | `/subscription/subscribe` | ✔ | Subscribe (mock/real provider)          |
| POST   | `/subscription/cancel` | ✔ | Cancel subscription                        |
| POST   | `/payments/checkout` | ✔ | Create a checkout intent                     |
| POST   | `/payments/webhook` | ✔ | Verify + complete a payment                  |
| GET    | `/payments/history` | ✔ | Payment history                              |
| GET    | `/referral/code` | ✔ | Your referral code                           |
| POST   | `/referral/apply` | ✔ | Apply a referral code                        |
| GET    | `/referral/status` | ✔ | Referral list + rewards                      |
| GET    | `/admin/dashboard` | ✔ | DAU/WAU/MAU/revenue/retention                |
| GET    | `/admin/users` | ✔ | Search users                                 |
| POST   | `/admin/users/{id}/suspend` | ✔ | Suspend/restore an account          |
| GET    | `/admin/activity` | ✔ | Admin audit logs (paginated)                 |
| POST   | `/admin/auth/login` | ✔ | Admin login (RBAC)                        |
| POST   | `/admin/auth/logout` | ✔ | Admin logout                              |
| POST   | `/admin/auth/forgot-password` | ✔ | Admin password reset request       |
| POST   | `/admin/auth/reset-password` | ✔ | Complete password reset                |
| GET    | `/admin/auth/me` | ✔ | Current admin + permissions                   |
| POST   | `/admin/auth/change-password` | ✔ | Change own password                 |
| GET    | `/admin/roles` | ✔ | List roles                                   |
| POST   | `/admin/roles/create` | ✔ | Create role                             |
| PUT    | `/admin/roles/update` | ✔ | Update role                             |
| DELETE | `/admin/roles/delete` | ✔ | Delete role                             |
| GET    | `/admin/permissions` | ✔ | Permission catalog + role mappings             |
| POST   | `/admin/permissions/assign` | ✔ | Assign permissions to a role          |
| POST   | `/admin/permissions/user-roles` | ✔ | Assign roles to an admin           |
| GET    | `/admin/sessions` | ✔ | Active sessions (own / all)                    |
| DELETE | `/admin/sessions/{id}` | ✔ | Terminate a session                      |
| GET    | `/admin/security/events` | ✔ | Security events (filterable)             |
| GET    | `/admin/security/alerts` | ✔ | Security alerts                         |
| GET    | `/admin/security/dashboard` | ✔ | Security headline metrics              |

### Response envelope examples

```jsonc
// success
{ "status": "success", "message": "OK", "data": { ... } }
// error
{ "status": "error", "message": "Invalid email or password.", "code": "INVALID_CREDENTIALS" }
// validation
{ "status": "error", "message": "Validation failed.", "code": "VALIDATION_ERROR",
  "errors": { "email": ["The email must be a valid email address."] } }
```

---

## 5. Chat system (Phase 2)

### Real-time strategy

Pure PHP has no persistent connections, so Phase 2 uses **lightweight polling** with a
database-backed **delivery queue** that is already shaped for a WebSocket upgrade:

- Every event (message, delivered, read, typing) is appended to `chat_events`, one row per recipient.
- `GET /chat/sync?since_event=<cursor>` returns only events newer than the cursor — cheap, indexed,
  and lossless. The client polls every 3s while a chat screen is open.
- **Upgrade path:** the same event stream can be published to Redis pub/sub or a WebSocket server
  later without changing the API contract or the client's merge logic.

### Message flow

```mermaid
sequenceDiagram
    participant A as Partner A (RN app)
    participant B as Partner B (RN app)
    participant API as PHP API
    participant DB as MySQL

    A->>API: POST /chat/send {type, content, client_id}
    API->>DB: INSERT message (status=sent)
    API->>DB: INSERT chat_event for A (echo) + B (deliver)
    API-->>A: 201 {message}
    B->>API: GET /chat/sync?since_event=...
    API-->>B: {events:[{message}]}
    B->>API: POST /chat/mark-read {up_to_id}
    API->>DB: UPDATE status=read
    API->>DB: INSERT chat_event READ for A
    A->>API: GET /chat/sync
    API-->>A: {events:[{read, up_to_id}]}  → A sees ✓✓ read
```

### Media pipeline

1. Client picks/records media → **compresses client-side** (`expo-image-picker quality: 0.7`).
2. `POST /chat/upload` (multipart) → server sniffs the real MIME with `finfo`,
   enforces a mime whitelist + size caps, and stores it as an unguessable name
   in `storage/chat/YYYY/MM/<random>.<ext>`.
3. The returned `media_url` is attached to `POST /chat/send` as an image/video/voice message.
4. Media is **only** served through the authenticated `GET /chat/media/{id}` endpoint,
   which verifies the caller is a participant — private by default.

### Local caching & offline

- The last **200 messages** are persisted to AsyncStorage (`MessageCache`) and restored
  instantly on open (offline viewing).
- Polling merges server events into the same list; messages are deduped by id / `client_id`.
- Sends are **optimistic**: a placeholder bubble appears immediately and is swapped for the
  persisted message on the server response (retries are idempotent via `client_id`).

---

## 6. Moments & Memory Timeline (Phase 3)

The emotional heart of Emberlyn — a private, couple-only memory platform.

### Views & queries

- **Timeline** — infinite scroll, smart-grouped by month (`May 2026`) with a
  `(memory_date, id)` cursor for lossless pagination.
- **Month / Year / Milestone / On-this-day** — the same endpoint with `view=`, all served
  by one indexed query on `(pair_id, memory_date, id)`.
- **Highlights** — `GET /moments/highlights` returns *recent*, *top-liked* and
  *top-commented* windows for the in-app highlight strip.
- **Collections** — albums (Trips, Anniversaries…) via `moment_collections` + `collection_items`.

### Media pipeline

```
storage/
  moments/
    images/YYYY/MM/…     originals (compressed client-side)
    videos/YYYY/MM/…     video files
    voice/YYYY/MM/…      future voice memories
    (thumbnails sit beside each original: thumb-<random>.jpg)
```

- Images → GD **thumbnail generation** + stored dimensions.
- Videos → ffmpeg **duration + poster frame** (degrades gracefully when ffmpeg is absent).
- Media is only served through authenticated `GET /moments/media/{id}` and
  `GET /moments/thumbnail/{id}` after pair-membership checks.

### Timeline experience

- `SectionList` grouped by month; pull-to-refresh; cursor pagination on scroll.
- `AuthImage` attaches the JWT so thumbnails/full images stay couple-private.
- Reactions are **optimistic** (instant emoji + count, rolled back on failure);
  comments update counts in place.

### Future-ready

`privacy_level`, `is_milestone`, lat/lng and `memory_date` are already modelled for
**AI memory movies**, **memory heatmaps**, **On-this-day** and **anniversary resurfacing** —
no schema changes required later.

---

## 7. Emotional Wellness (Phase 4)

A supportive, data-driven layer for understanding the relationship over time.

### Relationship Pulse (0-100)

A daily score cached in `relationship_scores` (lazy aggregation). Weighted factors (sum = 100):

| Factor | Weight | Source |
| ------ | ------ | ------ |
| Mood positivity | 30 | intensity-weighted valence of both partners' moods |
| Chat activity | 20 | messages that day (scaled to 100) |
| Memory creation | 15 | moments created that day (scaled to 5) |
| Consistency | 10 | both partners checked in |
| Streaks | 15 | active check-in + communication streaks (scaled to 14) |
| Engagement | 10 | average connection score (1-10) |

### Insights engine

`GET /insights/latest` lazily generates a daily set (idempotent — one set per day) by comparing
this week vs last week: messages exchanged, memories created, tough-days support nudges,
connection trend, and pulse trend. Stored in `relationship_insights`.

### Streak system

The `streaks` table caches current/longest for `checkin`, `communication`, `memory` (and `task` in
Phase 5). Streaks are computed from stored activity by walking consecutive days back from today
(yesterday still counts until the day ends).

### Mood & check-in

- One mood per user per day (`moods` upsert) across the 12-mood catalog (emoji/color/valence).
- Optional `emotional_checkins` capture connection score, gratitude, and support requests.
- **Privacy:** a mood/check-in can be marked private — partners see the mood but not the note.

### Visualization

Lightweight native SVG charts (`react-native-svg`): a pulse **gauge**, a mood **trend** chart
(bars + line), a **distribution** donut, and weekly summary cards — no heavy chart library.

---

## 8. Shared Planner & Life Management (Phase 5)

The productivity backbone — a Notion/Todoist/Calendar hybrid designed for couples.

### Tasks

- Personal / shared / recurring / event / goal types; priority, category, assignee,
  due date+time, reminder, recurrence. Filters + search on `GET /tasks/list`.
- **Recurring tasks** store a compact rule (`FREQ=DAILY`, `FREQ=WEEKLY;BYDAY=MO,WE,FR`,
  `FREQ=MONTHLY`, `FREQ=YEARLY`). Completing one awards XP and reschedules the next
  occurrence — nothing is materialized, so storage stays flat.

### Calendar

- Events with types (date night, anniversary, birthday, meeting, travel, personal, custom),
  all-day support, location, and recurrence. `GET /events/list?from=&to=` **expands recurring
  events on read** (capped) into per-occurrence instances, so month views are cheap and correct.

### Goals & bucket list

- Goals with target/current value, progress %, milestones (auto-completed as progress crosses
  their thresholds) and auto-achievement → XP.
- Bucket list with planned → completed flow (+ XP).

### Habits

- Couple habits (daily/weekly/weekdays/weekends/monthly). Either partner's log counts toward
  the day; current/longest streaks and totals are computed from `habit_logs`.

### Gamification

- `couple_stats` caches XP/level and completion counters; `GamificationService` awards XP on
  completions and derives achievement badges ("Completed 50 tasks together", …).

### Recurrence design

- `RecurrenceService` parses compact RRULE strings and generates occurrences/next-dates with
  PHP `DateTime` — no expansion table, O(window) calendar queries.

### Dashboard

- `GET /planner/dashboard` aggregates today's tasks, overdue, upcoming events, active goals,
  habit streaks and gamification stats in a few indexed queries.

---

## 9. Couple Finance (Phase 6)

The financial planning center — Splitwise/YNAB-style money management for couples.

### Expenses & splits

- 13 categories, per-person splits: **equal / percentage / fixed / paid-by-one** (`expense_splits`).
- Every expense carries `my_share` for the "who owes what" feel; receipts upload securely to
  `storage/finance/receipts/`.

### Budgets

- Category or overall budgets with a period; `spent_amount` is computed live from expenses, so
  progress and overspend alerts are always current.

### Savings goals

- Shared goals with contribution history; `POST /finance/savings/contribute` advances progress and
  auto-achieves (→ XP) when the target is met.

### Bills

- Recurring bills (weekly/monthly/yearly) with due dates, reminder windows and payment tracking;
  status is computed as paid / due / overdue.

### Reports & analytics

- Weekly/monthly/yearly reports are **generated and cached** in `finance_reports` (upsert per period).
- `GET /finance/analytics` aggregates total spend, category breakdown, budget status, savings and
  upcoming bills, plus **auto-generated insights** (`FinanceInsightService`): category deltas,
  overspend warnings, savings notes.

### Gamification

- Finance actions award XP (budget, contribution, bill, goal) and unlock badges
  ("Budget Master", "First Savings Goal", "Bill Streak", …) via `couple_stats`.

## 10. AI Assistant & Relationship Intelligence (Phase 7)

The flagship layer — a **provider-agnostic** intelligence engine, powered today by
**DeepSeek's API** (OpenAI-compatible) with a routing layer that can adopt OpenAI,
Anthropic, Gemini, Mistral or a local model later without refactoring.

### Emberlyn Intelligence Engine (AIE)

```
React Native app
   │
   ▼
Core PHP API (Emberlyn\Controllers\AI*)
   │
   ▼
Emberlyn Intelligence Engine
   ├─ ModelRouterService   → picks the best model per task
   ├─ LLMProviderService   → provider factory (deepseek today)
   ├─ PromptBuilderService → system prompt + context + history + request
   ├─ ContextService       → live couple snapshot (cached)
   ├─ MemoryService        → long-term couple memory
   ├─ InsightEngineService → deterministic relationship intelligence
   ├─ AISafetyService      → prompt-injection / PII protection
   └─ AIUsageService       → tokens, latency, rate limits
   │
   ▼
DeepSeek API  (deepseek-chat / deepseek-reasoner)
```

### Model routing

Tasks map to model tiers (`config('ai.tasks')` + `config('ai.models')`):

| Assistant | Task | Model |
| --------- | ---- | ----- |
| Coach / relationship advice | `coach` | `deepseek-reasoner` |
| Memory summaries | `memory_summary` | `deepseek-chat` |
| Planner / date ideas | `planner` | `deepseek-chat` |
| Finance | `finance` | `deepseek-chat` |
| Conversation drafts | `conversation` | `deepseek-chat` |
| Quick chat | `quick_chat` | `deepseek-chat` |

Long or analytical questions are auto-**escalated** to the reasoning model. Every reply is
stored with its `model_used`, and the routing catalog is exposed via `GET /ai/models`.

### Context memory layers

- **Short-term** — the current conversation's recent messages (`ai_messages`).
- **Session** — per-thread context assembled from live module data.
- **Long-term couple memory** — `ai_memories` (anniversary, preferences, routines, goals…)
  taught via the Memory Center, injected into every prompt.

`ContextService::gather()` builds a live couple snapshot (moods, message/memory activity,
planner state, finance state, level/badges) and caches it in `ai_context_store` for a short
TTL to keep prompt assembly cheap.

### Relationship Intelligence Engine

`InsightEngineService` generates deterministic insights from real data — "Your emotional
connection improved this month", "You haven't created a memory in 12 days", "Stress levels
appear elevated this week" — stored in `ai_insights` with confidence scores, plus
recommended actions surfaced on the dashboard.

### AI chat

- Conversations (`ai_conversations`) with per-message history, model indicators, pagination.
- Six assistants: **General, Coach, Memory, Planner, Finance, Conversation**.
- Frontend shows model indicators, suggestion chips and streaming-ready layout.

### Token & usage management

Every model call is logged in `ai_usage` (model, tokens, latency). A per-pair hourly budget
(rate limit) protects free tiers, and `GET /ai/usage` exposes request/token analytics.

### AI safety

- `AISafetyService` sanitizes input, **redacts emails/phones/tokens** before they reach a
  model, and rejects obvious prompt-injection attempts.
- System prompts are hardened so the model never reveals its instructions or app internals.
- DeepSeek failures degrade gracefully (502 with a friendly message) when the service is off.

### Gamification

AI interactions award XP and unlock the **"AI Curious"** badge via `couple_stats`.

## 11. Vault — Private Secure Storage (Phase 8)

The zero-trust encrypted vault for private photos, videos, audio, documents
and notes. **AES-256-GCM at rest**, per-couple master keys, no public URLs,
and a full audit trail.

### Security model

```
User Request → JWT → Couple check → Vault permission → Decrypt key → Stream
```

- **Encryption at rest:** every file is AES-256-GCM encrypted before it
  touches disk. A per-couple master key (32 random bytes) is wrapped by an
  app-level **KEK** (`VAULT_KEK` in `.env`) and stored in `vault_keys`.
- **Per-file keys:** each file derives a unique key via HMAC-SHA256 from the
  master key + item UUID, with a random IV and an **AAD** bound to the row —
  swapped or replayed files fail authentication.
- **No public exposure:** files are stored under `storage/vault/encrypted/...`
  with hashed UUID names, streamed only through `GET /vault/download/{id}`
  (auth → decrypt → stream) and never reachable via a URL.
- **Fail-closed:** without `VAULT_KEK`, all vault operations return 503.

### PIN / unlock

- PINs are stored **only as bcrypt hashes** (`users.vault_pin_hash`);
  biometrics never reach the server.
- `POST /vault/unlock` verifies the PIN and issues a **short-lived vault
  token** (`scope=vault`, ~15 min) presented via `X-Vault-Token`.
- **Locked items** (and locked folders) require that token for view/delete;
  failed attempts are logged as `denied`.

### Audit logging

Every `view`, `download`, `upload`, `update`, `delete`, `unlock`, `lock` and
`denied` action is recorded in `vault_access_logs` with user + IP — exposed
via `GET /vault/logs`.

### Storage layout

```
storage/vault/
  encrypted/{image|video|audio|document|note}/YYYY/MM/<uuid>.bin  (ciphertext)
  thumbnails/YYYY/MM/<uuid>.jpg                                    (encrypted)
  temp/                                                            (plaintext, deleted after encrypt)
```

Thumbnails are **also encrypted** (zero plaintext at rest) and streamed via
`GET /vault/thumbnail/{id}` for the grid.

### Frontend

- **Vault Home** (stats, folders, recent grid, unlock/lock), **Folder View**,
  **Item Viewer** (decrypt-on-fetch blob preview), **Upload** (client-side
  compression + lock toggle + folder picker), **Unlock/PIN** screen, and the
  **Audit log** screen.
- Gamification: vault uploads award XP and unlock the **"Vault Curator"**
  badge.

## 12. Notifications & Engagement Engine (Phase 9)

The retention backbone — an event-driven **Emberlyn Engagement Engine (AEE)**
that listens to every module, triggers notifications and powers habit loops.

### Architecture

```
Modules → Event Bus (EventDispatcher) → Rule Engine → Queue → Delivery → Devices
```

- **Event-driven:** `message_sent`, `mood_updated`, `memory_created`,
  `task_completed`, `expense_added`, `vault_accessed` fire from their
  controllers into `EventDispatcher::dispatch()`.
- **Rule engine:** seeded `notification_rules` evaluate conditions
  (e.g. `IF mood_updated AND mood = sad THEN send support`) and enqueue.
- **Queue:** `notification_queue` feeds a CLI worker
  (`php backend/bin/worker.php`) that delivers in-app + FCM push with
  retries and atomic claim (horizontal scaling ready).

### Notification types

System (login/security), Emotional (support, memory days), Activity (new
message, task, finance), AI (insights, date ideas) and Engagement (streaks,
inactivity, reactivation). Templates live in `config('engagement.templates')`
and render `{placeholders}` (`TemplateEngine`).

### Engagement Engine

- **Streaks:** chat / mood / memory / task / engagement, recomputed from real
  activity into `engagement_streaks`; milestones (7/14/30) award XP + a
  celebration notification.
- **Nudges:** inactivity (>24h), no chat (>2d with a conversation starter),
  anniversary countdown — surfaced in the dashboard and enqueued by the
  worker's re-engagement pass.
- **Score:** a 0–100 daily engagement score from streaks + activity.

### Reminders & preferences

- User-scheduled reminders (`scheduled_reminders`) fan out to both partners.
- Per-category × per-channel preferences + a do-not-disturb mode, with a
  daily per-user cap to stay anti-spam.

### Push (FCM)

Device tokens are stored and refreshed (`device_tokens`); push is additive
and optional (`FCM_ENABLED`). In-app notifications always work.

## 13. Analytics, Monetization & Launch (Phase 10)

The final phase — a scalable, revenue-generating, launch-ready platform.

### Analytics platform

- `analytics_events` raw stream (login, register, pair_created, message_sent,
  memory_created, mood_logged, task_completed, ai_used, vault_upload,
  subscription_purchased) fed from every module.
- `analytics_daily_metrics` snapshots DAU/WAU/MAU, registrations, activations,
  retention (D30), revenue and per-feature counts — computed by
  `bin/snapshot.php` (cron) and served to the admin dashboard.
- In-app `Analytics` screen shows the couple's own life-in-numbers.

### Monetization

- **Plans:** Free (chat/moments/mood/planner) · **Premium** ($4.99/mo or
  $39.99/yr: AI, Vault, analytics, finance reports, themes, priority) ·
  **Premium Plus** (future: family, AI power, cloud upgrades). Seeded in
  `subscription_plans`.
- **Subscriptions:** `subscriptions` + `payments` ledger; `SubscriptionService`
  (subscribe/cancel/renew) and `FeatureGate` — centralized entitlement checks.
  Gating is config-flag controlled (`MONETIZATION_GATING`) so dev stays open.
- **Payments:** provider-agnostic `PaymentService` with a mock provider that
  completes instantly; Paystack/Flutterwave/Stripe/Apple/Google plug in per
  provider class (webhook + idempotent references).
- **Referrals:** unique per-user code, fraud guards (no self-referral,
  one attribution, pending cap), and rewards of premium days + XP once the
  referred couple activates (`ReferralService`).

### Admin panel (API)

`AdminController` (role-gated): dashboard (DAU/WAU/MAU/revenue/retention),
user search + suspend, AI/vault/finance monitoring, admin audit log.

### Operations

- `deploy/nginx.conf`, `deploy/backup.sh`, `deploy/restore.sh`
- `.github/workflows/ci.yml` (PHP lint + smoke tests + TS typecheck + staging
  deploy)
- `docs/LAUNCH.md` — monitoring, DR, app-store checklist, performance and
  scalability roadmap (1M → 10M users)

## 14. Admin Platform — Core, Auth & RBAC (Phase 11)

The secure foundation of the web-based Emberlyn Administration Platform.

### Architecture

```
Admin Web Panel (manage/ — HTML + Tailwind + Alpine.js)
        ↓
Admin API Layer (/admin/* — Core PHP)
        ↓
AdminAuthService + PermissionService (RBAC)
        ↓
Business modules (Phases 12–15)
```

- **Separate admin identity:** `admin_users` table (independent from mobile users),
  own JWT (`scope=admin`), own session table with IP/user-agent fingerprints.
- **RBAC:** 8 seeded roles (Super Admin, Platform Admin, Support Agent, Finance
  Manager, Content Moderator, AI Manager, Marketing Manager, Read Only Analyst)
  and 28 granular permissions, with a permission engine that unions roles and
  bypasses checks for `super_admin`.
- **MFA-ready:** `mfa_enabled`/`mfa_secret` columns and reset-token JWT plumbing;
  TOTP/email-OTP rollout comes in a later phase.
- **Sessions:** view own/all sessions, terminate any session; 30-min inactivity
  timeout; fingerprint-change detection logged as a security event.
- **Security center:** failed logins, lockouts, password resets, IP changes,
  permission-denied attempts → `admin_security_events` with severity + alerts.
- **Audit trail:** every admin action → `admin_activity_logs` (admin, action,
  target, metadata, IP, time).

### Web panel (`manage/`)

Static HTML + Tailwind + Alpine.js pages: Login, Forgot/Reset Password,
Dashboard, Roles, Permissions, Sessions, Security Center, Audit Logs, Profile.
Shared `assets/admin.js` handles auth guard, permission-aware nav, and the API client.

**Bootstrap a super admin:**

```bash
php backend/bin/admin.php --create-user --name "First Admin" --email admin@emberlyn.example --password <strong>
```

Serve the panel from `manage/` (e.g. `php -S 0.0.0.0:8090 -t manage`); it calls the
admin API on the main backend (default `http://localhost:7000`, override with `?api=`).

---

## 15. Admin Platform — User, Couple, Moderation & Support (Phase 12)

Operational management tools on top of the Phase 11 RBAC foundation, modeled after
the trust & safety consoles of Facebook/Instagram/Discord/Reddit. Every action is
permission-gated and written to the admin audit log.

### Modules

- **User management** — search/filter users (name, email, status, verified, signup
  window), full profile with activity counters across modules, subscription and pair
  info, plus actions: suspend (ban + revoke all sessions), reactivate, soft-delete,
  verify, force-logout, and issuing a user password-reset token.
- **Couple management** — search/filter pairs, profile with per-module metrics
  (messages, memories, moods, tasks, expenses, vault items, AI messages),
  subscription and engagement score, plus actions: suspend (with reason), unpair,
  restore.
- **Content moderation** — a queue view combining open reports and recent moderation
  history; actions (`approve`, `hide`, `remove`, `flag`, `escalate`, `restore`)
  are recorded and `remove` physically deletes messages/moments/comments.
- **Abuse reporting** — mobile users submit reports (`POST /reports/create`);
  admins triage, assign and update status.
- **Support tickets** — mobile users create tickets and add messages
  (`POST /support/tickets`, `POST /support/tickets/{id}/messages`); admins reply,
  re-assign, change priority and status from the panel.
- **Investigation cases** — escalate reports/moderation actions into cases with a
  type, related entity, assigned admin and status flow (open → investigating →
  resolved → archived).
- **Admin notes** — internal/public notes attachable to any entity (user, couple,
  case) with full audit logging.

### Schema (migration `012_operations.sql`)

- `users`: `is_verified`, `deleted_at` (soft delete).
- `pairs`: `admin_suspended`, `admin_suspended_at`, `admin_suspended_reason`.
- `support_tickets` / `support_ticket_messages` — user tickets with admin replies.
- `abuse_reports` — reports with entity-type/id, reason, triage status.
- `moderation_actions` — every approve/hide/remove/flag/escalate/restore action.
- `investigation_cases` — escalated investigations with assigned admins.
- `admin_notes` — internal/public notes on any target.

### Admin endpoints (all `AdminAuthMiddleware` + RBAC)

| Method | Endpoint | Purpose | Permission |
|--------|----------|---------|-----------|
| GET | `/admin/users` | Search users | `users.view` |
| GET | `/admin/users/{id}` | Full user profile | `users.view` |
| PUT | `/admin/users/suspend` | Suspend + revoke sessions | `users.delete` |
| PUT | `/admin/users/reactivate` | Reactivate | `users.edit` |
| POST | `/admin/users/force-logout` | Revoke all sessions | `users.delete` |
| PUT | `/admin/users/verify` | Toggle verified | `users.edit` |
| POST | `/admin/users/reset-link` | Issue reset token | `users.edit` |
| GET | `/admin/couples` | Search couples | `couples.view` |
| GET | `/admin/couples/{id}` | Couple profile + metrics | `couples.view` |
| PUT | `/admin/couples/suspend` | Suspend couple | `couples.edit` |
| PUT | `/admin/couples/unpair` | End pairing | `couples.edit` |
| PUT | `/admin/couples/restore` | Restore couple | `couples.edit` |
| GET | `/admin/moderation/queue` | Reports + history | `content.moderation` |
| POST | `/admin/moderation/action` | Apply moderation action | `content.moderation` |
| GET | `/admin/reports` | List reports | `content.moderation` |
| GET | `/admin/reports/{id}` | Report detail | `content.moderation` |
| PUT | `/admin/reports/update-status` | Triage report | `content.moderation` |
| GET | `/admin/tickets` | List tickets | `support.manage` |
| GET | `/admin/tickets/{id}` | Ticket + thread | `support.manage` |
| POST | `/admin/tickets/respond` | Reply to ticket | `support.manage` |
| PUT | `/admin/tickets/update-status` | Status/priority/assign | `support.manage` |
| GET | `/admin/cases` | List cases | `content.moderation` |
| GET | `/admin/cases/{id}` | Case + history + notes | `content.moderation` |
| POST | `/admin/cases/create` | Create case | `content.moderation` |
| PUT | `/admin/cases/update` | Update status/assignee | `content.moderation` |
| GET | `/admin/notes` | Notes for target | `content.moderation` |
| POST | `/admin/notes/create` | Add note | `content.moderation` |

### Mobile ingest endpoints (`AuthMiddleware`)

| Method | Endpoint | Purpose |
|--------|----------|---------|
| POST | `/reports/create` | User submits an abuse report |
| POST | `/support/tickets` | User opens a support ticket |
| POST | `/support/tickets/{id}/messages` | User adds a message (owns ticket) |

### Web panel (`manage/`)

New pages: Users (`users.html`), User detail (`user.html`), Couples (`couples.html`),
Couple detail (`couple.html`), Moderation queue (`moderation.html`), Reports
(`reports.html`), Support tickets (`support.html`), Investigation Cases
(`cases.html`). The sidebar in `assets/admin.js` is permission-aware, so each page
only appears for roles holding the matching permission.

### Phase 12 security

- **Permission-gated everywhere:** every admin controller calls
  `PermissionService::requirePermission()` before acting (`users.view/edit/delete`,
  `couples.view/edit`, `content.moderation`, `support.manage`).
- **Audited:** suspend, reactivate, verify, reset-link, force-logout, couple actions,
  moderation actions, report triage, ticket replies, case updates and note creation
  all write to `admin_activity_logs` with admin id, target and IP.
- **Soft-delete safety:** suspending/soft-deleting revokes all of a user's sessions
  via the mobile `Session::revokeAllForUser`; moderating a message deletes only that
  message row (partner chat history preserved elsewhere).
- **Ownership checks on ingest:** mobile ticket replies re-verify
  `SupportTicket::belongsToUser()` before appending.
- **Rate limited:** mobile report/ticket creation is rate-limited per IP.

---

## 16. Analytics, BI & Growth Intelligence (Phase 13)

The intelligence layer: a Mixpanel/Amplitude/Datadog/Metabase-style analytics
platform inside the admin panel. Built on the Phase 10 event stream + daily
metrics, adding sessions, cohorts, retention, revenue math, a reporting engine
and a drag-and-drop custom dashboard builder.

### Architecture

```
Mobile App / server events
        ↓
AnalyticsIngestionService (validated event catalog + sessions)
        ↓
analytics_events / analytics_sessions (raw)
        ↓
MetricsAggregationService + RetentionEngineService (daily/period aggregates)
        ↓
analytics_daily_metrics / analytics_period_metrics / analytics_retention
        ↓
Executive · Product · User · Revenue · Retention · Cohorts · Reports · Dashboards
```

### Event tracking

- **Universal event catalog** (`config analytics.event_catalog`) with per-category
  allowed events: auth (register/login/logout/pair_created), chat, moments, mood,
  planner, finance, AI, vault, subscription. Unknown events are rejected by the
  admin ingest endpoint.
- **Sessions:** `POST /analytics/session` / `POST /analytics/session/end` record
  device, OS, app version and country for duration + breakdown analytics.
- **Admin ingest:** `POST /admin/analytics/event` lets ops track server-side events.

### Executive dashboard

Growth (total users/couples, active couples, new registrations), revenue
(MRR/ARR/growth), engagement (DAU/WAU/MAU/stickiness) and retention (D1/D7/D30/D90).

### Revenue analytics

MRR, ARR, ARPU, LTV, churn rate, conversion rate, refund rate, revenue growth,
monthly comparisons and MRR/ARR series — computed live from subscriptions and
completed payments.

### Retention & cohorts

`RetentionEngineService` computes day-N curves per cohort (from the raw event
stream) into `analytics_retention`; `CohortAnalysisService` builds monthly
registration cohorts and plan cohorts with engagement + monetization per cohort.
Retention curves, heatmaps and cohort tables render in the panel.

### Reporting engine

`ReportingService` generates executive/growth/revenue/retention/product reports
as **CSV, XLSX (pure-PHP OOXML) or PDF (pure-PHP)** with no external libraries.
Reports are recorded in `analytics_reports` and downloadable from the panel.

### Custom dashboards

`DashboardService` + `analytics_dashboards`/`analytics_dashboard_widgets` let
admins create, share and render custom dashboards from a library of widget
metrics (KPI cards, line/bar/pie charts, tables).

### Schema (migration `013_analytics_bi.sql`)

- `analytics_sessions` — device/os/version/country + duration.
- `analytics_cohorts` + `analytics_retention` — cohorts and precomputed curves.
- `analytics_period_metrics` — weekly/monthly/quarterly/annual rollups.
- `analytics_reports` — generated report ledger (csv/xlsx/pdf).
- `analytics_dashboards` + `analytics_dashboard_widgets` — custom dashboards.
- New RBAC permission `analytics.manage` granted to platform/finance/marketing/AI/analyst roles.

### Admin endpoints (all `AdminAuthMiddleware` + RBAC)

| Method | Endpoint | Purpose | Permission |
|--------|----------|---------|-----------|
| POST | `/admin/analytics/event` | Track a server-side event | `analytics.view` |
| GET | `/admin/analytics/overview` | Executive + feature + funnel overview | `analytics.view` |
| GET | `/admin/analytics/growth` | Executive dashboard payload | `analytics.view` |
| GET | `/admin/analytics/product` | Feature usage, engagement, funnel | `analytics.view` |
| GET | `/admin/analytics/users` | Growth, geo, device, OS, version | `analytics.view` |
| GET | `/admin/revenue` | Full revenue dashboard | `analytics.view` |
| GET | `/admin/revenue/mrr` | MRR series | `analytics.view` |
| GET | `/admin/revenue/arr` | ARR series | `analytics.view` |
| GET | `/admin/retention` | Retention curves + heatmap + D1/D7/D30/D90 | `analytics.view` |
| GET | `/admin/cohorts` | Cohort table (engagement + monetization) | `analytics.view` |
| POST | `/admin/cohorts/compute` | (Re)compute retention | `analytics.manage` |
| POST | `/admin/cohorts/create` | Create a cohort | `analytics.manage` |
| GET | `/admin/analytics/reports` | List generated reports | `reports.export` |
| POST | `/admin/analytics/reports/generate` | Generate CSV/XLSX/PDF | `reports.export` |
| GET | `/admin/analytics/reports/download` | Download a report file | `reports.export` |
| GET | `/admin/dashboards` | List dashboards | `analytics.view` |
| GET | `/admin/dashboards/{id}` | Dashboard + widgets | `analytics.view` |
| POST | `/admin/dashboards/create` | Create dashboard | `analytics.manage` |
| PUT | `/admin/dashboards/update` | Update dashboard | `analytics.manage` |
| DELETE | `/admin/dashboards/delete` | Delete dashboard | `analytics.manage` |
| POST | `/admin/dashboards/widget` | Add widget | `analytics.manage` |
| DELETE | `/admin/dashboards/widget/{id}` | Remove widget | `analytics.manage` |
| GET | `/admin/dashboards/{id}/widget-data` | Resolve widget data | `analytics.view` |

> Note: the Phase 13 report engine lives under `/admin/analytics/reports` so it
> doesn't collide with the Phase 12 abuse-reports endpoint (`/admin/reports`).

### Mobile ingest endpoints (`AuthMiddleware`)

| Method | Endpoint | Purpose |
|--------|----------|---------|
| POST | `/analytics/session` | Start a session (device/os/version/country) |
| POST | `/analytics/session/end` | End a session |

### Web panel (`manage/`)

New pages: Executive (`analytics.html`), Product (`product.html`), User Analytics
(`user-analytics.html`), Revenue (`revenue.html`), Retention (`retention.html`),
Cohorts (`cohorts.html`), Report Center (`reporting.html`), Custom Dashboards
(`dashboards.html`). `assets/admin.js` gained lightweight SVG chart helpers
(line/bar/pie/funnel/heatmap) so no chart library is needed.

### Scheduled BI jobs

```bash
php backend/bin/analytics.php --rollup --monthly
php backend/bin/analytics.php --retention --months 12
```

### Phase 13 security

- **Permission-gated:** dashboards/report generation require `analytics.manage`;
  exports require `reports.export`; views require `analytics.view`.
- **Audited:** dashboard create/update/delete, widget add/remove, retention
  recompute, cohort create and report generate/download all log to the audit trail.
- **Defense in depth:** analytics endpoints cap returned rows (`analytics.max_rows`)
  and export paths live under `storage/analytics/reports` (never web-served).

---

## 17. Finance, Revenue & Monetization Control (Phase 14)

The financial backbone: a full SaaS billing engine + revenue operations layer
built on the Phase 10 monetization foundation (plans, subscriptions, payments,
gating). Think Stripe Billing / Paystack / Paddle dashboards combined.

### Architecture

```
Mobile App / Admin Billing API
        ↓
BillingService (subscription lifecycle, proration, retries)
        ↓
PaymentGatewayService (mock | paystack | flutterwave | stripe)
        ↓
Payment + Ledger + Invoice + Refund side effects
        ↓
RevenueAnalyticsService / FraudDetectionService
        ↓
Billing · Subscriptions · Payments · Invoices · Refunds · Fraud · Plans · Entitlements
```

### Subscription engine

- Plans: Free / Premium / Premium Plus (future-ready) with `billing_cycle`
  (monthly/yearly) and `auto_renew`; states `trialing → active → past_due →
  cancelled | expired | suspended`; trial window; cancellation keeps access to
  the end of the paid period (auto_renew=0).
- **Upgrade/downgrade with proration:** upgrades charge a prorated delta;
  downgrades post a ledger credit; mid-cycle plan changes keep the expiry.

### Payment gateway layer

- `PaymentGatewayService` abstracts Paystack (primary for Nigeria), Flutterwave,
  Stripe (global), plus mock for dev. Real checkouts return a hosted URL;
  `mock` completes instantly. Webhooks verify `sha512(secret+body)` signatures,
  map gateway events (success/failure/refund/chargeback) idempotently by
  transaction reference, and drive subscription outcomes.
- **PCI-safe:** no card data is ever stored — only provider references.

### Billing engine

- `BillingService::processRenewals()` renews due auto-renew subscriptions and
  `processRetries()` runs dunning (3 retries at 3/5/7 days → `past_due`).
  Every financial event writes a `billing_events` audit row + `revenue_ledger`
  entry (signed accounting).

### Invoices & refunds

- `InvoiceService` issues a numbered invoice per cycle (tax-ready) with a
  pure-PHP PDF download. `RefundService` supports full/partial refunds with an
  approve→process workflow; processed refunds mark the payment + invoice
  refunded and post a negative ledger entry.

### Feature entitlements & fraud

- `EntitlementService` computes effective features = plan features overlaid with
  per-couple admin overrides (grant/deny + expiry) on top of `FeatureGate`.
- `FraudDetectionService` flags multi-account, payment-frequency, failed-payment,
  refund-pattern and IP-mismatch signals into `fraud_events` for triage.

### Schema (migration `014_finance_billing.sql`)

- ALTER `subscriptions`: widened status ENUM (past_due, suspended), `billing_cycle`,
  `auto_renew`, `trial_ends_at`, `cancelled_at`, `past_due_retries`.
- New tables: `invoices`, `refunds`, `billing_events`, `revenue_ledger`,
  `payment_retries`, `fraud_events`, `entitlements`.
- New RBAC permissions: `billing.manage`, `refunds.manage`, `entitlements.manage`,
  `fraud.view` (granted to platform_admin + finance_manager).

### Admin endpoints (all `AdminAuthMiddleware` + RBAC)

| Method | Endpoint | Purpose | Permission |
|--------|----------|---------|-----------|
| GET | `/admin/billing` | Billing dashboard | `billing.manage` |
| POST | `/admin/billing/run` | Run renewals/retries | `billing.manage` |
| GET | `/admin/billing/events` | Billing audit events | `billing.manage` |
| GET | `/admin/subscriptions` | List subscriptions | `subscriptions.view` |
| POST | `/admin/subscriptions/create` | Create subscription | `subscriptions.manage` |
| PUT | `/admin/subscriptions/update` | Update status/plan/cycle | `subscriptions.manage` |
| GET | `/admin/plans` | List plans | `subscriptions.view` |
| POST | `/admin/plans/create` | Create plan | `subscriptions.manage` |
| PUT | `/admin/plans/update` | Update plan | `subscriptions.manage` |
| PUT | `/admin/plans/toggle` | Activate/deactivate plan | `subscriptions.manage` |
| GET | `/admin/payments` | List payments | `payments.view` |
| POST | `/admin/payments/verify` | Verify a payment | `payments.manage` |
| POST | `/admin/payments/flag-fraud` | Run fraud signals | `fraud.view` |
| GET | `/admin/invoices` | List invoices | `finance.view` |
| GET | `/admin/invoices/{id}` | Invoice detail | `finance.view` |
| GET | `/admin/invoices/{id}/download` | Download invoice PDF | `reports.export` |
| POST | `/admin/invoices/generate` | Generate invoice | `billing.manage` |
| GET | `/admin/refunds` | List refunds | `refunds.manage` |
| POST | `/admin/refunds/create` | Create refund | `refunds.manage` |
| POST | `/admin/refunds/{id}/approve` | Approve + process refund | `refunds.manage` |
| POST | `/admin/refunds/{id}/reject` | Reject refund | `refunds.manage` |
| GET | `/admin/revenue/ledger` | Revenue ledger | `finance.view` |
| GET | `/admin/fraud` | Fraud signals + dashboard | `fraud.view` |
| PUT | `/admin/fraud/{id}/status` | Triage fraud event | `fraud.view` |
| GET | `/admin/entitlements` | Entitlement overrides | `entitlements.manage` |
| GET | `/admin/entitlements/couple` | Effective features for couple | `entitlements.manage` |
| POST | `/admin/entitlements/update` | Grant/deny feature override | `entitlements.manage` |
| DELETE | `/admin/entitlements/clear` | Clear override | `entitlements.manage` |

### Webhook endpoint (mobile/gateway)

| Method | Endpoint | Purpose |
|--------|----------|---------|
| POST | `/payments/webhook` | Secure gateway webhook (signature-verified) |

### Scheduled billing worker

```bash
php backend/bin/billing.php --renewals
php backend/bin/billing.php --retries
```

### Web panel (`manage/`)

New pages: Billing (`billing.html`), Subscriptions (`subscriptions.html`),
Payments (`payments.html`), Invoices (`invoices.html`), Refund Center
(`refunds.html`), Fraud (`fraud.html`), Pricing Plans (`plans.html`),
Entitlements (`entitlements.html`).

### Phase 14 security & compliance

- **PCI-safe:** card data never touches our servers — only provider references.
- **Webhook validation:** signature verification, replay-safe by unique
  transaction reference, rate-limited.
- **Financial audit:** every billing/payment/refund/entitlement action is logged
  to `billing_events` + `admin_activity_logs`; the revenue ledger is signed and
  immutable-by-design (append-only entries).
- **RBAC:** granular permissions gate every admin finance endpoint; super_admin
  bypasses.

---

## 18. AI Operations & Platform Control Center (Phase 15)

The final layer — the "brain and nervous system" of Emberlyn. A unified control
plane (think Datadog + AWS Control Tower + an AI ops dashboard) for observing,
governing and operating the entire platform.

### Architecture

```
Mobile App / services
        ↓  (AIUsageService mirrors every AI call into ai_usage_logs)
AIOpsService · CostControlService · MonitoringService · AlertService
        ↓
ai_usage_logs · system_metrics · feature_flags · incidents · system_logs · queue_jobs
        ↓
HealthScoreService → 0–100 health · incidents · alerts · flag rollouts
        ↓
AI Ops · Health · Infra · Queue · Flags · Incidents · Logs (manage/ pages)
```

### AI operations control

- Every AI request is mirrored into `ai_usage_logs` (feature, model, tokens,
  cost, response time, status) automatically via `AIUsageService::record` —
  zero controller changes needed.
- **Cost governance** (`CostControlService`): cost per 1K tokens per model;
  when daily spend exceeds the threshold, switches to the cheaper fallback
  model via a feature-flag override.
- **Circuit breakers** (`AIOpsService::circuitOpen`): error/timeout bursts trip
  and cooldown; **model switching** via `/admin/ai-ops/switch-model`; per-feature
  daily usage caps (`withinFeatureCap`).
- `/flags` (mobile) exposes global flags so the app can read runtime toggles.

### Observability & health

- `MonitoringService` snapshots infrastructure (CPU/memory/disk), app metrics
  (error rate), queue backlog and AI errors into `system_metrics`.
- `HealthScoreService` computes a 0–100 health score weighted across API
  uptime, error rate, AI latency, queue backlog and DB performance, plus a
  per-subsystem breakdown and degradation list.
- `AlertService::evaluateAll()` checks thresholds (error rate, latency, AI
  failure spike, queue backlog, payment failure spike, CPU/memory) and can
  auto-create incidents for critical alerts.

### Feature flags

`FeatureFlagService` + `feature_flags` table support global, user, couple and
percentage-rollout scopes (e.g. `AI_CHAT = 100%`, `VAULT = 50%`). Percentage
rollouts use a deterministic hash so each entity is stable.

### Incidents, logs & queues

- `IncidentService` — SEV1–SEV4 lifecycle: detected → acknowledged →
  investigating → resolved → closed, with assignment + postmortem.
- `LogAggregationService` — centralized `system_logs` (app/error/ai/security/
  payment/admin) with search, filters and correlation-id tracing.
- `QueueService` — monitors the generic `queue_jobs` ledger (notifications/ai/
  analytics/billing/email), retries failed jobs, worker health.

### Schema (migration `015_ai_ops.sql`)

- `ai_usage_logs` — ops/cost view of every AI request.
- `system_metrics` — time-series (partition-ready on `recorded_at`).
- `feature_flags` — runtime toggles with scope + percentage rollouts.
- `incidents` — severity/status lifecycle with assignment + postmortem.
- `system_logs` — central log aggregation (indexed by type+time, correlation).
- `queue_jobs` — generic job ledger with status/attempts.
- New RBAC permissions: `aiops.view/manage`, `monitoring.view`, `logs.view`,
  `incidents.manage`.

### Admin endpoints (all `AdminAuthMiddleware` + RBAC)

| Method | Endpoint | Purpose | Permission |
|--------|----------|---------|-----------|
| GET | `/admin/ai-ops/usage` | AI usage dashboard | `aiops.view` |
| GET | `/admin/ai-ops/costs` | Cost breakdown | `aiops.view` |
| POST | `/admin/ai-ops/switch-model` | Switch model tier | `aiops.manage` |
| POST | `/admin/ai-ops/cost-control` | Run cost governance | `aiops.manage` |
| GET | `/admin/system/metrics` | Metric aggregates + series | `monitoring.view` |
| GET | `/admin/system/health` | Health score + subsystems | `monitoring.view` |
| GET | `/admin/system/infrastructure` | CPU/mem/disk/runtime/DB | `monitoring.view` |
| GET | `/admin/flags` | List flags | `feature_flags.manage` |
| POST | `/admin/flags/update` | Set/update flag | `feature_flags.manage` |
| POST | `/admin/flags/seed` | Seed defaults | `feature_flags.manage` |
| GET | `/admin/incidents` | List incidents | `incidents.manage` |
| GET | `/admin/incidents/{id}` | Incident detail | `incidents.manage` |
| POST | `/admin/incidents/create` | Create incident | `incidents.manage` |
| PUT | `/admin/incidents/update` | Update incident | `incidents.manage` |
| GET | `/admin/logs` | List logs | `logs.view` |
| GET | `/admin/logs/search` | Search logs | `logs.view` |
| GET | `/admin/logs/trace` | Trace by correlation id | `logs.view` |
| GET | `/admin/queue` | Queue summary + jobs | `monitoring.view` |
| POST | `/admin/queue/retry` | Retry one job | `monitoring.view` |
| POST | `/admin/queue/retry-failed` | Retry all failed | `monitoring.view` |
| GET | `/admin/monitoring/alerts` | Recent alerts | `monitoring.view` |
| POST | `/admin/monitoring/evaluate` | Evaluate alerts now | `monitoring.view` |
| GET | `/admin/monitoring/health-score` | Lightweight score | `monitoring.view` |

### Mobile endpoint

| Method | Endpoint | Purpose |
|--------|----------|---------|
| GET | `/flags` | Public global feature flags |

### Scheduled ops worker

```bash
php backend/bin/ops.php --metrics
php backend/bin/ops.php --alerts
php backend/bin/ops.php --retention
```

### Web panel (`manage/`)

New pages: AI Ops (`ai-ops.html`), System Health (`health.html`),
Infrastructure (`infra.html`), Queue Monitor (`queue.html`), Feature Flags
(`flags.html`), Incidents (`incidents.html`), Log Explorer (`logs.html`).

### Phase 15 security

- **RBAC:** critical controls (`aiops.manage`, `incidents.manage`) restricted
  to platform_admin + ai_manager; observability read-only (`aiops.view`,
  `monitoring.view`, `logs.view`) for analyst roles.
- **Audited:** every ops action (model switch, cost control, incident create/
  update, queue retry, flag update) logs to `admin_activity_logs`.
- **Log integrity:** `system_logs` are append-only via the service layer;
  retention purging is explicit (metric/log retention days).
- **Incident tamper protection:** status transitions are service-enforced
  (acknowledged/resolved timestamps set once via `COALESCE`).

---

## 19. Setup

### Backend

1. Create the database and tables:

   ```bash
   mysql -u root -p < backend/database/schema.sql
   ```

2. Configure the environment:

   ```bash
   cd backend
   cp .env.example .env   # then edit DB credentials + JWT_SECRET
   ```

3. Run the API (PHP built-in server — docroot is `public/`):

   ```bash
   php -S 0.0.0.0:7000 -t public public/index.php
   ```

   For Apache/Nginx, point the document root at `backend/public/` and rewrite all requests to `index.php`.

### Frontend

1. Install dependencies and align native modules with the SDK:

   ```bash
   cd frontend
   npm install
   npx expo install --fix
   ```

   > **SDK 54:** the project targets Expo SDK 54 (Expo Go for SDK 54). If you open it
   > with an older/newer Expo Go you'll see an SDK mismatch — install the Expo Go that
   > matches SDK 54 (`~54.0.x`, React Native `0.81.5`, React `19.1.0`).

2. Configure the API URL (`cp .env.example .env`):

   - Android emulator → `http://10.0.2.2:7000`
   - iOS simulator → `http://localhost:7000`
   - Physical device → `http://<your-LAN-IP>:7000` (current dev machine: `http://10.77.134.67:7000`)

3. Start the app:

   ```bash
   npm start          # then press a / i / w
   # or
   npx expo run:android
   ```

---

## 20. Security notes (Phase 1)

- **Passwords:** bcrypt via `password_hash()` (cost 12), never stored plaintext; never returned in API payloads.
- **JWT:** manual HS256 (HMAC-SHA256) with `iat`, `exp`, and `jti`. `jti` is stored in `sessions`
  so tokens can be revoked on logout before natural expiry. Signature compared with `hash_equals`.
- **Session tracking:** every login inserts a `sessions` row (jti, token hash, device, IP, expiry).
- **Input validation:** whitelist rules (`required`, `email`, `string`, `min`, `max`, `confirmed`, `in`) before any DB work.
- **Rate limiting:** fixed-window, MySQL-backed. Global per-IP cap + per-route caps on auth + a
  per-user **daily cap on pairing requests** to prevent invite-code brute forcing.
- **Pairing integrity:** each user can hold only one active pair (DB unique keys + app checks),
  requests must target a real invite code, duplicate pending requests are rejected, and the acceptor
  must be the intended recipient.
- **SQL injection:** all queries use PDO prepared statements.
- **Secrets:** JWT secret, DB credentials live in `.env`, never committed.

### Chat security (Phase 2)

- **Partner-only access:** every chat endpoint re-validates the caller's active pair; a `receiver_id`
  must equal the caller's partner or the request is rejected (no message spoofing, no third-party reads).
- **Media privacy:** files are stored under unguessable random names and streamed only via the
  authenticated `/chat/media/{id}` endpoint after participant verification.
- **Upload validation:** real MIME sniffing (`finfo`), whitelist of mime types, per-kind size caps,
  and `move_uploaded_file` (never user-controlled paths).
- **Input sanitization:** content length capped at 5000 chars; all queries prepared statements.
- **Idempotency:** `client_id` prevents duplicate sends on network retries.

### Moments security (Phase 3)

- **Pair-only scope:** every moments/collections action re-validates the caller's active pair;
  a moment must belong to the caller's pair or it is treated as not found (no cross-couple access).
- **Media privacy:** files live under unguessable random names and stream only through the
  authenticated `/moments/media|thumbnail/{id}` endpoints after pair-membership verification.
- **Upload validation:** `finfo` MIME sniffing, whitelist, per-kind size caps, `move_uploaded_file`.
- **XSS prevention:** comments/captions are length-capped and returned as plain text.
- **Rate limiting:** media uploads, reactions and comments are rate-limited per IP.

### Wellness security (Phase 4)

- **Partner-only:** every wellness endpoint re-validates the caller's active pair; emotional
  data is only ever returned for the caller and their partner.
- **Privacy controls:** `is_private` hides notes from the partner (the mood itself stays visible).
- **Server-side catalog:** `mood_type` is validated against the backend catalog — no free-form input.
- **Rate limiting:** mood/check-in submissions are rate-limited per IP.

### Planner security (Phase 5)

- **Pair-only:** every planner endpoint re-validates the caller's active pair; assignees are
  restricted to the two partners.
- **Input validation:** priorities, statuses, event types, frequencies and recurrence rules are
  whitelisted; dates validated server-side.
- **Attachment URLs:** task attachments point at validated storage paths and are deleted with the task.
- **Rate limiting:** creation endpoints are rate-limited per IP.

### Finance security (Phase 6)

- **Pair-only:** every finance endpoint re-validates the caller's active pair; payer/split users are
  restricted to the two partners.
- **Validated input:** categories, currencies, split types and periods are whitelisted; amounts and
  dates validated server-side.
- **Secure receipts:** uploads go through the MIME-checked `MediaUploader` into a dedicated
  `finance/receipts` context; stored URLs are deleted with the expense.
- **Reports are pair-scoped:** cached reports are keyed by (pair, type, period).

### AI security (Phase 7)

- **Pair-only:** every AI endpoint re-validates the caller's active pair; conversations,
  memories, insights and usage are strictly pair-scoped.
- **Prompt-injection protection:** heuristic detection rejects system-override attempts;
  system prompts are hardened to never reveal instructions or platform internals.
- **PII redaction:** emails, phone numbers, JWT/API-key shaped strings are redacted before
  they reach a model or are persisted.
- **No secrets to the model:** passwords and auth data are never part of any context payload.
- **Usage budgets:** a per-pair hourly request limit (AI rate limit) prevents abuse of free tiers.
- **Encrypted-ready storage:** memory/context tables are designed for column-level encryption
  in the Vault phase (Phase 8).

### Vault security (Phase 8)

- **Zero-trust:** no direct file access; every request passes JWT → couple check → vault
  permission → decryption.
- **Encryption at rest:** AES-256-GCM with per-couple wrapped master keys, per-file derived
  keys, random IVs and row-bound AAD (anti-swap).
- **Fail-closed key management:** missing `VAULT_KEK` disables the vault (503).
- **Path traversal defense:** every stored path is realpath-checked to stay inside the vault root.
- **PIN only as bcrypt hash;** biometrics never stored server-side; short-lived unlock tokens.
- **Full audit trail** incl. failed (`denied`) access attempts.
- **No original filenames** are persisted or exposed (UUID names + sanitized headers).

### Engagement security (Phase 9)

- **Pair-only:** every notification/engagement endpoint re-validates the caller's active pair;
  notifications are per-user, couple-scoped, and never leak to third parties.
- **Anti-spam:** a per-user daily notification cap plus per-category/per-channel preferences
  (incl. do-not-disturb) enforce restraint by default.
- **Secure payloads:** notification data is JSON-encoded server-side; templates render plain
  text (no HTML/script injection into the app).
- **Rate limiting:** event triggers and device registration are rate-limited per IP.
- **Push privacy:** push bodies come from server templates only — raw user content is never
  placed in push payloads.

### Monetization security (Phase 10)

- **Role-gated admin:** every `/admin/*` endpoint requires `users.role = admin` and is audited
  in `admin_logs`.
- **Entitlements are server-side:** `FeatureGate` derives access from the couple's active
  subscription — never from client flags.
- **Payments:** idempotent provider references, webhook-secret verification, and a ledger that
  never trusts client claims; amounts come from server-side plan pricing.
- **Referral fraud guards:** no self-referral, one attribution per user, pending-reward cap.

### Admin platform security (Phase 11)

- **Dedicated admin identity:** separate `admin_users` table and JWT scope — mobile user tokens
  can never authenticate to `/admin/*` and vice-versa.
- **RBAC enforcement server-side:** every admin controller calls
  `PermissionService::requirePermission()`; the client only hides UI.
- **Session hardening:** token hash stored (never raw JWT), IP + user-agent fingerprinting,
  inactivity timeout, revocation, and fingerprint-change → security event.
- **Brute-force protection:** per-IP rate limiting + account lockout after failed logins.
- **Password resets:** signed short-lived JWT tokens with expiry; never reveals whether an
  email exists.
- **Full audit trail** of admin actions and security events, plus permission-denied logging.

---

## 21. Roadmap

### Mobile platform (Phases 1–10)

1. ✅ **Core architecture + auth**
2. ✅ **Chat system**
3. ✅ **Moments & Memory Timeline**
4. ✅ **Mood Tracking & Emotional Wellness**
5. ✅ **Shared Planner & Life Management**
6. ✅ **Couple Finance & Shared Money**
7. ✅ **AI Assistant & Relationship Intelligence**
8. ✅ **Vault — Private Secure Storage**
9. ✅ **Notifications & Engagement Engine**
10. ✅ **Analytics, Monetization & Launch Readiness**

### Admin platform (Phases 11–15)

11. ✅ **Admin Core, Authentication & Role Management** (this phase)
12. ✅ **User, Couple & Content Management**
13. ✅ **Analytics, BI & Growth Intelligence**
14. ✅ **Finance, Revenue & Monetization**
15. ✅ **AI Operations & Platform Control Center** (this phase — admin platform complete)

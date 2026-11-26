# EDUVERSE — Parent Portal & Telegram Architecture

> **Scope:** Initial parent/Telegram behavior proposal | **Status:** Draft for review; consent and delivery rules need approval

---

## 1. Parent Portal Overview

The parent portal gives guardians visibility into their children's education — without granting access to course content. Parents see **aggregated data only**.

### Parent Dashboard Data Sources

| Data | Source Module | API |
|---|---|---|
| Child progress | Learning Engine | `GET /parent/children/{id}/progress` |
| Test/quiz results | Assessment Engine | `GET /parent/children/{id}/results` |
| Attendance records | Attendance | `GET /parent/children/{id}/attendance` |
| Homework status | Assessment Engine | `GET /parent/children/{id}/homework` |
| Upcoming lessons | Scheduling | `GET /parent/children/{id}/timetable` |
| Weekly reports | Parent Management | `GET /parent/children/{id}/report/weekly` |

---

## 2. Parent-Child Linking Flow

```
Guardian Account (identity and guardian-verification policy approved)
     │
     ▼
POST /api/v1/parent/children/link-requests
{ invitation_code: "...", relationship: "mother" }
     │
     ▼
Server validates a short-lived invitation/verification challenge
     │
     ▼
Guardian/child or authorized center completes the approved consent check
     │
     ▼
An authorized participant confirms the pending relationship
     │
     ▼
parent_child_links { status: 'active', verified_at: now() }
     │
     ▼
Parent can now see child's data
```

> [!IMPORTANT]
> Parent can only see data for **verified, active linked children**. The link must be approved before any data is visible. Do not reveal whether an arbitrary phone number belongs to a student; legal guardian verification and minor-consent requirements remain open decisions.

---

## 3. Notification Events Sent to Parents

| Event | Trigger | Channel |
|---|---|---|
| Lesson reminder | 30 min before scheduled session | Telegram + In-app |
| Attendance marked | After each session | Telegram |
| Absent alert | When student marked absent | Telegram (high priority) |
| Homework assigned | New homework posted | Telegram + In-app |
| Homework graded | Teacher grades submission | Telegram + In-app |
| Test result | Assessment graded | Telegram + In-app |
| Weekly progress report | Every Sunday 09:00 | Telegram + Email |
| Course completion | Student completes course | Telegram + In-app |

---

## 4. Event-Driven Notification Architecture

```
Controller → Service → Event (dispatch)
                              │
                    ┌─────────┴───────────┐
                    │                     │
              Sync Listener          Async Listener (queued)
         (critical actions)       (notification dispatch)
                                         │
                              NotificationDispatcher
                                         │
                         ┌───────────────┼───────────────┐
                         │               │               │
                   TelegramChannel   SmsChannel     InAppChannel
```

**Rule:** Notifications are **never dispatched directly from controllers**. Controllers call services, services fire events, listeners handle notifications asynchronously.

---

## 5. Telegram Bot Architecture

### Account Linking Flow

```
1. User requests link token:
   POST /api/v1/telegram/link/generate
   → Returns a high-entropy one-time token and expiry once
   → Store only a token verifier/hash with expiry and one-time-use state

2. User opens Telegram, messages the bot:
   /start abc123xyz

3. Bot webhook fires:
   POST /api/v1/telegram/webhook (Telegram server → our API)
   - Bot service finds matching token
   - Verifies token not expired and not used
   - Links Telegram chat_id to user
   - Creates telegram_accounts record
   - Marks token as used
   - Bot sends confirmation message to user

4. Future notifications sent to chat_id
```

### Bot Webhook Security

```
Telegram sends requests with X-Telegram-Bot-Api-Secret-Token header
(configured via setWebhook API call with secret_token parameter)

Middleware validates:
  - header matches our configured secret
  - Request is from Telegram IP ranges (optional additional check)
```

---

## 6. Telegram Notification Sending

> Amalga oshirilgan (2026-11-26): `App\Modules\Telegram\Jobs\SendTelegramMessage`.

`Notifier` → `TelegramNotifier` `telegram_messages` ga yozuv qo'yadi (idempotency kaliti noyob) va jobni `afterCommit` bilan navbatga qo'yadi.

| Holat | Ma'nosi |
|---|---|
| `queued` | navbatda |
| `retrying` | vaqtinchalik xato yoki 429, qayta urinadi |
| `sent` | yetkazildi |
| `failed` | barcha urinishlar tugadi — `telegram:retry-failed` qayta qo'yadi |
| `undeliverable` | foydalanuvchi botni bloklagan / chat yo'q — qayta urinilmaydi |
| `skipped` | bot sozlanmagan yoki uzilgan |

Qoidalar:
- Vaqtinchalik xato (tarmoq, 5xx): backoff 10s → 1m → 5m → 15m, jami 5 ta xato, oyna 6 soat (`retryUntil`).
- 429: `parameters.retry_after` soniyadan keyin `release()`, xato sifatida hisoblanmaydi.
- 403 yoki «chat not found»: `undeliverable`, `telegram_accounts.blocked_at` belgilanadi, emaili tasdiqlangan bo'lsa xabar emailga ketadi. Keyingi xabarlar bu ulanishni chetlab o'tadi; `/start` bilan qayta ulanganda `blocked_at` tozalanadi.
- Tezlik: har bir bot uchun sekundiga `TELEGRAM_PER_SECOND` (standart 25) — `RateLimited('telegram')` middleware.
- `attempts`, `last_attempt_at` — har bir xabarda.
- `telegram:retry-failed` (soatlik): `failed` hamda 30 daqiqadan beri o'zgarmagan `queued`/`retrying` xabarlarni (24 soatdan yosh, 15 urinishdan kam) shartli yangilash bilan qayta navbatga qo'yadi.

---

## 7. Notification Preferences

Users (and parents) control which notifications they receive per channel:

```json
{
  "lesson_reminder": {
    "telegram": true,
    "sms": false,
    "in_app": true
  },
  "attendance_alert": {
    "telegram": true,
    "sms": true,
    "in_app": true
  },
  "weekly_report": {
    "telegram": true,
    "email": true
  }
}
```

Stored in `notification_preferences` table. The `NotificationDispatcher` checks preferences before dispatching.

---

## 8. Weekly Report Generation

> Amalga oshirilgan (2026-11-26): `App\Modules\Parents\Services\WeeklyReports`, buyruq `eduverse:weekly-reports [--date=YYYY-MM-DD]`.

```
Cron: har yakshanba WEEKLY_REPORT_TIME (19:00) REPORT_TIMEZONE (Asia/Tashkent) bo'yicha
  → har bir faol ota-ona–farzand bog'lanishi × farzand o'qiydigan har bir markaz uchun bitta xabar
```

Hafta — dushanba 00:00 dan keyingi dushanbagacha (hisobot vaqt zonasida). Xabarda:
- Davomat: kelgan (present+late) / jami belgilangan darslar, holatlar bo'yicha.
- Shu hafta baholangan topshiriqlar: ball / maksimal.
- Topshirilmagan, muddati hozirdan keyingi hafta oxirigacha bo'lgan vazifalar.
- Shu hafta yakunlangan video darslar soni.

Faoliyat bo'lmagan markaz uchun xabar yuborilmaydi. Yetkazish — `Notifier` (sayt ichida + markaz boti/platforma boti, bo'lmasa email).
Idempotency kaliti `weekly-report-{link}-{tenant}-{ISO hafta}` — qayta ishga tushirish xavfsiz. O'chirish: `WEEKLY_REPORTS_ENABLED=false`.

---

## 9. Scheduled Reminders

Lesson reminders use a scheduled job, NOT real-time event listening:

```
Daily cron at 00:00:
  → Fetch all schedule_sessions for tomorrow
  → For each session:
    - Find enrolled students
    - Find parents of enrolled students (via parent_child_links)
    - Dispatch SendLessonReminder jobs with delay:
      * 24h before: "Reminder: lesson tomorrow at {time}"
      * 1h before: "Your lesson starts in 1 hour"
      * 30min before: "Lesson starting soon!"
```

---

## 10. Guardian Verification for Independent Students

If a student is under 18 and sets up parent linking:
1. Parent receives OTP verification
2. Parent must confirm they are the legal guardian
3. `parent_child_links.relationship` is recorded
4. For accounts flagged as minor, parent approval may be required for certain actions (configurable per tenant)

This is a business rule, not a legal enforcement — the platform records consent but does not verify identity documents in v1.

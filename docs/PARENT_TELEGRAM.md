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

```php
// Job: SendTelegramNotification
class SendTelegramNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;
    public int $backoff = 60; // seconds between retries

    public function handle(TelegramBotService $bot): void
    {
        // Idempotency check
        if (TelegramMessage::where('idempotency_key', $this->idempotencyKey)->exists()) {
            return; // Already sent
        }

        $result = $bot->sendMessage($this->chatId, $this->text);

        TelegramMessage::create([
            'telegram_account_id' => $this->accountId,
            'chat_id' => $this->chatId,
            'message_text' => $this->text,
            'status' => $result->ok ? 'sent' : 'failed',
            'idempotency_key' => $this->idempotencyKey,
            'attempts' => $this->attempts(),
            'sent_at' => $result->ok ? now() : null,
        ]);

        if (!$result->ok) {
            throw new TelegramSendException($result->description);
        }
    }

    public function failed(\Throwable $e): void
    {
        // Log final failure after all retries exhausted
        Log::error('Telegram notification failed permanently', [...]);
    }
}
```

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

```
Cron: Every Sunday at 08:00 Tashkent time
  → GenerateWeeklyParentReport job dispatched for each active parent

Report includes:
  - Lessons attended this week (attendance count / total)
  - Tests completed + average score
  - Homework submitted count
  - Overall progress per course (% complete)
  - Upcoming lessons next week

Delivery:
  - Formatted Telegram message (with emoji formatting)
  - PDF report attached to email (if email provided)
  - In-app notification with link to full report
```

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

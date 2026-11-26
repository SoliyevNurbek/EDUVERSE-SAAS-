# EDUVERSE — ish holati (resume file)

> Agar kompyuter/svet o'chsa: Claude'ga "PROGRESS.md dan davom et" deng.
> Har bosqich tugagach shu fayl yangilanadi. Oxirgi yangilanish: 2026-11-26.

## Muhit
- PHP: `D:/OSPanel/modules/PHP-8.4/php.exe` (PATH da yo'q)
- Composer: `D:/OSPanel/data/PHP-8.4/default/composer/composer.phar`
- MySQL: OpenServer `mysql-8.4`, DB `eduverse`, root / parolsiz — **OpenServer yoqilgan bo'lishi kerak**
- Node v24, frontend: `eduverse-frontend/` (Vite, :5173, `/api` → :8000 proksi)
- Demo kirish: +998900000001 (platforma admin) … 02 markaz admin, 03 o'qituvchi, 04 o'quvchi, 05 ota-ona, 06 mustaqil o'qituvchi

## Bajarilgan
- [x] Phase 0–5 hujjatlar (`docs/`)
- [x] Backend MVP API — commit `7638065`
- [x] Frontend API ga ulandi (barcha rol sahifalari) — 2026-11-26 commit
- [x] Tekshiruv 2026-11-26: backend 20/20 test, frontend lint+build toza,
      HTTP smoke test (SQLite bilan): OTP, katalog, studio (kurs→bo'lim→YouTube dars→nashr),
      yozilish, progress, ota-ona, admin, platforma, to'lov tasdiqlash, tenantlararo 403 — hammasi ishladi

## TUGADI: To'lov bosqichi (2026-11-26)
Qaror (foydalanuvchi): hozircha to'lov **chek orqali** tekshiriladi; Click/Payme kodi yoziladi, lekin o'chiq (keyin ulanadi).
- [x] B1 migratsiya `2026_11_26_000002`: tenants.payment_instructions; payment_intents.receipt_*; payment_transactions jadvali
- [x] B2 `PaymentSettlement` servisi (idempotent markPaid + PaymentSucceeded event), confirm shu orqali
- [x] B3 Chek: POST/GET `/payments/{id}/receipt` (private disk, jpg/png/webp/pdf ≤5MB, faqat egasi/markaz admini); confirm chek talab qiladi (PAYMENT_REQUIRE_RECEIPT)
- [x] B4 Provider interfeysi + Registry + ClickProvider + PaymeProvider (CLICK_ENABLED/PAYME_ENABLED=false), webhooklar o'chiq bo'lsa 404
- [x] B5 Testlar: PaymentReceiptTest, ClickWebhookTest, PaymeWebhookTest (37/37 o'tdi)
- [x] F1 api.ts: FormData upload + blob yuklab olish
- [x] F2 Kurs sahifasi + O'quvchi to'lovlari: chek yuklash; Markaz admin: chekni ko'rish, sozlamada to'lov rekvizitlari
- [x] F3 lint/build, MySQL'da migrate, smoke test (MySQL bilan), docs, commit

## TUGADI: Davomat va jadval (2026-11-26)
Qarorlar: guruh = `schedules` (aniq o'quvchilar ro'yxati `schedule_students`); haftalik takrorlanish = weekdays + vaqt;
darslar `schedule_sessions` ga oldindan yaratiladi; davomat `attendance_records` (session ga bog'liq);
holatlar present/absent/late/excused; absent/late → ota-onaga Telegram (event+listener);
darsdan 1 soat oldin eslatma (scheduler buyrug'i, reminded_at bilan idempotent).
- [x] S1 migratsiya `2026_11_26_000003` (schedules, schedule_students, schedule_sessions, attendance_records)
- [x] S2 modellar + SessionGenerator servisi
- [x] S3 Staff API: guruh CRUD, ro'yxat, darslar, davomat belgilash, hisobot
- [x] S4 O'quvchi/ota-ona API: jadval + davomat
- [x] S5 Event/listener (Telegram ogohlantirish) + eslatma buyrug'i
- [x] S6 Testlar (shu jumladan tenantlararo)
- [x] F1 Studio: Jadval sahifasi (guruhlar, ro'yxat, davomat belgilash, hisobot)
- [x] F2 O'quvchi va ota-ona sahifalarida jadval + davomat
- [x] F3 lint/build, MySQL migrate, smoke, docs, commit

## HOZIRGI ISH (2026-11-26 boshlandi): Email+Google kirish, markaz botlari, luxury dizayn
Foydalanuvchi talabi: telefon emas — Google va email bilan kirish (to'liq ishlasin); markaz adminlari o'z
Telegram botini ulaydi, o'quvchi/ota-onaga xabar shu bot orqali; dizayn "luxury".
Qaror: baza umumiy qoladi (tenant_id), adminlarga faqat integratsiyalar (bot token shifrlangan) beriladi.
A. Auth
- [x] A1 migratsiya: users.phone nullable, google_id, avatar_url; email_verifications jadvali
- [x] A2 register / email verify / login / forgot / reset / google / auth config endpointlari; telefon OTP o'chiq (AUTH_PHONE_OTP=false)
- [x] A3 telefon o'rniga email: a'zo qo'shish, guruhga o'quvchi, ota-ona bog'lash, markaz egasi
- [x] A4 demo foydalanuvchilarga email+parol (seeder + MySQL), testlar
- [x] A5 frontend: kirish/ro'yxatdan o'tish/parolni tiklash/Google tugmasi
B. Markaz Telegram boti
- [x] B1 migratsiya: tenant_telegram_bots; telegram_accounts/link_tokens/messages ga tenant (bot_key)
- [x] B2 Bot ulash API (getMe tekshiruv, webhook, test xabar), webhook /webhooks/telegram/{tenant}, `telegram:poll` lokal uchun
- [x] B3 Notifier: markaz boti → bo'lmasa platforma boti; barcha chaqiruvlarga tenant
- [x] B4 frontend: Markaz admin → Integratsiyalar; o'quvchi/ota-ona: markaz botlarini ulash
- [x] B5 testlar
C. Luxury dizayn
- [x] C1 dizayn tokenlari, shriftlar, komponentlar
- [x] C2 AppShell, bosh sahifa, kirish sahifasi, kurs kartalari
- [x] C3 lint/build, smoke, docs, commit

D. Senior ko'rik (2026-11-26)
- [x] D1 Google pre-hijack tuzatildi, login limiti, bot holati, README ishga tushirish

E. "Hammasini tuzat" (2026-11-26)
- [x] E1 Serverlarni yoqish, kabinet sahifalarini skrinshotda tekshirish va tuzatish
- [x] E2 Xabarnomalar: sayt ichidagi bildirishnomalar + Telegram ulanmaganlarga email
- [x] E3 Frontend smoke test (yangi paket o'rnatmasdan)
- [x] E4 Production tayyorgarlik: SMTP/.env.example, deploy hujjati (queue, cron, https)
- [x] E5 Assessment (test va uy vazifa) — MVP
  - Dizayn: topshiriq guruhga (schedule) bog'lanadi; turi homework (matn javob, o'qituvchi baholaydi) | quiz (variantli savollar, server avtomatik baholaydi)
  - Jadvallar: assignments, assignment_questions (to'g'ri javob faqat serverda), assignment_submissions (unique assignment+student)
  - API: t/{tenant}/schedules/{s}/assignments, t/{tenant}/assignments/{a} (+publish, submissions/{x}/grade); student/assignments, assignments/{a}/submit; parent/children/{link}/assignments
  - Xabar: e'lon qilinganda o'quvchilarga, baholanganda o'quvchi + ota-onaga (Notifier)
  - [x] backend+testlar  [x] frontend (SchedulePage, StudentPage, ParentPage)  [x] smoke+commit
- Click/Payme: shartnoma va kalitlar kerak — kod tayyor, kalitsiz ulab bo'lmaydi

## TUGADI (2026-11-26): F. Telegram ishonchli yetkazish + haftalik hisobot
- [x] F1 migratsiya: telegram_messages.attempts/last_attempt_at; telegram_accounts.blocked_at
- [x] F2 TelegramApiException (429 retry_after, 403 blocked); job: retryUntil 6 soat, 429 → release, bloklangan → undeliverable + email fallback; rate limit per bot
- [x] F3 `telegram:retry-failed` buyrug'i (failed + osilib qolgan queued), soatlik schedule
- [x] F4 WeeklyReports servisi: ota-onaga har bola+markaz bo'yicha 7 kunlik davomat, baholar, kutilayotgan vazifalar, darslar; `eduverse:weekly-reports`, yakshanba 19:00 Toshkent
- [x] F5 testlar, docs, commit

## TUGADI (2026-11-26): G. Production deploy (Ubuntu 24.04 + Nginx)
Qaror: bitta domen (SPA + /api bir originda, CORS yo'q), /var/www/eduverse/{releases,shared,current}, atomik symlink.
- [x] G1 deploy/nginx (SPA + /api → php-fpm, xavfsizlik headerlari, kesh, auth rate limit)
- [x] G2 deploy/supervisor, cron, logrotate
- [x] G3 scripts: provision.sh (bir marta), deploy.sh (release, doctor, backup, migrate, swap, health), rollback.sh, backup.sh
- [x] G4 CI: skriptlarni shellcheck; DEPLOYMENT.md qayta yozish
- [x] G5 lokal tekshiruv (bash -n, nginx -t), commit

## TUGADI (2026-11-26): H. WebAuthn / passkey
Qaror: web-auth/webauthn-lib 5.3; challenge cache'da (5 daq, bir martalik, challenge_id bilan — API stateless);
RP ID = FRONTEND_URL hosti; discoverable credential (username'siz kirish); passkey qo'shilganda xabar.
- [x] H1 composer paket, migratsiya `passkeys`, model
- [x] H2 Servis: ro'yxatdan o'tkazish/kirish options + verify (counter, origin, rpId, UV)
- [x] H3 API: /auth/passkey/options, /auth/passkey/login; /passkeys (list, options, create, rename, delete)
- [x] H4 Testlar (haqiqiy ES256 imzo bilan soxta authenticator)
- [x] H5 Frontend: kirish sahifasida "Passkey bilan kirish", profilda passkeylar boshqaruvi
- [x] H6 lint/build, smoke, docs, commit

## TUGADI (2026-11-27): I. Private video (HLS)
Qarorlar: yuklash bo'laklab (5 MB, nginx limiti ichida, davom ettirsa bo'ladi) → `video` navbati (alohida worker, uzun timeout)
→ ffprobe tekshiruv → ffmpeg HLS (360p/720p, 6 s TS segment, AES-128, har videoga alohida kalit, kalit DB'da shifrlangan) + muqova.
Ko'rish: auth bilan playback sessiya (40 belgili tasodifiy token, 4 soat, cache) → playlist/segment/kalit URL'lari shu token bilan;
segmentlar: Laravel tekshiradi, production'da nginx X-Accel-Redirect bilan beradi. Frontend: hls.js 1.7.4 (Safari — native). Bu DRM emas.
- [x] I1 migratsiya (video_assets: source, status, renditions, key, error, size; video_playback_sessions), config, alohida queue ulanishi
- [x] I2 Yuklash API: init / chunk / complete / status / list / delete (markaz o'qituvchi, admin)
- [x] I3 TranscodeVideo job (ffprobe, ffmpeg, AES-128, master playlist, muqova, xato holati, o'qituvchiga xabar)
- [x] I4 Playback: sessiya, master/rendition playlist (nisbiy URI — qayta yozish shart emas), segment, kalit; darsga private video biriktirish
- [x] I5 Testlar (haqiqiy ffmpeg bilan kichik test video; ffmpeg bo'lmasa skip)
- [x] I6 Frontend: studiyada yuklash (progress), holat; dars sahifasida HLS pleyer + progress
- [x] I7 deploy: ffmpeg paketi, video worker, nginx internal location; docs; E2E; commit

## Keyingi qadamlar (navbat bo'yicha)
1. [x] OpenServer yoqildi, MySQL ulandi (migratsiyalar bor)
2. [x] Frontend: smoke test (`npm run smoke`)
3. [~] Click / Payme — kod tayyor va testlangan, O'CHIQ. Ulash uchun: shartnoma → .env kalitlar → *_ENABLED=true → kabinetda webhook URL → sandbox test (docs/PAYMENT_ARCHITECTURE.md §11)
4. [x] WebAuthn / passkey (E2E: `npm run e2e:passkey`, serverlar yoqilgan bo'lsa)
5. [x] Attendance, Scheduling (ADR-015)  |  [x] Assessment (test/uy vazifa)
6. [x] Telegram eslatmalar (queue + retry), haftalik hisobot
7. [x] Private video (HLS) — `npm run e2e:video`
8. [x] Production deploy skriptlari (deploy/, docs/DEPLOYMENT.md). Qoldi: haqiqiy serverda birinchi provision (server, domen, DNS, deploy key kerak)

## Eslatmalar
- Lokalda eslatmalar/jadval uzaytirish uchun: `php artisan schedule:work` (alohida oynada). Production: cron `schedule:run`.
- Demo: MySQL'da "Matematika 1-guruh" (Bilim markazi, Aziz Karimov, o'quvchi Jasur) yaratilgan.
- OTP limit: 1 IP dan daqiqasiga 3 ta so'rov (ataylab, xavfsizlik uchun).
- Smoke test skripti va vaqtinchalik SQLite: scratchpad'da (doimiy emas).

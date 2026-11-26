# EDUVERSE Documentation Changelog

## 2026-11-27 — Shaxsiy video (HLS)

- O'qituvchi o'z videosini yuklaydi: 5 MB bo'laklar (davom ettirsa bo'ladi) → `video` navbati → ffmpeg: 360p/720p HLS, AES-128 (har videoga alohida kalit, DB'da shifrlangan), poster.
- Ko'rish: qisqa muddatli token sessiya (4 soat, foydalanuvchiga ≤ 3), kalit so'ralganda huquq qayta tekshiriladi; production'da segmentlarni nginx `X-Accel-Redirect` bilan beradi.
- UI: Studiya → «Videolar» (yuklash, holat, qayta ishlash, o'chirish), darsga «Yuklangan video» tanlash; dars sahifasida hls.js pleyer, ko'rilgan vaqt saqlanadi.
- Deploy: `ffmpeg` paketi, `eduverse-video` supervisor jarayoni, nginx `/_protected_video/` internal location, doctor tekshiruvlari.
- Testlar haqiqiy ffmpeg bilan (segmentni kalit bilan ochib MPEG-TS ekanini tekshiradi); E2E `npm run e2e:video`.

## 2026-11-26 — Passkey (WebAuthn) bilan kirish

- `web-auth/webauthn-lib` 5.3 (ADR-006 qabul qilindi). `passkeys` jadvali, `PasskeyService`: challenge cache'da (bir martalik, maqsad va foydalanuvchiga bog'langan), RP ID = FRONTEND_URL hosti, UV majburiy, counter tekshiruvi.
- API: `/auth/passkey/options|login` (username'siz kirish), `/passkeys` (ro'yxat, qo'shish, nomlash, o'chirish). Qo'shilganda foydalanuvchiga xabar.
- UI: kirish sahifasida «Passkey bilan kirish», Kabinet → «Passkeylar» kartasi.
- Testlar: haqiqiy ES256 imzoli dasturiy authenticator (fishing origin, boshqa RP, buzilgan imzo, begona userHandle, klonlangan counter, replay); brauzer E2E `npm run e2e:passkey`.

## 2026-11-26 — Production deploy (Ubuntu 24.04 + Nginx)

- `deploy/`: nginx (bitta domen: SPA + `/api`, xavfsizlik headerlari, kesh, API rate limit), php-fpm pool, supervisor, cron, logrotate, production `.env` shabloni.
- `provision.sh` (bir marta, qayta ishga tushirish xavfsiz), `deploy.sh` (atomik release, doctor, zaxira → migrate, health check, avtomatik qaytish), `rollback.sh`, `backup.sh` (kunlik MySQL + cheklar, retention, ixtiyoriy rclone).
- CI: `deploy-config` — shellcheck va nginx 1.24 da `nginx -t`.
- DEPLOYMENT.md 3–7 bo'limlari shu skriptlar bo'yicha qayta yozildi.

## 2026-11-26 — Telegram ishonchli yetkazish va haftalik hisobot

- Telegram job: 429 da Telegram aytgan vaqtdan keyin qayta; vaqtinchalik xatoda backoff (6 soat oynasi); bot bloklangan bo'lsa `undeliverable` + email zaxira, ulanish `blocked_at` bilan chetlab o'tiladi (qayta ulanishda tozalanadi).
- Har bir bot uchun yuborish tezligi cheklovi (`TELEGRAM_PER_SECOND`), xabarlarda `attempts`/`last_attempt_at`.
- `telegram:retry-failed` (soatlik): yetib bormagan va osilib qolgan xabarlarni qayta navbatga qo'yadi.
- `eduverse:weekly-reports` (yakshanba 19:00 Toshkent): ota-onaga har bir farzand va markaz bo'yicha davomat, baholar, kutilayotgan vazifalar, video darslar.

## 2026-11-26 — Baholash: uy vazifasi va testlar

- Yangi `Assessment` moduli: guruhga uy vazifasi (o'qituvchi baholaydi, izoh bilan) va test (variantli, server avtomatik baholaydi; to'g'ri javob topshirguncha yashirin).
- Qoidalar: qoralama → e'lon; test bir marta; uy vazifasi baholanguncha qayta topshiriladi; muddatdan keyin «kechikkan»; javob bor topshiriq o'chirilmaydi.
- Xabarlar: e'londa o'quvchilarga, natijada o'quvchi va ota-onaga (Notifier).
- UI: guruh sahifasida «Topshiriqlar» (yaratish, test konstruktori, javoblar va baholash), o'quvchi kabinetida «Topshiriqlarim», ota-ona portalida natijalar.

## 2026-11-26 — Production tayyorgarligi

- `php artisan eduverse:doctor`: xavfli sozlamalar (debug, ochiq kodlar, http, log mailer, sync navbat) production'da FAIL; integratsiyalar va navbat holati WARN.
- DEPLOYMENT.md: production `.env` minimumi; supervisor bo'limi haqiqiy `default` navbatga moslandi.

## 2026-11-26 — Sayt ichidagi bildirishnomalar va email zaxira kanali

- Yangi `Notifications` moduli: har bir hodisa `user_notifications` jadvaliga yoziladi; topbar'da qo'ng'iroqcha (o'qilmaganlar soni, «barchasini o'qish»).
- Yetkazish: Telegram (markaz boti → platforma boti); ulanmagan va emaili tasdiqlanganlarga email (navbat, `afterCommit`). Dars eslatmalari emailga yuborilmaydi (spam bo'lmasin). `NOTIFY_EMAIL_FALLBACK`.
- API: `GET /notifications`, `POST /notifications/read-all`, `POST /notifications/{id}/read` — faqat o'z bildirishnomalari.
- Frontend: `npm run smoke` — har bir rol bilan haqiqiy brauzerda sahifalarni ochib tekshiradi (yangi paketsiz).

## 2026-11-26 — Senior ko'rik: xavfsizlik va barqarorlik tuzatishlari

- Xavfsizlik: tasdiqlanmagan hisobga Google orqali kirilganda begona odam qo'ygan parol, ism va tokenlar bekor qilinadi (oldindan egallab olish hujumi yopildi).
- Kirish limiti: IP almashtirib bitta hisobga parol tanlashga qarshi email bo'yicha soatiga 30 urinish.
- Markaz boti: vaqtinchalik Telegram xatosi botni o'chirmaydi; faqat token bekor qilinganda (401) bot «xatolik» holatiga o'tadi.
- Telegram ulanishida tenant_id qat'iy solishtiruvi drayverdan qat'iy nazar bir xil ishlaydi.
- README: navbat ishlovchisi, rejalashtiruvchi va `telegram:poll` ni ishga tushirish.

## 2026-11-26 — Email/Google kirish, markaz Telegram botlari, Ivory & Ink dizayni

- Kirish: email+parol (6 xonali kod bilan tasdiqlash, parolni tiklash) va Google Identity Services. Telefon OTP `AUTH_PHONE_OTP=false` bilan o'chiq. A'zo qo'shish, guruhga o'quvchi, ota-ona bog'lash va markaz egasi endi email orqali.
- Markaz Telegram botlari (ADR-016): markaz admini @BotFather tokenini ulaydi; token shifrlangan; markazga oid xabarlar markaz boti orqali, bo'lmasa platforma boti orqali. Lokal: `php artisan telegram:poll`.
- Frontend: to'liq ekranli kirish sahifasi, Fraunces serif sarlavhalar, siyoh-ko'k va shampan oltin palitrasi.

## 2026-11-25 — Phase 0/1 architecture package

- Recorded the read-only Windows/OpenServer environment audit, including available binaries, PATH/runtime gaps, and compatibility items that remain unverified.
- Consolidated requirements assumptions, business questions, and architecture risks for review.
- Added frontend architecture and an initial `/api/v1/` contract catalog.
- Refined the modular-monolith dependency proposal, tenant-isolation guidance, database/ERD draft status, authentication and passkey constraints, payment idempotency, video playback, and deployment safety.
- Separated the design approval phases from provisional implementation workstreams.
- No application code, dependency manifests, migrations, databases, or production configuration were created or changed.

**Review status:** Phase 0/1 findings approved by the user on 2026-11-25; Phase 2 was subsequently approved to proceed.

## 2026-11-25 — Phase 2 component architecture draft

- Added a logical component context diagram covering the separate SPA, backend API, database, optional infrastructure, and external providers.
- Refined frontend feature responsibilities, trust boundaries, and frontend-to-API component flow.
- Aligned backend, module dependency, tenant security, and event-flow documentation.
- No application code or infrastructure configuration was created.

**Review status:** The user approved proceeding with the remaining architecture/design work. Implementation remains gated by completion and approval of the remaining design decisions.

## Phase 3 — Complete database schema and ERD draft

- Reconciled the proposed table catalog with tenant ownership, key constraints, indexes, money representation, retention caveats, and migration ordering.
- Added playback sessions/access logs, homework submission file links, and instructor payout account records required by the approved feature scope.
- Replaced the initial conceptual ERD with domain diagrams covering every table in the proposed schema.
- Aligned module table inventories and API paths with the database model.

**Review status:** Schema and ERD prepared for review; do not generate migrations until approved.

## Phase 4 — Security and authentication design draft

- Added a threat model, required security controls, custom-domain/passkey strategy recommendation, privacy gates, and release security test plan.
- Marked rate-limit figures and unresolved session, guardian-consent, and retention choices as provisional.

**Review status:** Security design is prepared for review; origin/session, consent, provider, and retention decisions remain open.

## Phase 5 — API and OpenAPI draft

- Aligned endpoint paths across the API catalog, module inventory, and schema.
- Added a versioned OpenAPI 3.1 draft covering the catalog; validated YAML structure, unique operations, local references, and path parameters.

**Review status:** API/OpenAPI draft is prepared for review; provider-specific contracts, response schemas, and browser authentication remain unapproved.

No application code, migrations, database changes, or production configuration were created in Phases 3–5.

## 2026-11-25 — Monorepo scaffolding and repository protection

- Followed the user's direction to use the existing `EDUVERSE-SAAS-` repository rather than create additional GitHub repositories.
- Added the React/Vite frontend and Laravel backend scaffolds as `eduverse-frontend/` and `eduverse-backend/`.
- Added a root `.gitignore`, a private-repository security policy, scoped proprietary notices naming Nurbek Soliyev, and weekly Dependabot checks.
- Updated the repository architecture and local setup documentation to match the monorepo layout.
- The remote repository must be made private before any source is pushed; no source has been pushed while it is public.
- No EDUVERSE database migrations or production business workflows were added.

## 2026-11-26 — Frontend connected to the MVP API

- Replaced placeholder role pages with working pages: login (OTP), marketplace, course detail, lessons with YouTube player, student dashboard, teacher studio and course editor, parent portal, center admin, platform admin, Telegram linking.
- Added a typed API client (`src/lib/api.ts`), shared types, and the Vite `/api` proxy to the Laravel backend.
- Studio: when a course has no cover, the first YouTube lesson's thumbnail is used.
- Verified: backend tests 20/20, frontend lint and build clean, HTTP smoke test across all roles including manual payment confirmation and cross-tenant 403 checks.

## 2026-11-26 — Payments: receipt verification + Click/Payme adapters (disabled)

- Students upload a payment receipt (private storage); center admins view it and confirm. Confirmation without a receipt is blocked (`PAYMENT_REQUIRE_RECEIPT`).
- Per-center payment instructions in Center Admin settings.
- `PaymentSettlement` service is the only path to "paid" (idempotent, emits `PaymentSucceeded`).
- Provider abstraction with Click (SHOP API) and Payme (Merchant API) adapters and webhooks, disabled until merchant keys exist.
- New migration `2026_11_26_000002` (additive only). Tests: 37/37 (17 new).

## 2026-11-26 — Scheduling and attendance

- Groups (schedules) with rosters, weekly rules, generated sessions, extra/rescheduled/cancelled sessions (ADR-015).
- Attendance marking (present/late/absent/excused) with notes, opening 30 minutes before the lesson; per-group report matrix and attendance rate.
- Student and parent timetable (2-week view) and attendance summary.
- Telegram: absent/late alerts to parents, cancellation notices, lesson reminders 60 minutes ahead — all via events and the queue.
- Commands `eduverse:lesson-reminders` (every 5 min) and `eduverse:schedules-extend` (daily), registered with the Laravel scheduler.
- Migration `2026_11_26_000003` (additive). Tests: 44/44 (7 new).

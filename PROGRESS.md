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

## Keyingi qadamlar (navbat bo'yicha)
1. [x] OpenServer yoqildi, MySQL ulandi (migratsiyalar bor)
2. [ ] Frontend: smoke test'ni avtomatlashtirish
3. [~] Click / Payme — kod tayyor va testlangan, O'CHIQ. Ulash uchun: shartnoma → .env kalitlar → *_ENABLED=true → kabinetda webhook URL → sandbox test (docs/PAYMENT_ARCHITECTURE.md §11)
4. [ ] WebAuthn / passkey
5. [ ] Attendance, Scheduling, Assessment (test/uy vazifa)
6. [ ] Telegram eslatmalar (queue + retry), haftalik hisobot
7. [ ] Private video (HLS) — keyinroq
8. [ ] Production deploy (Ubuntu + Nginx) qo'llanmasi bo'yicha

## Eslatmalar
- OTP limit: 1 IP dan daqiqasiga 3 ta so'rov (ataylab, xavfsizlik uchun).
- Smoke test skripti va vaqtinchalik SQLite: scratchpad'da (doimiy emas).

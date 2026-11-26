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

## Keyingi qadamlar (navbat bo'yicha)
1. [ ] OpenServer yoqib MySQL'da `migrate --seed` va brauzerda qo'lda tekshirish
2. [ ] Frontend: smoke test'ni avtomatlashtirish (backend Feature testlariga payment flow testi)
3. [ ] Click / Payme provider adapterlari + webhook imzo tekshiruvi
4. [ ] WebAuthn / passkey
5. [ ] Attendance, Scheduling, Assessment (test/uy vazifa)
6. [ ] Telegram eslatmalar (queue + retry), haftalik hisobot
7. [ ] Private video (HLS) — keyinroq
8. [ ] Production deploy (Ubuntu + Nginx) qo'llanmasi bo'yicha

## Eslatmalar
- OTP limit: 1 IP dan daqiqasiga 3 ta so'rov (ataylab, xavfsizlik uchun).
- Smoke test skripti va vaqtinchalik SQLite: scratchpad'da (doimiy emas).

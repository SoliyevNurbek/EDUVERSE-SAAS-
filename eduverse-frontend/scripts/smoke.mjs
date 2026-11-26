// EDUVERSE smoke test: har bir rol bilan kirib, asosiy sahifalarni haqiqiy brauzerda ochadi.
// Yangi paket kerak emas: Edge/Chrome DevTools protokoli Node'ning ichki WebSocket'i orqali boshqariladi.
//
//   node scripts/smoke.mjs                 # backend :8000 va frontend :5173 ishlab turishi kerak
//   SMOKE_OUT=papka node scripts/smoke.mjs # skrinshotlar shu papkaga (standart: ./smoke-output)
//
// Xato hisoblanadi: JS istisnosi, console.error, 4xx/5xx API javobi, sahifadagi role="alert" xato bloki.

import { spawn } from 'node:child_process'
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const APP = process.env.SMOKE_APP ?? 'http://localhost:5173'
const API = process.env.SMOKE_API ?? 'http://localhost:8000/api/v1'
const PASSWORD = process.env.SMOKE_PASSWORD ?? 'Demo12345'
const OUT = process.env.SMOKE_OUT ?? 'smoke-output'
const PORT = 9333

const scenarios = [
  { who: null, paths: ['/', '/kurslar', '/kirish', '/kirish?rejim=royxat', '/yoq-sahifa'] },
  { who: 'jasur@eduverse.uz', paths: [
    '/kabinet',
    { path: '/kabinet', click: ['.notify-trigger'], name: 'qongiroqcha' },
    { path: '/kabinet', click: ['text=mini-test'], name: 'test-natija' },
  ] },
  { who: 'nodira@eduverse.uz', paths: ['/ota-ona'] },
  { who: 'aziz@bilim.uz', paths: [
    '/studiya',
    '/jadval',
    { path: '/jadval', click: ['text=Matematika 1-guruh', 'text=Topshiriqlar'], name: 'topshiriqlar' },
    { path: '/jadval', click: ['text=Matematika 1-guruh', 'text=Topshiriqlar', 'text=mini-test'], name: 'test-tahlil' },
  ] },
  { who: 'dilnoza@bilim.uz', paths: ['/markaz', '/jadval', '/studiya'] },
  { who: 'admin@eduverse.uz', paths: ['/platforma'] },
]

const browsers = [
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  '/usr/bin/google-chrome',
  '/usr/bin/chromium',
]

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

async function login(email) {
  const res = await fetch(`${API}/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ email, password: PASSWORD }),
  })
  const body = await res.json()
  if (!res.ok || !body.data?.token) throw new Error(`${email}: kirib bo'lmadi (${res.status}) ${body.message ?? ''}`)
  return body.data.token
}

function cdp(wsUrl) {
  const ws = new WebSocket(wsUrl)
  let id = 0
  const pending = new Map()
  const listeners = []
  ws.addEventListener('message', (e) => {
    const msg = JSON.parse(e.data)
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id)
      pending.delete(msg.id)
      msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result)
    } else if (msg.method) {
      listeners.forEach((fn) => fn(msg))
    }
  })
  return new Promise((resolve) => {
    ws.addEventListener('open', () =>
      resolve({
        send: (method, params = {}) =>
          new Promise((res, rej) => {
            pending.set(++id, { resolve: res, reject: rej })
            ws.send(JSON.stringify({ id, method, params }))
          }),
        on: (fn) => listeners.push(fn),
        close: () => ws.close(),
      }),
    )
  })
}

async function main() {
  const exe = browsers.find(existsSync)
  if (!exe) throw new Error('Edge yoki Chrome topilmadi')
  mkdirSync(OUT, { recursive: true })

  const profile = mkdtempSync(join(tmpdir(), 'eduverse-smoke-'))
  const browser = spawn(exe, [
    '--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`,
    '--no-first-run', '--disable-extensions', '--window-size=1440,900', 'about:blank',
  ], { stdio: 'ignore' })

  let target
  for (let i = 0; i < 50 && !target; i++) {
    await sleep(200)
    target = await fetch(`http://127.0.0.1:${PORT}/json/list`).then((r) => r.json()).then((l) => l.find((t) => t.type === 'page')).catch(() => null)
  }
  if (!target) throw new Error('Brauzer DevTools porti ochilmadi')

  const page = await cdp(target.webSocketDebuggerUrl)
  await page.send('Page.enable')
  await page.send('Runtime.enable')
  await page.send('Network.enable')
  await page.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false })

  let problems = []
  page.on((msg) => {
    if (msg.method === 'Runtime.exceptionThrown') problems.push(`JS istisno: ${msg.params.exceptionDetails.exception?.description ?? msg.params.exceptionDetails.text}`)
    if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') problems.push(`console.error: ${msg.params.args.map((a) => a.value ?? a.description).join(' ')}`)
    if (msg.method === 'Network.responseReceived') {
      const { url, status } = msg.params.response
      if (url.includes('/api/') && status >= 400) problems.push(`API ${status}: ${url.replace(/^https?:\/\/[^/]+/, '')}`)
    }
  })

  const evaluate = async (expression) => (await page.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result.value

  const results = []
  for (const { who, paths } of scenarios) {
    const token = who ? await login(who) : null
    await page.send('Page.navigate', { url: `${APP}/` })
    await sleep(600)
    await evaluate(token ? `localStorage.setItem('eduverse.token', ${JSON.stringify(token)})` : `localStorage.removeItem('eduverse.token')`)

    for (const entry of paths) {
      const { path, click, name } = typeof entry === 'string' ? { path: entry } : entry
      problems = []
      await page.send('Page.navigate', { url: APP + path })
      // So'rovlar tugashini kutamiz: yuklanish ko'rsatkichi yo'qolguncha (ko'pi bilan 8 s).
      for (let i = 0; i < 40; i++) {
        await sleep(200)
        const busy = await evaluate(`document.readyState !== 'complete' || !!document.querySelector('[aria-busy="true"], .animate-spin')`)
        if (!busy && i > 3) break
      }
      await sleep(400)
      // `text=...` — shu matnni o'z ichiga olgan eng ichki tugma/havola; aks holda CSS selektor.
      for (const target of click ?? []) {
        const found = await evaluate(`(() => {
          const t = ${JSON.stringify(target)}
          let el
          if (t.startsWith('text=')) {
            const needle = t.slice(5)
            el = [...document.querySelectorAll('button, a, [role="tab"]')].filter((e) => e.textContent.includes(needle)).pop()
          } else el = document.querySelector(t)
          el?.click()
          return !!el
        })()`)
        if (!found) problems.push(`Element topilmadi: ${target}`)
        await sleep(1200)
      }
      const alerts = await evaluate(`[...document.querySelectorAll('[role="alert"]')].map(e => e.textContent.trim()).filter(Boolean)`)
      const title = await evaluate(`(document.querySelector('h1')?.textContent ?? '').trim()`)
      const overflow = await evaluate(`document.documentElement.scrollWidth > window.innerWidth + 1`)
      alerts.forEach((a) => problems.push(`Sahifada xato: ${a}`))
      if (overflow) problems.push('Gorizontal scroll bor (sahifa ekrandan keng)')

      const shot = await page.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true })
      const file = join(OUT, `${(who ?? 'mehmon').split('@')[0]}${path.replace(/[/?=]+/g, '_') || '_home'}${name ? `_${name}` : ''}.png`)
      writeFileSync(file, Buffer.from(shot.data, 'base64'))

      results.push({ who: who ?? 'mehmon', path: name ? `${path} (${name})` : path, title, problems: [...new Set(problems)], file })
    }
  }

  page.close()
  browser.kill()
  await sleep(300)
  try { rmSync(profile, { recursive: true, force: true }) } catch { /* brauzer faylni hali ushlab turgan bo'lishi mumkin */ }

  let failed = 0
  for (const r of results) {
    const ok = r.problems.length === 0
    if (!ok) failed++
    console.log(`${ok ? '✔' : '✘'} ${r.who.padEnd(20)} ${r.path.padEnd(22)} ${r.title}`)
    r.problems.forEach((p) => console.log(`     - ${p}`))
  }
  console.log(`\n${results.length - failed}/${results.length} sahifa toza. Skrinshotlar: ${OUT}`)
  process.exit(failed ? 1 : 0)
}

main().catch((e) => {
  console.error(e)
  process.exit(2)
})

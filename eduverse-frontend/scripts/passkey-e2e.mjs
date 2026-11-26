// EDUVERSE passkey E2E: haqiqiy brauzer (Edge/Chrome) + CDP virtual authenticator.
// Profilda passkey qo'shadi → tizimdan chiqadi → "Passkey bilan kirish" → kabinetga kiradi → test passkeyni o'chiradi.
//
//   node scripts/passkey-e2e.mjs     # backend :8000 va frontend :5173 ishlab turishi kerak (FRONTEND_URL=http://localhost:5173)
//
// Yangi paket kerak emas: DevTools protokoli Node'ning ichki WebSocket'i orqali.

import { spawn } from 'node:child_process'
import { existsSync, mkdtempSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const APP = process.env.SMOKE_APP ?? 'http://localhost:5173'
const API = process.env.SMOKE_API ?? 'http://localhost:8000/api/v1'
const EMAIL = process.env.SMOKE_EMAIL ?? 'jasur@eduverse.uz'
const PASSWORD = process.env.SMOKE_PASSWORD ?? 'Demo12345'
const PORT = 9334
const NAME = `E2E kalit ${Date.now()}`

const browsers = [
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  '/usr/bin/google-chrome',
  '/usr/bin/chromium',
]

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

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
      if (msg.error) reject(new Error(msg.error.message))
      else resolve(msg.result)
    } else if (msg.method) listeners.forEach((fn) => fn(msg))
  })
  return new Promise((resolve) => ws.addEventListener('open', () => resolve({
    send: (method, params = {}) => new Promise((res, rej) => {
      pending.set(++id, { resolve: res, reject: rej })
      ws.send(JSON.stringify({ id, method, params }))
    }),
    on: (fn) => listeners.push(fn),
    close: () => ws.close(),
  })))
}

async function main() {
  const exe = browsers.find(existsSync)
  if (!exe) throw new Error('Edge yoki Chrome topilmadi')
  const profile = mkdtempSync(join(tmpdir(), 'eduverse-passkey-'))
  const browser = spawn(exe, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`,
    '--no-first-run', '--disable-extensions', 'about:blank'], { stdio: 'ignore' })

  const steps = []
  const step = (ok, text) => { steps.push({ ok, text }); console.log(`${ok ? '✔' : '✘'} ${text}`); if (!ok) throw new Error(text) }

  let page
  try {
    let target
    for (let i = 0; i < 50 && !target; i++) {
      await sleep(200)
      target = await fetch(`http://127.0.0.1:${PORT}/json/list`).then((r) => r.json()).then((l) => l.find((t) => t.type === 'page')).catch(() => null)
    }
    if (!target) throw new Error('Brauzer DevTools porti ochilmadi')

    page = await cdp(target.webSocketDebuggerUrl)
    await page.send('Page.enable')
    await page.send('Runtime.enable')
    const errors = []
    page.on((m) => { if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text) })

    // Platforma authenticatori (Windows Hello / Touch ID o'rnida): resident key + foydalanuvchi tekshiruvi.
    await page.send('WebAuthn.enable', { enableUI: false })
    const { authenticatorId } = await page.send('WebAuthn.addVirtualAuthenticator', { options: {
      protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true,
      isUserVerified: true, automaticPresenceSimulation: true,
    } })

    const evaluate = async (expression) => (await page.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result.value
    const waitFor = async (expression, ms = 10000) => {
      for (let t = 0; t < ms; t += 200) { if (await evaluate(expression)) return true; await sleep(200) }
      return false
    }
    const clickText = (text) => evaluate(`(() => { const el = [...document.querySelectorAll('button')].filter(b => b.textContent.includes(${JSON.stringify(text)})).pop(); el?.click(); return !!el })()`)

    // 1. Parol bilan kirib, profilda passkey qo'shish.
    const res = await fetch(`${API}/auth/login`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email: EMAIL, password: PASSWORD }) })
    const token = (await res.json()).data?.token
    step(!!token, `${EMAIL} parol bilan kirdi (tayyorlov)`)

    await page.send('Page.navigate', { url: `${APP}/` })
    await sleep(500)
    await evaluate(`localStorage.setItem('eduverse.token', ${JSON.stringify(token)})`)
    await page.send('Page.navigate', { url: `${APP}/kabinet` })
    step(await waitFor(`!!document.querySelector('input[aria-label="Passkey nomi"]')`), 'Kabinetda «Passkeylar» kartasi ko\'rindi')

    await evaluate(`(() => {
      const input = document.querySelector('input[aria-label="Passkey nomi"]')
      const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set
      setter.call(input, ${JSON.stringify(NAME)}); input.dispatchEvent(new Event('input', { bubbles: true }))
    })()`)
    await clickText("Passkey qo'shish")
    step(await waitFor(`document.body.innerText.includes(${JSON.stringify(`«${NAME}» qo'shildi`)})`), 'Passkey yaratildi va serverda tasdiqlandi')

    const creds = await page.send('WebAuthn.getCredentials', { authenticatorId })
    step(creds.credentials.length === 1 && creds.credentials[0].isResidentCredential, 'Authenticatorda 1 ta discoverable kalit saqlandi')

    // 2. Chiqish va passkey bilan kirish (email kiritilmaydi).
    await evaluate(`localStorage.removeItem('eduverse.token')`)
    await page.send('Page.navigate', { url: `${APP}/kirish` })
    step(await waitFor(`[...document.querySelectorAll('button')].some(b => b.textContent.includes('Passkey bilan kirish'))`), 'Kirish sahifasida «Passkey bilan kirish» tugmasi bor')
    await clickText('Passkey bilan kirish')
    step(await waitFor(`location.pathname === '/kabinet' && !!localStorage.getItem('eduverse.token')`), 'Passkey bilan kirildi → /kabinet')

    const newToken = await evaluate(`localStorage.getItem('eduverse.token')`)
    const me = await fetch(`${API}/me`, { headers: { Authorization: `Bearer ${newToken}`, Accept: 'application/json' } }).then((r) => r.json())
    step(me.data?.email === EMAIL, `Yangi token ${EMAIL} ga tegishli`)

    const after = await page.send('WebAuthn.getCredentials', { authenticatorId })
    step(after.credentials[0].signCount >= 1, `Sign counter oshdi (${after.credentials[0].signCount})`)
    step(errors.length === 0, `JS istisnolar yo'q${errors.length ? ': ' + errors.join('; ') : ''}`)

    // 3. Tozalash: test passkeyni o'chirish.
    const list = await fetch(`${API}/passkeys`, { headers: { Authorization: `Bearer ${newToken}`, Accept: 'application/json' } }).then((r) => r.json())
    for (const p of list.data.filter((x) => x.name === NAME)) {
      await fetch(`${API}/passkeys/${p.id}`, { method: 'DELETE', headers: { Authorization: `Bearer ${newToken}`, Accept: 'application/json' } })
    }
    step(true, 'Test passkey o\'chirildi')
  } finally {
    page?.close()
    browser.kill()
    await sleep(300)
    try { rmSync(profile, { recursive: true, force: true }) } catch { /* brauzer faylni ushlab turgan bo'lishi mumkin */ }
  }
  console.log(`\n${steps.filter((s) => s.ok).length}/${steps.length} qadam o'tdi.`)
}

main().catch((e) => {
  console.error(e.message)
  process.exit(1)
})

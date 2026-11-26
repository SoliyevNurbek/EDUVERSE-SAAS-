// EDUVERSE private video E2E: haqiqiy HTTP + navbat worker + ffmpeg + brauzer (hls.js).
// O'qituvchi videoni bo'laklab yuklaydi → worker HLS ga o'giradi → vaqtinchalik darsga biriktiriladi →
// o'quvchi brauzerda ko'radi (video haqiqatan o'ynaydi) → himoya tekshiriladi → hammasi o'chiriladi.
//
//   node scripts/video-e2e.mjs
// Kerak: backend :8000, frontend :5173, `php artisan queue:work video --queue=video`, ffmpeg PATH'da (yoki FFMPEG=...).

import { execFileSync, spawn } from 'node:child_process'
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const APP = process.env.SMOKE_APP ?? 'http://localhost:5173'
const API = process.env.SMOKE_API ?? 'http://localhost:8000/api/v1'
const TEACHER = process.env.E2E_TEACHER ?? 'aziz@bilim.uz'
const STUDENT = process.env.E2E_STUDENT ?? 'jasur@eduverse.uz'
const PASSWORD = process.env.SMOKE_PASSWORD ?? 'Demo12345'
const TENANT = process.env.E2E_TENANT ?? 'bilim-markazi'
const FFMPEG = process.env.FFMPEG ?? 'ffmpeg'
const PORT = 9335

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

async function call(token, path, { method = 'GET', body, form } = {}) {
  const headers = { Accept: 'application/json' }
  if (token) headers.Authorization = `Bearer ${token}`
  if (body) headers['Content-Type'] = 'application/json'
  const res = await fetch(`${API}${path}`, { method, headers, body: form ?? (body ? JSON.stringify(body) : undefined) })
  const json = await res.json().catch(() => ({}))
  return { status: res.status, ...json }
}

async function login(email) {
  const r = await call(null, '/auth/login', { method: 'POST', body: { email, password: PASSWORD } })
  if (!r.data?.token) throw new Error(`${email} kira olmadi: ${r.message}`)
  return r.data.token
}

async function main() {
  const steps = []
  const step = (ok, text) => { steps.push({ ok, text }); console.log(`${ok ? '✔' : '✘'} ${text}`); if (!ok) throw new Error(text) }
  const work = mkdtempSync(join(tmpdir(), 'eduverse-video-'))
  const cleanup = []
  let browser
  let page

  try {
    // 0. 12 soniyalik 1280x720 ovozli test video (720p va 360p sifatlar chiqishi uchun).
    const file = join(work, 'e2e.mp4')
    execFileSync(FFMPEG, ['-hide_banner', '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc2=size=1280x720:rate=30:duration=12',
      '-f', 'lavfi', '-i', 'sine=frequency=330:duration=12', '-c:v', 'libx264', '-preset', 'ultrafast', '-pix_fmt', 'yuv420p',
      '-c:a', 'aac', '-shortest', file])
    const bytes = readFileSync(file)
    step(bytes.length > 0, `Test video yaratildi (${(bytes.length / 1024).toFixed(0)} KB)`)

    const teacher = await login(TEACHER)
    const studio = `/t/${TENANT}/studio`

    // 1. Bo'laklab yuklash.
    const init = await call(teacher, `${studio}/videos`, { method: 'POST', body: { title: `E2E video ${Date.now()}`, filename: 'e2e.mp4', size: bytes.length } })
    step(init.status === 201, `Yuklash boshlandi (${init.data?.total_chunks} bo'lak)`)
    const videoId = init.data.video.id
    cleanup.push(() => call(teacher, `${studio}/videos/${videoId}`, { method: 'DELETE' }))

    for (let i = 0; i < init.data.total_chunks; i++) {
      const form = new FormData()
      form.append('chunk', new Blob([bytes.subarray(i * init.data.chunk_size, (i + 1) * init.data.chunk_size)]), 'chunk')
      const r = await call(teacher, `${studio}/videos/${videoId}/chunks/${i}`, { method: 'POST', form })
      if (r.status !== 200) step(false, `Bo'lak ${i}: ${r.status} ${r.message}`)
    }
    const done = await call(teacher, `${studio}/videos/${videoId}/complete`, { method: 'POST' })
    step(done.status === 200 && done.data.status === 'queued', 'Barcha bo\'laklar yuborildi → navbatga qo\'yildi')

    // 2. Worker qayta ishlashini kutish.
    let video
    for (let t = 0; t < 180; t++) {
      await sleep(1000)
      video = (await call(teacher, `${studio}/videos/${videoId}`)).data?.video
      if (video?.status === 'ready' || video?.status === 'failed') break
    }
    step(video?.status === 'ready', `Worker HLS ga o'girdi: ${video?.renditions?.join(', ')} · ${video?.duration_seconds} s${video?.error ? ' · ' + video.error : ''}`)
    step(video.renditions.includes('720p') && video.renditions.includes('360p'), '720p va 360p sifatlar bor')

    // 3. Vaqtinchalik bo'lim + preview dars (demo kursga).
    const courses = (await call(teacher, `${studio}/courses`)).data
    const course = courses[0]
    const sectionRes = await call(teacher, `${studio}/courses/${course.id}/sections`, { method: 'POST', body: { title: 'E2E video bo\'limi' } })
    const section = sectionRes.data.sections.find((s) => s.title === 'E2E video bo\'limi')
    cleanup.unshift(() => call(teacher, `${studio}/sections/${section.id}`, { method: 'DELETE' }))
    const lessonRes = await call(teacher, `${studio}/sections/${section.id}/lessons`, { method: 'POST', body: { title: 'E2E shaxsiy video', video_id: videoId, is_preview: true } })
    const lesson = lessonRes.data.sections.find((s) => s.id === section.id).lessons[0]
    step(lessonRes.status === 201 && lesson.video?.provider === 'private', `Video «${course.title}» kursidagi darsga biriktirildi`)

    // 4. O'quvchi brauzerda ko'radi.
    const student = await login(STUDENT)
    const exe = browsers.find(existsSync)
    if (!exe) throw new Error('Edge yoki Chrome topilmadi')
    const profile = join(work, 'profile')
    browser = spawn(exe, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`, '--no-first-run',
      '--disable-extensions', '--autoplay-policy=no-user-gesture-required', 'about:blank'], { stdio: 'ignore' })
    let target
    for (let i = 0; i < 50 && !target; i++) {
      await sleep(200)
      target = await fetch(`http://127.0.0.1:${PORT}/json/list`).then((r) => r.json()).then((l) => l.find((x) => x.type === 'page')).catch(() => null)
    }
    if (!target) throw new Error('Brauzer DevTools porti ochilmadi')
    page = await cdp(target.webSocketDebuggerUrl)
    await page.send('Page.enable')
    await page.send('Runtime.enable')
    await page.send('Network.enable')
    const errors = []
    const requests = []
    page.on((m) => {
      if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text)
      if (m.method === 'Network.responseReceived' && m.params.response.url.includes('/video/')) requests.push({ url: m.params.response.url, status: m.params.response.status })
    })
    const evaluate = async (expression) => (await page.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result.value
    const waitFor = async (expression, ms = 15000) => {
      for (let t = 0; t < ms; t += 250) { if (await evaluate(expression)) return true; await sleep(250) }
      return false
    }

    await page.send('Page.navigate', { url: `${APP}/` })
    await sleep(500)
    await evaluate(`localStorage.setItem('eduverse.token', ${JSON.stringify(student)})`)
    await page.send('Page.navigate', { url: `${APP}/darslar/${lesson.id}` })
    step(await waitFor(`!!document.querySelector('video')`), 'Dars sahifasida HTML5 pleyer chiqdi')
    step(await waitFor(`document.querySelector('video').readyState >= 1`), 'hls.js manifestni yukladi')
    await evaluate(`(() => { const v = document.querySelector('video'); v.muted = true; return v.play().then(() => true, (e) => String(e)) })()`)
    step(await waitFor(`document.querySelector('video').currentTime > 3`, 20000), 'Video o\'ynayapti (3 soniyadan o\'tdi)')
    const info = await evaluate(`(() => { const v = document.querySelector('video'); return { w: v.videoWidth, h: v.videoHeight, src: v.currentSrc } })()`)
    step(info.w > 0 && info.h > 0, `Kadrlar shifrdan ochildi: ${info.w}x${info.h}`)
    step(info.src.startsWith('blob:'), "Manba blob: (MSE) — sahifada to'g'ridan-to'g'ri havola yo'q")

    const keyReq = requests.find((r) => r.url.endsWith('/key'))
    const segReq = requests.find((r) => /seg-\d{5}\.ts$/.test(r.url))
    step(keyReq?.status === 200 && segReq?.status === 200, `Kalit va segmentlar token bilan olindi (${requests.length} so'rov)`)

    // 5. Himoya: tokenni boshqa joyda ishlatish/taxmin qilish.
    const fake = await fetch(segReq.url.replace(/video\/[A-Za-z0-9]{48}/, `video/${'x'.repeat(48)}`))
    step(fake.status === 403, `Soxta token bilan segment — ${fake.status}`)
    const segBytes = new Uint8Array(await (await fetch(segReq.url)).arrayBuffer())
    step(segBytes[0] !== 0x47, 'Segment fayli shifrlangan (TS sync bayti ko\'rinmaydi)')
    step(errors.length === 0, `JS istisnolar yo'q${errors.length ? ': ' + errors.join('; ') : ''}`)
  } finally {
    page?.close()
    browser?.kill()
    for (const fn of cleanup) await fn().catch(() => {})
    await sleep(300)
    try { rmSync(work, { recursive: true, force: true }) } catch { /* brauzer faylni ushlab turgan bo'lishi mumkin */ }
  }
  console.log(`\n${steps.filter((s) => s.ok).length}/${steps.length} qadam o'tdi. (Vaqtinchalik dars, bo'lim va video o'chirildi.)`)
}

main().catch((e) => {
  console.error(e.message)
  process.exit(1)
})

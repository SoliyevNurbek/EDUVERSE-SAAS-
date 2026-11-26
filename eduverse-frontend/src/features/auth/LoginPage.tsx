import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, Fingerprint, KeyRound, Mail, ShieldCheck, Sparkles } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { api, ApiError } from '@/lib/api'
import type { Me } from '@/lib/types'
import { ErrorBox, Field, Input, SuccessBox } from '@/shared/components/ui'
import { useAuth } from './AuthContext'
import { GoogleButton } from './GoogleButton'
import { getPasskey, passkeyErrorMessage, passkeysSupported } from './webauthn'

type Mode = 'login' | 'register' | 'verify' | 'forgot' | 'reset'

interface AuthConfig {
  email: boolean
  google_client_id: string | null
}

interface Challenge {
  challenge_id: string
  email: string
  debug_code?: string
  needs_verification?: boolean
}

interface TokenResult {
  token: string
  user: Me
}

const demoAccounts = [
  ['admin@eduverse.uz', 'Platforma administratori'],
  ['dilnoza@bilim.uz', 'Markaz administratori'],
  ['aziz@bilim.uz', "O'qituvchi"],
  ['jasur@eduverse.uz', "O'quvchi"],
  ['nodira@eduverse.uz', 'Ota-ona'],
  ['sardor@eduverse.uz', "Mustaqil o'qituvchi"],
] as const

const titles: Record<Mode, [string, string]> = {
  login: ['Xush kelibsiz', 'Hisobingizga kiring va ta\'lim sayohatingizni davom ettiring.'],
  register: ['Hisob yarating', 'Bir necha soniyada ro\'yxatdan o\'ting — emailingizni kod bilan tasdiqlaysiz.'],
  verify: ['Emailni tasdiqlang', 'Emailingizga yuborilgan 6 xonali kodni kiriting.'],
  forgot: ['Parolni tiklash', 'Emailingizni kiriting — tiklash kodini yuboramiz.'],
  reset: ['Yangi parol', 'Emailga kelgan kod va yangi parolni kiriting.'],
}

export function LoginPage() {
  const { user, signIn } = useAuth()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const rawBack = params.get('qaytish') || '/kabinet'
  const back = rawBack.startsWith('/') && !rawBack.startsWith('//') ? rawBack : '/kabinet'

  const [mode, setMode] = useState<Mode>(params.get('rejim') === 'royxat' ? 'register' : 'login')
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [password2, setPassword2] = useState('')
  const [code, setCode] = useState('')
  const [challenge, setChallenge] = useState<Challenge | null>(null)
  const [notice, setNotice] = useState<string | null>(null)

  const config = useQuery({
    queryKey: ['auth-config'],
    queryFn: async () => (await api<AuthConfig>('/auth/config')).data,
    staleTime: 5 * 60_000,
  })

  const finish = async (res: { data: TokenResult }) => {
    await signIn(res.data.token)
    navigate(back, { replace: true })
  }

  const toChallenge = (next: Mode) => (res: { data: Challenge; message?: string }) => {
    setChallenge(res.data)
    setCode(res.data.debug_code ?? '')
    setNotice(res.message ?? null)
    setMode(next)
  }

  const submit = useMutation({
    mutationFn: async (m: Mode) => {
      switch (m) {
        case 'login': {
          const res = await api<TokenResult | Challenge>('/auth/login', { method: 'POST', body: { email, password } })
          if ('token' in res.data) return finish(res as { data: TokenResult })
          return toChallenge('verify')(res as { data: Challenge; message?: string })
        }
        case 'register':
          return toChallenge('verify')(await api<Challenge>('/auth/register', {
            method: 'POST', body: { name, email, password, password_confirmation: password2 },
          }))
        case 'verify':
          return finish(await api<TokenResult>('/auth/email/verify', { method: 'POST', body: { challenge_id: challenge?.challenge_id, code } }))
        case 'forgot':
          return toChallenge('reset')(await api<Challenge>('/auth/password/forgot', { method: 'POST', body: { email } }))
        case 'reset':
          return finish(await api<TokenResult>('/auth/password/reset', {
            method: 'POST', body: { challenge_id: challenge?.challenge_id, code, password, password_confirmation: password2 },
          }))
      }
    },
  })

  const resend = useMutation({
    mutationFn: () => api<Challenge>(mode === 'reset' ? '/auth/password/forgot' : '/auth/email/resend', { method: 'POST', body: { email: challenge?.email ?? email } }),
    onSuccess: (res) => toChallenge(mode)(res),
  })

  const google = useMutation({
    mutationFn: (credential: string) => api<TokenResult>('/auth/google', { method: 'POST', body: { credential } }),
    onSuccess: finish,
  })

  const passkey = useMutation({
    mutationFn: async () => {
      const start = (await api<{ challenge_id: string; options: Record<string, unknown> }>('/auth/passkey/options', { method: 'POST' })).data
      let credential: Record<string, unknown>
      try {
        credential = await getPasskey(start.options)
      } catch (e) {
        const message = passkeyErrorMessage(e)
        if (message === null) return null // foydalanuvchi oynani yopdi
        throw new Error(message)
      }
      return finish(await api<TokenResult>('/auth/passkey/login', { method: 'POST', body: { challenge_id: start.challenge_id, credential } }))
    },
  })

  if (user) return <Navigate to={back} replace />

  const go = (m: Mode) => {
    submit.reset()
    setNotice(null)
    setCode('')
    setMode(m)
  }

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    submit.mutate(mode)
  }

  const fieldError = (key: string) =>
    submit.error instanceof ApiError ? submit.error.errors?.[key]?.[0] : undefined

  const [title, subtitle] = titles[mode]
  const googleId = config.data?.google_client_id
  const showSocial = mode === 'login' || mode === 'register'

  return (
    <div className="auth-screen">
      <aside className="auth-aside" aria-hidden="true">
        <Link to="/" className="auth-brand">
          <span className="brand-mark">E</span>
          <span>EDUVERSE</span>
        </Link>
        <div className="auth-aside-copy">
          <p className="eyebrow eyebrow-gold">Bilim — eng qimmatli sarmoya</p>
          <h2>O'zbekistonning eng yaxshi o'quv markazlari — bir joyda.</h2>
          <ul>
            <li><Sparkles size={16} /> Video darslar, jadval va davomat</li>
            <li><ShieldCheck size={16} /> Ota-onalarga Telegram orqali xabarlar</li>
            <li><KeyRound size={16} /> Passkey, Google yoki email bilan xavfsiz kirish</li>
          </ul>
        </div>
        <p className="auth-aside-foot">© EDUVERSE — ta'lim platformasi</p>
      </aside>

      <main className="auth-main">
        <div className="auth-card">
          <Link to="/" className="auth-back"><ArrowLeft size={14} /> Bosh sahifa</Link>
          <p className="eyebrow">{mode === 'register' ? "RO'YXATDAN O'TISH" : 'KIRISH'}</p>
          <h1 className="display-title">{title}</h1>
          <p className="mt-2 text-sm text-muted-foreground">{subtitle}</p>

          {showSocial && (
            <>
              {googleId ? (
                <div className="mt-7">
                  <GoogleButton clientId={googleId} text={mode === 'register' ? 'signup_with' : 'continue_with'} onCredential={(c) => google.mutate(c)} />
                  {google.isPending && <p className="mt-2 text-center text-xs text-muted-foreground">Google tekshirilmoqda…</p>}
                  {google.error && <div className="mt-3"><ErrorBox error={google.error} /></div>}
                </div>
              ) : config.isSuccess && import.meta.env.DEV ? (
                <p className="auth-hint mt-7">
                  Google tugmasi uchun backend <code>.env</code> ga <code>GOOGLE_CLIENT_ID</code> yozing.
                </p>
              ) : null}
              {mode === 'login' && passkeysSupported() && (
                <div className={googleId ? 'mt-3' : 'mt-7'}>
                  <Button type="button" size="lg" variant="outline" className="w-full gap-2" disabled={passkey.isPending} onClick={() => passkey.mutate()}>
                    <Fingerprint size={18} aria-hidden="true" />
                    {passkey.isPending ? 'Kuting…' : 'Passkey bilan kirish'}
                  </Button>
                  {passkey.error && <div className="mt-3"><ErrorBox error={passkey.error} /></div>}
                </div>
              )}
              {(googleId || import.meta.env.DEV || (mode === 'login' && passkeysSupported())) && <div className="auth-divider"><span>yoki email bilan</span></div>}
            </>
          )}

          <form className={`grid gap-4 ${showSocial ? '' : 'mt-7'}`} onSubmit={onSubmit}>
            {notice && <SuccessBox>{notice}</SuccessBox>}
            {challenge?.debug_code && (mode === 'verify' || mode === 'reset') && (
              <p className="auth-hint">Sinov rejimi: email yuborilmadi (log), kod — <strong>{challenge.debug_code}</strong></p>
            )}

            {mode === 'register' && (
              <Field label="Ism familiya" error={fieldError('name')}>
                <Input value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" required minLength={2} placeholder="Ali Valiyev" />
              </Field>
            )}

            {(mode === 'login' || mode === 'register' || mode === 'forgot') && (
              <Field label="Email" error={fieldError('email')}>
                <div className="input-icon">
                  <Mail size={16} aria-hidden="true" />
                  <Input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" required placeholder="siz@gmail.com" />
                </div>
              </Field>
            )}

            {(mode === 'verify' || mode === 'reset') && (
              <Field label="Tasdiqlash kodi" hint={<>Kod <strong>{challenge?.email}</strong> manziliga yuborildi.</>} error={fieldError('code')}>
                <Input className="code-input" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code}
                  onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} required placeholder="••••••" />
              </Field>
            )}

            {(mode === 'login' || mode === 'register' || mode === 'reset') && (
              <Field
                label={mode === 'reset' ? 'Yangi parol' : 'Parol'}
                hint={mode !== 'login' ? 'Kamida 8 belgi, harf va raqam bilan.' : undefined}
                error={fieldError('password')}
              >
                <Input type="password" value={password} onChange={(e) => setPassword(e.target.value)}
                  autoComplete={mode === 'login' ? 'current-password' : 'new-password'} required minLength={mode === 'login' ? 1 : 8} />
              </Field>
            )}

            {(mode === 'register' || mode === 'reset') && (
              <Field label="Parolni takrorlang">
                <Input type="password" value={password2} onChange={(e) => setPassword2(e.target.value)} autoComplete="new-password" required />
              </Field>
            )}

            {mode === 'login' && (
              <button type="button" className="auth-link justify-self-end text-xs" onClick={() => go('forgot')}>Parolni unutdingizmi?</button>
            )}

            {submit.error && !fieldError('email') && !fieldError('password') && !fieldError('code') && !fieldError('name') && <ErrorBox error={submit.error} />}

            <Button size="lg" type="submit" className="btn-luxe" disabled={submit.isPending}>
              {submit.isPending ? 'Kuting…' : {
                login: 'Kirish', register: "Ro'yxatdan o'tish", verify: 'Tasdiqlash', forgot: 'Kod yuborish', reset: 'Parolni saqlash',
              }[mode]}
            </Button>

            {(mode === 'verify' || mode === 'reset') && (
              <div className="flex justify-between text-xs">
                <button type="button" className="auth-link" onClick={() => go('login')}>Orqaga</button>
                <button type="button" className="auth-link" disabled={resend.isPending} onClick={() => resend.mutate()}>
                  {resend.isPending ? 'Yuborilmoqda…' : 'Kodni qayta yuborish'}
                </button>
              </div>
            )}
          </form>

          <p className="mt-6 text-center text-sm text-muted-foreground">
            {mode === 'register' ? (
              <>Hisobingiz bormi? <button type="button" className="auth-link" onClick={() => go('login')}>Kirish</button></>
            ) : mode === 'login' ? (
              <>EDUVERSE'da yangimisiz? <button type="button" className="auth-link" onClick={() => go('register')}>Hisob yaratish</button></>
            ) : mode === 'forgot' ? (
              <button type="button" className="auth-link" onClick={() => go('login')}>Kirish sahifasiga qaytish</button>
            ) : null}
          </p>

          {import.meta.env.DEV && mode === 'login' && (
            <details className="auth-demo">
              <summary>Namuna hisoblar (parol: Demo12345)</summary>
              <ul>
                {demoAccounts.map(([e, label]) => (
                  <li key={e}>
                    <button type="button" onClick={() => { setEmail(e); setPassword('Demo12345') }}>
                      <span>{e}</span><small>{label}</small>
                    </button>
                  </li>
                ))}
              </ul>
            </details>
          )}
        </div>
      </main>
    </div>
  )
}

import { useMutation } from '@tanstack/react-query'
import { useState } from 'react'
import { Navigate, useNavigate, useSearchParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import type { Me } from '@/lib/types'
import { Card, ErrorBox, Field, Input } from '@/shared/components/ui'
import { useAuth } from './AuthContext'

interface SendResult {
  challenge_id: string
  phone: string
  expires_at: string
  debug_code?: string
}

const demoAccounts = [
  ['+998900000001', 'Platforma administratori'],
  ['+998900000002', 'Markaz administratori'],
  ['+998900000003', "O'qituvchi"],
  ['+998900000004', "O'quvchi"],
  ['+998900000005', 'Ota-ona'],
  ['+998900000006', "Mustaqil o'qituvchi"],
] as const

export function LoginPage() {
  const { user, signIn } = useAuth()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const back = params.get('qaytish') || '/kabinet'
  const [phone, setPhone] = useState('+998')
  const [code, setCode] = useState('')
  const [name, setName] = useState('')
  const [challenge, setChallenge] = useState<SendResult | null>(null)

  const send = useMutation({
    mutationFn: (value: string) => api<SendResult>('/auth/otp/send', { method: 'POST', body: { phone: value } }),
    onSuccess: (res) => {
      setChallenge(res.data)
      setCode(res.data.debug_code ?? '')
    },
  })

  const verify = useMutation({
    mutationFn: () =>
      api<{ token: string; user: Me; is_new: boolean }>('/auth/otp/verify', {
        method: 'POST',
        body: { challenge_id: challenge?.challenge_id, code, name: name || null },
      }),
    onSuccess: async (res) => {
      await signIn(res.data.token)
      navigate(back.startsWith('/') ? back : '/kabinet', { replace: true })
    },
  })

  if (user) return <Navigate to={back.startsWith('/') ? back : '/kabinet'} replace />

  return (
    <div className="mx-auto grid max-w-md gap-6 py-6">
      <div>
        <p className="eyebrow">KIRISH</p>
        <h1 className="text-3xl font-semibold tracking-tight">EDUVERSE'ga kirish</h1>
        <p className="mt-2 text-sm text-muted-foreground">
          Telefon raqamingizni kiriting — SMS orqali tasdiqlash kodi yuboramiz. Hisob bo'lmasa, avtomatik yaratiladi.
        </p>
      </div>

      <Card className="grid gap-4">
        {!challenge ? (
          <form
            className="grid gap-4"
            onSubmit={(e) => {
              e.preventDefault()
              send.mutate(phone)
            }}
          >
            <Field label="Telefon raqami" hint="Masalan: +998 90 123 45 67">
              <Input type="tel" inputMode="tel" autoComplete="tel" value={phone} onChange={(e) => setPhone(e.target.value)} required />
            </Field>
            {send.error && <ErrorBox error={send.error} />}
            <Button size="lg" type="submit" disabled={send.isPending}>
              {send.isPending ? 'Yuborilmoqda…' : 'Kod olish'}
            </Button>
          </form>
        ) : (
          <form
            className="grid gap-4"
            onSubmit={(e) => {
              e.preventDefault()
              verify.mutate()
            }}
          >
            <p className="text-sm text-muted-foreground">
              Kod <strong className="text-foreground">{challenge.phone}</strong> raqamiga yuborildi.
            </p>
            {challenge.debug_code && (
              <div className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-800">
                Sinov rejimi: SMS yuborilmadi, kod — <strong>{challenge.debug_code}</strong>
              </div>
            )}
            <Field label="Tasdiqlash kodi">
              <Input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} required />
            </Field>
            <Field label="Ismingiz (yangi foydalanuvchilar uchun)">
              <Input value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" placeholder="Ism Familiya" />
            </Field>
            {verify.error && <ErrorBox error={verify.error} />}
            <Button size="lg" type="submit" disabled={verify.isPending || code.length !== 6}>
              {verify.isPending ? 'Tekshirilmoqda…' : 'Kirish'}
            </Button>
            <Button type="button" variant="ghost" onClick={() => { setChallenge(null); verify.reset() }}>
              Raqamni o'zgartirish
            </Button>
          </form>
        )}
      </Card>

      {import.meta.env.DEV && (
      <Card className="grid gap-2 text-sm">
        <p className="font-medium">Namuna hisoblar (sinov uchun)</p>
        <ul className="grid gap-1">
          {demoAccounts.map(([p, label]) => (
            <li key={p}>
              <button
                type="button"
                className="w-full rounded-md px-2 py-1.5 text-left hover:bg-muted"
                onClick={() => {
                  setPhone(p)
                  setChallenge(null)
                  send.mutate(p)
                }}
              >
                <span className="font-mono">{p}</span> — <span className="text-muted-foreground">{label}</span>
              </button>
            </li>
          ))}
        </ul>
      </Card>
      )}
    </div>
  )
}

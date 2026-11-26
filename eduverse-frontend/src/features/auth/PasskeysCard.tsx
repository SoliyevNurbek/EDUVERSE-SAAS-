import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Fingerprint, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { formatDate } from '@/lib/format'
import type { PasskeyItem } from '@/lib/types'
import { Badge, Card, ErrorBox, Input, Loading, SuccessBox } from '@/shared/components/ui'
import { useAuth } from './AuthContext'
import { createPasskey, passkeyErrorMessage, passkeysSupported } from './webauthn'

interface Start {
  challenge_id: string
  options: Record<string, unknown>
}

/** Profil → Xavfsizlik: passkeylarni qo'shish, nomlash va o'chirish. */
export function PasskeysCard() {
  const { refresh } = useAuth()
  const queryClient = useQueryClient()
  const [name, setName] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const supported = passkeysSupported()

  const list = useQuery({
    queryKey: ['passkeys'],
    queryFn: async () => (await api<PasskeyItem[]>('/passkeys')).data,
  })

  const done = async (message: string) => {
    setNotice(message)
    await queryClient.invalidateQueries({ queryKey: ['passkeys'] })
    await refresh()
  }

  const add = useMutation({
    mutationFn: async () => {
      setNotice(null)
      const start = (await api<Start>('/passkeys/options', { method: 'POST' })).data
      let credential: Record<string, unknown>
      try {
        credential = await createPasskey(start.options)
      } catch (e) {
        const message = passkeyErrorMessage(e)
        if (message === null) return null // foydalanuvchi oynani yopdi
        throw new Error(message)
      }
      return api<PasskeyItem>('/passkeys', { method: 'POST', body: { challenge_id: start.challenge_id, credential, name: name.trim() || undefined } })
    },
    onSuccess: async (res) => {
      if (!res) return
      setName('')
      await done(`«${res.data.name}» qo'shildi. Endi shu qurilma bilan parolsiz kirishingiz mumkin.`)
    },
  })

  const remove = useMutation({
    mutationFn: (id: string) => api(`/passkeys/${id}`, { method: 'DELETE' }),
    onSuccess: () => done("Passkey o'chirildi."),
  })

  return (
    <Card className="grid gap-3">
      <div className="flex items-center gap-2">
        <Fingerprint size={18} aria-hidden="true" />
        <h2 className="font-semibold">Passkeylar</h2>
      </div>
      <p className="text-sm text-muted-foreground">
        Barmoq izi, Face ID yoki telefon qulfi bilan parolsiz kirish. Kalit qurilmangizda qoladi — fishing saytlarda ishlamaydi.
      </p>

      {list.isLoading && <Loading />}
      {list.error && <ErrorBox error={list.error} />}
      {list.data && list.data.length > 0 && (
        <ul className="grid gap-2">
          {list.data.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2 text-sm">
              <span className="flex-1 font-medium">{p.name}</span>
              {p.synced && <Badge tone="success">Sinxronlangan</Badge>}
              <span className="text-xs text-muted-foreground">
                {p.last_used_at ? `Oxirgi marta: ${formatDate(p.last_used_at)}` : `Qo'shilgan: ${formatDate(p.created_at)}`}
              </span>
              <Button
                size="sm"
                variant="outline"
                aria-label={`${p.name} ni o'chirish`}
                disabled={remove.isPending}
                onClick={() => {
                  if (window.confirm(`«${p.name}» passkeyini o'chirasizmi? Bu qurilma bilan endi kira olmaysiz.`)) remove.mutate(p.id)
                }}
              >
                <Trash2 size={14} />
              </Button>
            </li>
          ))}
        </ul>
      )}

      {supported ? (
        <form
          className="flex flex-wrap gap-2"
          onSubmit={(e) => {
            e.preventDefault()
            add.mutate()
          }}
        >
          <Input className="min-w-40 flex-1" value={name} onChange={(e) => setName(e.target.value)} maxLength={80}
            placeholder="Nomi, masalan: iPhone" aria-label="Passkey nomi" />
          <Button type="submit" disabled={add.isPending}>{add.isPending ? 'Kuting…' : "Passkey qo'shish"}</Button>
        </form>
      ) : (
        <p className="text-sm text-muted-foreground">Bu brauzer passkeyni qo'llab-quvvatlamaydi (yoki sahifa https orqali ochilmagan).</p>
      )}

      {add.error && <ErrorBox error={add.error} />}
      {remove.error && <ErrorBox error={remove.error} />}
      {notice && <SuccessBox>{notice}</SuccessBox>}
    </Card>
  )
}

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Send } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { api } from '@/lib/api'
import type { TenantSummary } from '@/lib/types'
import { Card, ErrorBox } from '@/shared/components/ui'

interface LinkToken {
  token: string
  expires_at: string
  deep_link: string | null
  bot_configured: boolean
}

interface CenterBot {
  tenant: TenantSummary
  bot_username: string
  linked: boolean
  telegram_username: string | null
}

/** Ulanish havolasini ochadi; foydalanuvchi botda «Start» bosgach, ro'yxat yangilanadi. */
function useTelegramLink() {
  const queryClient = useQueryClient()
  const { refresh } = useAuth()

  const create = useMutation({
    mutationFn: (tenant?: string) => api<LinkToken>('/telegram/link-tokens', { method: 'POST', body: tenant ? { tenant } : {} }),
    onSuccess: (res) => {
      if (res.data.deep_link) window.open(res.data.deep_link, '_blank', 'noopener')
    },
  })

  const unlink = useMutation({
    mutationFn: (tenant?: string) => api(`/telegram/account${tenant ? `?tenant=${encodeURIComponent(tenant)}` : ''}`, { method: 'DELETE' }),
    onSuccess: async () => {
      await refresh()
      queryClient.invalidateQueries({ queryKey: ['telegram-bots'] })
    },
  })

  return { create, unlink }
}

export function TelegramCard() {
  const { user, refresh } = useAuth()
  const queryClient = useQueryClient()
  const { create, unlink } = useTelegramLink()

  const bots = useQuery({
    queryKey: ['telegram-bots'],
    queryFn: async () => (await api<CenterBot[]>('/telegram/bots')).data,
  })

  const recheck = async () => {
    await refresh()
    await queryClient.invalidateQueries({ queryKey: ['telegram-bots'] })
  }

  const centerBots = bots.data ?? []

  return (
    <Card className="grid gap-4">
      <div>
        <h2 className="flex items-center gap-2 text-xl">
          <Send className="size-4 text-gold-strong" aria-hidden="true" /> Telegram xabarnomalari
        </h2>
        <p className="mt-1 text-sm text-muted-foreground">
          Darslar, davomat, to'lovlar va farzandingiz natijalari haqidagi xabarlar o'quv markazingiz botidan keladi.
        </p>
      </div>

      {centerBots.length > 0 && (
        <ul className="grid gap-2">
          {centerBots.map((b) => (
            <li key={b.tenant.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-background/60 px-4 py-3">
              <div className="min-w-0">
                <p className="font-medium">{b.tenant.name}</p>
                <p className="text-xs text-muted-foreground">
                  @{b.bot_username}
                  {b.linked && <> · <span className="text-emerald-700">ulangan{b.telegram_username ? ` (@${b.telegram_username})` : ''}</span></>}
                </p>
              </div>
              {b.linked ? (
                <Button size="sm" variant="ghost" disabled={unlink.isPending} onClick={() => unlink.mutate(b.tenant.slug)}>Uzish</Button>
              ) : (
                <Button size="sm" disabled={create.isPending} onClick={() => create.mutate(b.tenant.slug)}>Botga ulanish</Button>
              )}
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-border px-4 py-3">
        <div>
          <p className="text-sm font-medium">EDUVERSE umumiy boti</p>
          <p className="text-xs text-muted-foreground">
            {user?.telegram.linked
              ? <span className="inline-flex items-center gap-1 text-emerald-700"><CheckCircle2 className="size-3" /> ulangan{user.telegram.username ? ` (@${user.telegram.username})` : ''}</span>
              : 'Markaz boti bo\'lmagan xabarlar uchun (ota-ona bog\'lanishi va h.k.)'}
          </p>
        </div>
        {user?.telegram.linked ? (
          <Button size="sm" variant="ghost" disabled={unlink.isPending} onClick={() => unlink.mutate(undefined)}>Uzish</Button>
        ) : (
          <Button size="sm" variant="outline" disabled={create.isPending} onClick={() => create.mutate(undefined)}>Ulash</Button>
        )}
      </div>

      {create.data && !create.data.data.deep_link && (
        <p className="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
          Umumiy bot hali sozlanmagan (backend .env: TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME).
        </p>
      )}
      {create.data?.data.deep_link && (
        <p className="text-xs text-muted-foreground">
          Bot ochilmadi? <a href={create.data.data.deep_link} target="_blank" rel="noreferrer">Shu havolani bosing</a>, botda
          «Start» ni bosing, so'ng{' '}
          <button type="button" className="auth-link" onClick={recheck}>holatni yangilang</button>.
        </p>
      )}
      {(create.error || unlink.error || bots.error) && <ErrorBox error={create.error ?? unlink.error ?? bots.error} />}
    </Card>
  )
}

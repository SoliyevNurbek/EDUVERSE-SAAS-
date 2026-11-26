import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bot, CheckCircle2, ExternalLink, Send, Unplug } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { Badge, Card, ErrorBox, Field, Input, Loading, Stat, SuccessBox } from '@/shared/components/ui'

interface BotState {
  connected: boolean
  id?: string
  bot_username?: string
  bot_name?: string | null
  status?: 'active' | 'error'
  delivery_mode?: 'webhook' | 'polling'
  last_error?: string | null
  connected_at?: string | null
  linked_users?: number
  admin_linked?: boolean
  messages?: { sent: number; failed: number }
}

/**
 * Markaz o'z Telegram botini ulaydi. O'quvchi va ota-onalarga markaz xabarlari
 * (davomat, dars eslatmalari, kursga yozilish) shu bot nomidan boradi.
 */
export function IntegrationsTab({ slug }: { slug: string }) {
  const queryClient = useQueryClient()
  const [token, setToken] = useState('')
  const [replacing, setReplacing] = useState(false)
  const key = ['center', slug, 'telegram-bot']

  const bot = useQuery({
    queryKey: key,
    queryFn: async () => (await api<BotState>(`/t/${slug}/admin/telegram-bot`)).data,
  })

  const connect = useMutation({
    mutationFn: () => api<BotState>(`/t/${slug}/admin/telegram-bot`, { method: 'PUT', body: { token: token.trim() } }),
    onSuccess: (res) => {
      setToken('')
      setReplacing(false)
      queryClient.setQueryData(key, res.data)
    },
  })

  const test = useMutation({
    mutationFn: () => api(`/t/${slug}/admin/telegram-bot/test`, { method: 'POST' }),
    onSettled: () => queryClient.invalidateQueries({ queryKey: key }),
  })

  const disconnect = useMutation({
    mutationFn: () => api(`/t/${slug}/admin/telegram-bot`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })

  const linkSelf = useMutation({
    mutationFn: () => api<{ deep_link: string | null }>('/telegram/link-tokens', { method: 'POST', body: { tenant: slug } }),
    onSuccess: (res) => {
      if (res.data.deep_link) window.open(res.data.deep_link, '_blank', 'noopener')
    },
  })

  if (bot.isLoading) return <Loading />
  if (bot.error) return <ErrorBox error={bot.error} />
  const b = bot.data!

  const tokenForm = (
    <form
      className="grid gap-3"
      onSubmit={(e) => {
        e.preventDefault()
        connect.mutate()
      }}
    >
      <Field label="Bot tokeni" hint="Token shifrlangan holda saqlanadi va hech kimga ko'rsatilmaydi.">
        <Input value={token} onChange={(e) => setToken(e.target.value)} placeholder="123456789:AAH..." autoComplete="off" spellCheck={false} required className="font-mono" />
      </Field>
      {connect.error && <ErrorBox error={connect.error} />}
      <div className="flex gap-2">
        <Button type="submit" size="lg" disabled={connect.isPending || token.trim().length < 20}>
          {connect.isPending ? 'Tekshirilmoqda…' : 'Botni ulash'}
        </Button>
        {replacing && <Button type="button" variant="ghost" size="lg" onClick={() => setReplacing(false)}>Bekor qilish</Button>}
      </div>
    </form>
  )

  if (!b.connected) {
    return (
      <div className="grid gap-6 lg:grid-cols-[1.1fr_1fr]">
        <Card className="grid gap-5">
          <div className="flex items-center gap-3">
            <span className="workspace-icon"><Bot size={20} strokeWidth={1.6} /></span>
            <div>
              <h2 className="text-xl">Markazingizning Telegram boti</h2>
              <p className="text-sm text-muted-foreground">O'quvchi va ota-onalarga xabarlar sizning botingiz nomidan boradi.</p>
            </div>
          </div>
          {tokenForm}
          {disconnect.isSuccess && <SuccessBox>{disconnect.data.message}</SuccessBox>}
        </Card>
        <Card className="grid gap-3 text-sm">
          <h3 className="text-lg">Botni qanday yaratish kerak?</h3>
          <ol className="grid list-decimal gap-2 pl-5 text-muted-foreground">
            <li>Telegramda <a href="https://t.me/BotFather" target="_blank" rel="noreferrer">@BotFather</a> ni oching.</li>
            <li><code>/newbot</code> buyrug'ini yuboring, botga nom va <code>..._bot</code> bilan tugaydigan username bering.</li>
            <li>BotFather bergan tokenni nusxalab, chapdagi maydonga qo'ying.</li>
            <li>Ulangandan so'ng o'quvchi va ota-onalar kabinetida «Botga ulanish» tugmasi paydo bo'ladi.</li>
          </ol>
          <p className="text-xs text-muted-foreground">Bot ulanmaguncha xabarlar EDUVERSE umumiy boti orqali yuboriladi.</p>
        </Card>
      </div>
    )
  }

  return (
    <div className="grid gap-6">
      <Card className="grid gap-5">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="flex items-center gap-3">
            <span className="workspace-icon"><Bot size={20} strokeWidth={1.6} /></span>
            <div>
              <h2 className="text-xl">{b.bot_name ?? b.bot_username}</h2>
              <a href={`https://t.me/${b.bot_username}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm">
                @{b.bot_username} <ExternalLink className="size-3" />
              </a>
            </div>
          </div>
          <div className="flex flex-wrap gap-2">
            <Badge tone={b.status === 'active' ? 'success' : 'danger'}>{b.status === 'active' ? 'Faol' : 'Xatolik'}</Badge>
            <Badge tone="info">{b.delivery_mode === 'webhook' ? 'Webhook' : 'Polling (lokal)'}</Badge>
          </div>
        </div>

        {b.last_error && <ErrorBox error={new Error(b.last_error)} />}
        {b.delivery_mode === 'polling' && (
          <p className="auth-hint">
            Server HTTPS manzilda emas — bot polling rejimida. Lokal kompyuterda <code>php artisan telegram:poll</code> buyrug'i
            ishlab turishi kerak (botga /start yuborganlarni ulaydi). Saytni HTTPS domenga qo'ysangiz, qayta ulang — webhook avtomatik o'rnatiladi.
          </p>
        )}

        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Stat label="Ulangan foydalanuvchilar" value={b.linked_users ?? 0} />
          <Stat label="Yuborilgan xabarlar" value={b.messages?.sent ?? 0} />
          <Stat label="Yuborilmagan" value={b.messages?.failed ?? 0} />
          <Stat label="Ulangan sana" value={b.connected_at ? formatDate(b.connected_at) : '—'} />
        </div>

        <div className="flex flex-wrap gap-2">
          {b.admin_linked ? (
            <Button onClick={() => test.mutate()} disabled={test.isPending}>
              <Send /> {test.isPending ? 'Yuborilmoqda…' : 'Sinov xabarini yuborish'}
            </Button>
          ) : (
            <Button onClick={() => linkSelf.mutate()} disabled={linkSelf.isPending}>
              <Send /> Botga o'zimni ulash
            </Button>
          )}
          {b.admin_linked && <span className="inline-flex items-center gap-1 self-center text-xs text-emerald-700"><CheckCircle2 className="size-3.5" /> Siz botga ulangansiz</span>}
          <Button variant="outline" onClick={() => setReplacing(true)}>Tokenni almashtirish</Button>
          <Button
            variant="destructive"
            disabled={disconnect.isPending}
            onClick={() => {
              if (confirm('Botni uzasizmi? Ulangan foydalanuvchilar keyin qayta ulanishi kerak bo\'ladi.')) disconnect.mutate()
            }}
          >
            <Unplug /> Uzish
          </Button>
        </div>
        {test.isSuccess && <SuccessBox>{test.data.message}</SuccessBox>}
        {test.error && <ErrorBox error={test.error} />}
        {linkSelf.data?.data.deep_link && (
          <p className="text-xs text-muted-foreground">
            Bot ochilmadi? <a href={linkSelf.data.data.deep_link} target="_blank" rel="noreferrer">Shu havolani bosing</a>, «Start» ni bosing va{' '}
            <button type="button" className="auth-link" onClick={() => bot.refetch()}>holatni yangilang</button>.
          </p>
        )}
        {replacing && tokenForm}
      </Card>

      <Card className="grid gap-2 text-sm">
        <h3 className="text-lg">Bot orqali qanday xabarlar boradi?</h3>
        <ul className="grid gap-1.5 text-muted-foreground">
          <li>• Ota-onaga: farzandi darsga kelmasa yoki kechiksa</li>
          <li>• O'quvchi va ota-onaga: dars eslatmasi, dars bekor qilinishi</li>
          <li>• Kursga yozilish va kursni tugatish tabriklari</li>
        </ul>
      </Card>
    </div>
  )
}

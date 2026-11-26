import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Send } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { api } from '@/lib/api'
import { Card, ErrorBox } from '@/shared/components/ui'

interface LinkToken {
  token: string
  expires_at: string
  deep_link: string | null
  bot_configured: boolean
}

export function TelegramCard() {
  const { user, refresh } = useAuth()
  const queryClient = useQueryClient()

  const create = useMutation({
    mutationFn: () => api<LinkToken>('/telegram/link-tokens', { method: 'POST' }),
    onSuccess: (res) => {
      if (res.data.deep_link) window.open(res.data.deep_link, '_blank', 'noopener')
    },
  })

  const unlink = useMutation({
    mutationFn: () => api('/telegram/account', { method: 'DELETE' }),
    onSuccess: async () => {
      await refresh()
      queryClient.invalidateQueries({ queryKey: ['me'] })
    },
  })

  return (
    <Card className="grid gap-3">
      <h2 className="flex items-center gap-2 font-semibold">
        <Send className="size-4" aria-hidden="true" /> Telegram xabarnomalari
      </h2>
      {user?.telegram.linked ? (
        <>
          <p className="text-sm text-muted-foreground">
            Telegram ulangan{user.telegram.username ? `: @${user.telegram.username}` : ''}. Kursga yozilish, to'lov va
            natijalar haqida xabarlar shu yerga keladi.
          </p>
          <Button variant="outline" onClick={() => unlink.mutate()} disabled={unlink.isPending}>Uzish</Button>
        </>
      ) : (
        <>
          <p className="text-sm text-muted-foreground">
            Telegramni ulang — kurs, to'lov va farzandingiz natijalari haqidagi xabarlarni botdan olasiz.
          </p>
          <Button onClick={() => create.mutate()} disabled={create.isPending}>Telegramni ulash</Button>
          {create.data && !create.data.data.bot_configured && (
            <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
              Telegram bot hali sozlanmagan. Administrator backend .env faylida TELEGRAM_BOT_TOKEN,
              TELEGRAM_BOT_USERNAME va TELEGRAM_WEBHOOK_SECRET ni to'ldirishi kerak.
            </p>
          )}
          {create.data?.data.deep_link && (
            <p className="text-xs text-muted-foreground">
              Bot ochilmadi?{' '}
              <a href={create.data.data.deep_link} target="_blank" rel="noreferrer">Shu havolani bosing</a>, keyin
              botda «Start» tugmasini bosing va sahifani yangilang.
            </p>
          )}
        </>
      )}
      {(create.error || unlink.error) && <ErrorBox error={create.error ?? unlink.error} />}
    </Card>
  )
}

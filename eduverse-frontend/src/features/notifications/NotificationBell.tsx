import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CheckCheck, Mail, Send } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { api } from '@/lib/api'
import { formatDate } from '@/lib/format'
import type { AppNotification } from '@/lib/types'

const KEY = ['notifications']

/** Topbar'dagi qo'ng'iroqcha: davomat, dars, kurs va ota-ona xabarlari sayt ichida ham ko'rinadi. */
export function NotificationBell() {
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(false)
  const root = useRef<HTMLDivElement>(null)

  const list = useQuery({
    queryKey: KEY,
    queryFn: async () => {
      const res = await api<AppNotification[]>('/notifications')
      return { items: res.data, unread: res.meta?.unread ?? 0 }
    },
    refetchInterval: 60_000,
    refetchOnWindowFocus: true,
  })

  const markAll = useMutation({
    mutationFn: () => api('/notifications/read-all', { method: 'POST' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: KEY }),
  })

  const markOne = useMutation({
    mutationFn: (id: string) => api(`/notifications/${id}/read`, { method: 'POST' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: KEY }),
  })

  useEffect(() => {
    if (!open) return
    const onClick = (e: MouseEvent) => {
      if (root.current && !root.current.contains(e.target as Node)) setOpen(false)
    }
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false)
    document.addEventListener('mousedown', onClick)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onClick)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  const unread = list.data?.unread ?? 0
  const items = list.data?.items ?? []

  return (
    <div className="notify" ref={root}>
      <button
        type="button"
        className="notify-trigger"
        aria-label={unread ? `Bildirishnomalar: ${unread} ta o'qilmagan` : 'Bildirishnomalar'}
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        <Bell size={17} strokeWidth={1.7} aria-hidden="true" />
        {unread > 0 && <span className="notify-count">{unread > 99 ? '99+' : unread}</span>}
      </button>

      {open && (
        <div className="notify-panel" role="dialog" aria-label="Bildirishnomalar">
          <div className="notify-head">
            <p className="font-display text-lg">Bildirishnomalar</p>
            {unread > 0 && (
              <button type="button" className="auth-link inline-flex items-center gap-1 text-xs" onClick={() => markAll.mutate()} disabled={markAll.isPending}>
                <CheckCheck size={14} aria-hidden="true" /> Barchasini o'qish
              </button>
            )}
          </div>

          {items.length === 0 ? (
            <p className="px-5 py-10 text-center text-sm text-muted-foreground">
              {list.isLoading ? 'Yuklanmoqda…' : 'Hozircha xabar yo\'q. Davomat, darslar va kurslar haqidagi xabarlar shu yerda paydo bo\'ladi.'}
            </p>
          ) : (
            <ul className="notify-list">
              {items.map((n) => (
                <li key={n.id}>
                  <button
                    type="button"
                    className={n.read ? 'notify-item' : 'notify-item is-unread'}
                    onClick={() => !n.read && markOne.mutate(n.id)}
                  >
                    <span className="notify-dot" aria-hidden="true" />
                    <span className="min-w-0 flex-1">
                      <span className="block whitespace-pre-line text-sm text-foreground">{n.body}</span>
                      <span className="mt-1 flex flex-wrap items-center gap-x-2 text-[11px] text-muted-foreground">
                        {n.tenant && <span>{n.tenant.name}</span>}
                        <span>{formatDate(n.created_at)}</span>
                        {n.channels.includes('telegram') && <span className="inline-flex items-center gap-0.5"><Send size={10} /> Telegram</span>}
                        {n.channels.includes('email') && <span className="inline-flex items-center gap-0.5"><Mail size={10} /> Email</span>}
                      </span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}

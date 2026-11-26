import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { api, openProtectedFile } from '@/lib/api'
import { formatDate, formatFileSize, formatPrice, paymentStatusLabels, roleLabels } from '@/lib/format'
import type { Member, Payment, Role, TenantSummary } from '@/lib/types'
import { TenantSelect } from '@/shared/components/TenantSelect'
import { Badge, Card, Empty, ErrorBox, Field, Input, Loading, PageHeader, Select, Stat, SuccessBox, Textarea } from '@/shared/components/ui'
import { useTenantPicker } from '@/shared/hooks/useTenantPicker'
import { IntegrationsTab } from './IntegrationsTab'

interface Overview {
  tenant: TenantSummary
  stats: {
    courses: number
    published_courses: number
    teachers: number
    students: number
    pending_payments: number
    revenue: string
    currency: string
  }
}

export function CenterAdminPage() {
  const { tenants, slug, setSlug } = useTenantPicker('center_admin')
  const [tab, setTab] = useState<'payments' | 'members' | 'integrations' | 'settings'>('payments')

  const overview = useQuery({
    queryKey: ['center', slug, 'overview'],
    enabled: !!slug,
    queryFn: async () => (await api<Overview>(`/t/${slug}/admin/overview`)).data,
  })

  if (tenants.length === 0) return <Empty title="Siz hech qaysi markazning administratori emassiz" />

  return (
    <div className="grid gap-6">
      <PageHeader
        eyebrow="MARKAZ ADMINISTRATSIYASI"
        title={overview.data?.tenant.name ?? 'Markaz'}
        description="To'lovlarni tasdiqlang, o'qituvchi va o'quvchilarni boshqaring."
        action={<TenantSelect tenants={tenants} value={slug} onChange={setSlug} />}
      />

      {overview.error && <ErrorBox error={overview.error} />}
      {overview.data && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
          <Stat label="Kurslar" value={`${overview.data.stats.published_courses}/${overview.data.stats.courses}`} />
          <Stat label="O'qituvchilar" value={overview.data.stats.teachers} />
          <Stat label="Faol o'quvchilar" value={overview.data.stats.students} />
          <Stat label="Kutilayotgan to'lovlar" value={overview.data.stats.pending_payments} />
          <Stat label="Tushum" value={formatPrice(overview.data.stats.revenue)} />
        </div>
      )}

      <div className="flex gap-2 border-b border-border">
        {([
          ['payments', "To'lovlar"],
          ['members', 'Xodimlar va o\'quvchilar'],
          ['integrations', 'Integratsiyalar'],
          ['settings', 'Sozlamalar'],
        ] as const).map(([value, label]) => (
          <button
            key={value}
            type="button"
            onClick={() => setTab(value)}
            className={`-mb-px border-b-2 px-3 py-2 text-sm ${tab === value ? 'border-gold-strong font-medium text-foreground' : 'border-transparent text-muted-foreground'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {slug && tab === 'payments' && <PaymentsTab slug={slug} />}
      {slug && tab === 'members' && <MembersTab slug={slug} />}
      {slug && tab === 'integrations' && <IntegrationsTab key={slug} slug={slug} />}
      {slug && tab === 'settings' && overview.data && <SettingsTab key={overview.data.tenant.id} slug={slug} tenant={overview.data.tenant} />}
    </div>
  )
}

function PaymentsTab({ slug }: { slug: string }) {
  const queryClient = useQueryClient()
  const [status, setStatus] = useState('pending')
  const payments = useQuery({
    queryKey: ['center', slug, 'payments', status],
    queryFn: async () => (await api<Payment[]>(`/t/${slug}/admin/payments`, { query: { status } })).data,
  })

  const [viewError, setViewError] = useState<unknown>(null)

  const decide = useMutation({
    mutationFn: ({ id, decision, note }: { id: string; decision: 'confirm' | 'reject'; note?: string }) =>
      api(`/t/${slug}/admin/payments/${id}/${decision}`, { method: 'POST', body: { note } }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['center', slug] }),
  })

  return (
    <div className="grid gap-3">
      <Select className="w-48" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Holat">
        <option value="pending">Tekshirilmoqda</option>
        <option value="paid">To'langan</option>
        <option value="rejected">Rad etilgan</option>
        <option value="cancelled">Bekor qilingan</option>
        <option value="">Barchasi</option>
      </Select>
      {payments.isLoading && <Loading />}
      {payments.error && <ErrorBox error={payments.error} />}
      {decide.error && <ErrorBox error={decide.error} />}
      {viewError != null && <ErrorBox error={viewError} />}
      {decide.data?.message && <SuccessBox>{decide.data.message}</SuccessBox>}
      {payments.data?.length === 0 && <Empty title="To'lovlar yo'q" />}
      {payments.data?.map((p) => (
        <Card key={p.id} className="flex flex-wrap items-center gap-4">
          <div className="min-w-0 flex-1">
            <p className="font-medium">{p.payer?.name} <span className="text-sm text-muted-foreground">{p.payer?.email ?? p.payer?.phone}</span></p>
            <p className="text-sm text-muted-foreground">{p.course?.title} · {formatDate(p.created_at)}</p>
            {p.payer_note && <p className="mt-1 text-sm">Izoh: {p.payer_note}</p>}
            {p.receipt ? (
              <button
                type="button"
                className="mt-1 text-sm font-medium text-primary underline underline-offset-2"
                onClick={() => {
                  setViewError(null)
                  openProtectedFile(`/payments/${p.id}/receipt`).catch(setViewError)
                }}
              >
                Chekni ko'rish ({formatFileSize(p.receipt.size)}, {formatDate(p.receipt.uploaded_at)})
              </button>
            ) : (
              p.status === 'pending' && <p className="mt-1 text-sm text-amber-700">Chek hali yuklanmagan</p>
            )}
            {p.review_note && <p className="mt-1 text-xs text-muted-foreground">Javob: {p.review_note}</p>}
          </div>
          <p className="font-semibold">{formatPrice(p.amount, p.currency)}</p>
          <Badge tone={p.status === 'paid' ? 'success' : p.status === 'rejected' ? 'danger' : 'warning'}>{paymentStatusLabels[p.status]}</Badge>
          {p.status === 'pending' && (
            <div className="flex gap-2">
              <Button
                onClick={() => decide.mutate({ id: p.id, decision: 'confirm' })}
                disabled={decide.isPending || !p.receipt}
                title={p.receipt ? undefined : "Avval o'quvchi chekni yuklashi kerak"}
              >
                Tasdiqlash
              </Button>
              <Button
                variant="outline"
                onClick={() => {
                  const note = window.prompt('Rad etish sababi:')
                  if (note) decide.mutate({ id: p.id, decision: 'reject', note })
                }}
                disabled={decide.isPending}
              >
                Rad etish
              </Button>
            </div>
          )}
        </Card>
      ))}
    </div>
  )
}

function MembersTab({ slug }: { slug: string }) {
  const queryClient = useQueryClient()
  const { user } = useAuth()
  const [form, setForm] = useState({ email: '', name: '', role: 'teacher' as Role })

  const members = useQuery({
    queryKey: ['center', slug, 'members'],
    queryFn: async () => (await api<Member[]>(`/t/${slug}/admin/members`)).data,
  })

  const add = useMutation({
    mutationFn: () => api(`/t/${slug}/admin/members`, { method: 'POST', body: { ...form, name: form.name || null } }),
    onSuccess: () => {
      setForm({ email: '', name: '', role: form.role })
      queryClient.invalidateQueries({ queryKey: ['center', slug] })
    },
  })

  const remove = useMutation({
    mutationFn: ({ id, role }: { id: string; role: Role }) => api(`/t/${slug}/admin/members/${id}/${role}`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['center', slug] }),
  })

  return (
    <div className="grid gap-4">
      <Card>
        <form
          className="grid items-end gap-3 md:grid-cols-[1.2fr_1fr_200px_auto]"
          onSubmit={(e) => {
            e.preventDefault()
            add.mutate()
          }}
        >
          <Field label="Email"><Input type="email" placeholder="ism@gmail.com" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required /></Field>
          <Field label="Ism (yangi foydalanuvchi uchun)"><Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
          <Field label="Rol">
            <Select value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value as Role })}>
              <option value="teacher">O'qituvchi</option>
              <option value="student">O'quvchi</option>
              <option value="center_admin">Markaz administratori</option>
            </Select>
          </Field>
          <Button size="lg" type="submit" disabled={add.isPending}>Qo'shish</Button>
        </form>
        {add.error && <div className="mt-3"><ErrorBox error={add.error} /></div>}
        {add.isSuccess && <div className="mt-3"><SuccessBox>Foydalanuvchi qo'shildi. U shu raqam bilan tizimga kira oladi.</SuccessBox></div>}
      </Card>

      {members.isLoading && <Loading />}
      {remove.error && <ErrorBox error={remove.error} />}
      <Card className="overflow-x-auto p-0">
        <table className="w-full text-sm">
          <thead className="bg-muted text-left text-xs text-muted-foreground">
            <tr>
              <th className="px-4 py-2">Ism</th>
              <th className="px-4 py-2">Telefon</th>
              <th className="px-4 py-2">Rollar</th>
            </tr>
          </thead>
          <tbody>
            {members.data?.map((m) => (
              <tr key={m.id} className="border-t border-border">
                <td className="px-4 py-2">{m.name}</td>
                <td className="px-4 py-2 text-muted-foreground">{m.email ?? m.phone}</td>
                <td className="px-4 py-2">
                  <div className="flex flex-wrap gap-1.5">
                    {m.roles.map((r) => (
                      <span key={r} className="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-xs">
                        {roleLabels[r]}
                        {!(m.id === user?.id && r === 'center_admin') && (
                          <button
                            type="button"
                            aria-label={`${roleLabels[r]} rolini olib tashlash`}
                            className="text-muted-foreground hover:text-destructive"
                            onClick={() => {
                              if (window.confirm(`${m.name} dan «${roleLabels[r]}» rolini olib tashlaysizmi?`)) remove.mutate({ id: m.id, role: r })
                            }}
                          >
                            ×
                          </button>
                        )}
                      </span>
                    ))}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

function SettingsTab({ slug, tenant }: { slug: string; tenant: TenantSummary }) {
  const queryClient = useQueryClient()
  const [form, setForm] = useState(() => ({
    name: tenant.name,
    description: tenant.description ?? '',
    city: tenant.city ?? '',
    phone: tenant.phone ?? '',
    telegram_url: tenant.telegram_url ?? '',
    website_url: tenant.website_url ?? '',
    payment_instructions: tenant.payment_instructions ?? '',
  }))

  const save = useMutation({
    mutationFn: () =>
      api(`/t/${slug}/admin/settings`, {
        method: 'PATCH',
        body: Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' && k !== 'name' ? null : v])),
      }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['center', slug] }),
  })

  return (
    <Card>
      <form
        className="grid gap-3 md:grid-cols-2"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <Field label="Markaz nomi"><Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required /></Field>
        <Field label="Shahar"><Input value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} /></Field>
        <Field label="Telefon"><Input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></Field>
        <Field label="Telegram kanal havolasi" hint="https://t.me/..."><Input type="url" value={form.telegram_url} onChange={(e) => setForm({ ...form, telegram_url: e.target.value })} /></Field>
        <Field label="Veb-sayt"><Input type="url" value={form.website_url} onChange={(e) => setForm({ ...form, website_url: e.target.value })} /></Field>
        <Field
          label="To'lov rekvizitlari"
          hint="O'quvchiga to'lov paytida ko'rsatiladi: karta raqami, karta egasi, kassa manzili va h.k."
        >
          <Textarea
            value={form.payment_instructions}
            maxLength={2000}
            placeholder={"Masalan: Karta 8600 **** **** 1234 (Bilim MChJ). To'lovdan so'ng chekni yuklang."}
            onChange={(e) => setForm({ ...form, payment_instructions: e.target.value })}
          />
        </Field>
        <div className="md:col-span-2">
          <Field label="Tavsif"><Textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></Field>
        </div>
        <div className="flex items-center gap-3 md:col-span-2">
          <Button type="submit" disabled={save.isPending}>Saqlash</Button>
          {save.isSuccess && <SuccessBox>Sozlamalar saqlandi.</SuccessBox>}
        </div>
        {save.error && <div className="md:col-span-2"><ErrorBox error={save.error} /></div>}
      </form>
    </Card>
  )
}

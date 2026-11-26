import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { api } from '@/lib/api'
import { formatDate, tenantStatusLabels } from '@/lib/format'
import type { TenantSummary, UserSummary } from '@/lib/types'
import { Card, Empty, ErrorBox, Field, Input, Loading, PageHeader, Select, Stat, SuccessBox } from '@/shared/components/ui'

interface PlatformTenant extends TenantSummary {
  owner: UserSummary | null
  created_at: string | null
}

interface Overview {
  tenants: number
  active_tenants: number
  users: number
  courses: number
  published_courses: number
  active_enrollments: number
  pending_payments: number
}

export function PlatformAdminPage() {
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const [form, setForm] = useState({ name: '', slug: '', type: 'center', city: '', owner_email: '', owner_name: '' })

  const overview = useQuery({
    queryKey: ['platform', 'overview'],
    enabled: !!user?.is_platform_admin,
    queryFn: async () => (await api<Overview>('/platform/overview')).data,
  })
  const tenants = useQuery({
    queryKey: ['platform', 'tenants'],
    enabled: !!user?.is_platform_admin,
    queryFn: async () => (await api<PlatformTenant[]>('/platform/tenants')).data,
  })

  const create = useMutation({
    mutationFn: () =>
      api('/platform/tenants', {
        method: 'POST',
        body: { ...form, city: form.city || null, owner_name: form.owner_name || null },
      }),
    onSuccess: () => {
      setForm({ name: '', slug: '', type: 'center', city: '', owner_email: '', owner_name: '' })
      queryClient.invalidateQueries({ queryKey: ['platform'] })
      queryClient.invalidateQueries({ queryKey: ['marketplace'] })
    },
  })

  const setStatus = useMutation({
    mutationFn: ({ slug, status }: { slug: string; status: string }) =>
      api(`/platform/tenants/${slug}/status`, { method: 'PATCH', body: { status } }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['platform'] })
      queryClient.invalidateQueries({ queryKey: ['marketplace'] })
    },
  })

  if (!user?.is_platform_admin) return <Empty title="Bu bo'lim faqat platforma administratori uchun" />

  return (
    <div className="grid gap-6">
      <PageHeader eyebrow="PLATFORMA" title="Platforma boshqaruvi" description="O'quv markazlarini qo'shing va ularning holatini boshqaring." />

      {overview.data && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Stat label="Markazlar (faol)" value={`${overview.data.active_tenants}/${overview.data.tenants}`} />
          <Stat label="Foydalanuvchilar" value={overview.data.users} />
          <Stat label="Kurslar (nashr)" value={`${overview.data.published_courses}/${overview.data.courses}`} />
          <Stat label="Faol yozilishlar" value={overview.data.active_enrollments} />
        </div>
      )}

      <Card>
        <h2 className="mb-3 font-semibold">Yangi o'quv markazi</h2>
        <form
          className="grid gap-3 md:grid-cols-3"
          onSubmit={(e) => {
            e.preventDefault()
            create.mutate()
          }}
        >
          <Field label="Nomi">
            <Input
              value={form.name}
              onChange={(e) => {
                const name = e.target.value
                const slug = name.toLowerCase().replace(/[ʻʼ'`’]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
                setForm({ ...form, name, slug })
              }}
              required
            />
          </Field>
          <Field label="Manzil (slug)" hint="Faqat lotin harflari, raqam va chiziqcha">
            <Input value={form.slug} onChange={(e) => setForm({ ...form, slug: e.target.value })} required pattern="[a-z0-9]+(-[a-z0-9]+)*" />
          </Field>
          <Field label="Turi">
            <Select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
              <option value="center">O'quv markazi</option>
              <option value="independent">Mustaqil o'qituvchi</option>
            </Select>
          </Field>
          <Field label="Shahar"><Input value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} /></Field>
          <Field label="Egasining emaili" hint="Egasi shu email bilan ro'yxatdan o'tadi yoki Google orqali kiradi."><Input type="email" value={form.owner_email} onChange={(e) => setForm({ ...form, owner_email: e.target.value })} required /></Field>
          <Field label="Egasining ismi"><Input value={form.owner_name} onChange={(e) => setForm({ ...form, owner_name: e.target.value })} /></Field>
          <div className="md:col-span-3">
            <Button type="submit" disabled={create.isPending}>Markaz yaratish</Button>
          </div>
        </form>
        {create.error && <div className="mt-3"><ErrorBox error={create.error} /></div>}
        {create.isSuccess && <div className="mt-3"><SuccessBox>Markaz yaratildi. Egasi o'z telefon raqami bilan kirib, markazni boshqarishi mumkin.</SuccessBox></div>}
      </Card>

      {tenants.isLoading && <Loading />}
      {tenants.error && <ErrorBox error={tenants.error} />}
      {setStatus.error && <ErrorBox error={setStatus.error} />}
      <Card className="overflow-x-auto p-0">
        <table className="w-full text-sm">
          <thead className="bg-muted text-left text-xs text-muted-foreground">
            <tr>
              <th className="px-4 py-2">Markaz</th>
              <th className="px-4 py-2">Egasi</th>
              <th className="px-4 py-2">Kurslar</th>
              <th className="px-4 py-2">Yaratilgan</th>
              <th className="px-4 py-2">Holat</th>
            </tr>
          </thead>
          <tbody>
            {tenants.data?.map((t) => (
              <tr key={t.id} className="border-t border-border">
                <td className="px-4 py-2">
                  <Link to={`/markazlar/${t.slug}`}>{t.name}</Link>
                  <p className="text-xs text-muted-foreground">{t.type === 'center' ? "O'quv markazi" : "Mustaqil o'qituvchi"}{t.city ? ` · ${t.city}` : ''}</p>
                </td>
                <td className="px-4 py-2 text-muted-foreground">{t.owner?.name}<br />{t.owner?.email ?? t.owner?.phone}</td>
                <td className="px-4 py-2">{t.courses_count}</td>
                <td className="px-4 py-2 text-muted-foreground">{formatDate(t.created_at)}</td>
                <td className="px-4 py-2">
                  <Select
                    aria-label="Holat"
                    value={t.status}
                    onChange={(e) => setStatus.mutate({ slug: t.slug, status: e.target.value })}
                  >
                    {Object.entries(tenantStatusLabels).map(([v, label]) => <option key={v} value={v}>{label}</option>)}
                  </Select>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

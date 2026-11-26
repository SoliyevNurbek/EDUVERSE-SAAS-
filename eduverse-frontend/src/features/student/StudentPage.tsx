import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { PasskeysCard } from '@/features/auth/PasskeysCard'
import { TelegramCard } from '@/features/telegram/TelegramCard'
import { api } from '@/lib/api'
import { formatDate, formatMoney, paymentStatusLabels, relationshipLabels } from '@/lib/format'
import { ReceiptUploader } from '@/shared/components/ReceiptUploader'
import { StudentAssignments } from '@/features/assessment/StudentAssignments'
import { AttendanceSummaryCards, Timetable } from '@/shared/components/Timetable'
import type { CourseSummary, Enrollment, IncomingParentRequest, Payment } from '@/lib/types'
import { Badge, Card, Empty, ErrorBox, Input, Loading, PageHeader, Progress, SuccessBox } from '@/shared/components/ui'
import { useState } from 'react'

type MyCourse = Enrollment & { course: CourseSummary }

export function StudentPage() {
  const { user, refresh } = useAuth()
  const queryClient = useQueryClient()
  const [name, setName] = useState(user?.name ?? '')

  const courses = useQuery({
    queryKey: ['student', 'courses'],
    queryFn: async () => (await api<MyCourse[]>('/student/courses')).data,
  })
  const payments = useQuery({
    queryKey: ['student', 'payments'],
    queryFn: async () => (await api<Payment[]>('/student/payments')).data,
  })
  const requests = useQuery({
    queryKey: ['student', 'parent-requests'],
    queryFn: async () => (await api<IncomingParentRequest[]>('/student/parent-requests')).data,
  })

  const respond = useMutation({
    mutationFn: ({ id, decision }: { id: string; decision: 'accept' | 'reject' }) =>
      api(`/student/parent-requests/${id}`, { method: 'POST', body: { decision } }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['student', 'parent-requests'] }),
  })

  const saveName = useMutation({
    mutationFn: () => api('/me', { method: 'PATCH', body: { name } }),
    onSuccess: () => refresh(),
  })

  const pendingRequests = requests.data?.filter((r) => r.status === 'pending') ?? []

  return (
    <div className="grid gap-8">
      <PageHeader eyebrow="SHAXSIY KABINET" title={`Salom, ${user?.name ?? ''}!`} description="Kurslaringiz, natijalaringiz va to'lovlaringiz shu yerda." />

      {pendingRequests.length > 0 && (
        <Card className="grid gap-3 border-amber-200 bg-amber-50">
          <h2 className="font-semibold text-amber-900">Ota-onadan bog'lanish so'rovi</h2>
          {pendingRequests.map((r) => (
            <div key={r.id} className="flex flex-wrap items-center gap-3 text-sm">
              <span className="flex-1">
                <strong>{r.parent.name}</strong> ({r.parent.email ?? r.parent.phone}) sizni farzandi sifatida bog'lamoqchi —{' '}
                {relationshipLabels[r.relationship] ?? r.relationship}. Tasdiqlasangiz, u sizning kurs natijalaringizni ko'radi.
              </span>
              <Button size="sm" onClick={() => respond.mutate({ id: r.id, decision: 'accept' })}>Tasdiqlash</Button>
              <Button size="sm" variant="outline" onClick={() => respond.mutate({ id: r.id, decision: 'reject' })}>Rad etish</Button>
            </div>
          ))}
          {respond.error && <ErrorBox error={respond.error} />}
        </Card>
      )}

      <section className="grid gap-4">
        <h2 className="text-xl font-semibold">Mening kurslarim</h2>
        {courses.isLoading && <Loading />}
        {courses.error && <ErrorBox error={courses.error} />}
        {courses.data?.length === 0 && (
          <Empty title="Siz hali hech qaysi kursga yozilmagansiz">
            <Link to="/kurslar">Kurslar katalogini ko'ring →</Link>
          </Empty>
        )}
        <div className="workspace-grid">
          {courses.data?.map((e) => (
            <Link key={e.id} to={`/kurslar/${e.course.id}`} className="no-underline">
              <Card className="grid h-full gap-3 p-4 transition hover:shadow-md">
                {e.course.thumbnail_url && <img src={e.course.thumbnail_url} alt="" className="aspect-video w-full rounded-lg object-cover" />}
                <p className="font-semibold text-foreground">{e.course.title}</p>
                {e.status === 'active' ? (
                  <div className="grid gap-1">
                    <div className="flex justify-between text-xs text-muted-foreground">
                      <span>{e.completed_at ? 'Tugatilgan' : 'Natija'}</span>
                      <span>{e.progress_percent}%</span>
                    </div>
                    <Progress value={e.progress_percent} />
                  </div>
                ) : (
                  <Badge tone="warning">To'lov kutilmoqda</Badge>
                )}
              </Card>
            </Link>
          ))}
        </div>
      </section>

      <div className="grid gap-6 lg:grid-cols-2">
        <TelegramCard />

        <Card className="grid gap-3">
          <h2 className="font-semibold">Profil</h2>
          <p className="text-sm text-muted-foreground">Email: {user?.email}</p>
          <form
            className="flex gap-2"
            onSubmit={(e) => {
              e.preventDefault()
              saveName.mutate()
            }}
          >
            <Input value={name} onChange={(e) => setName(e.target.value)} aria-label="Ism" />
            <Button type="submit" disabled={saveName.isPending}>Saqlash</Button>
          </form>
          {saveName.error && <ErrorBox error={saveName.error} />}
          {saveName.isSuccess && <SuccessBox>Profil saqlandi.</SuccessBox>}
        </Card>

        <PasskeysCard />
      </div>

      <section className="grid gap-3">
        <h2 className="text-xl font-semibold">Topshiriqlarim</h2>
        <StudentAssignments />
      </section>

      <Timetable basePath="/student" />
      <AttendanceSummaryCards basePath="/student" />

      <section className="grid gap-3">
        <h2 className="text-xl font-semibold">To'lovlarim</h2>
        {payments.data?.length === 0 && <Empty title="To'lovlar yo'q" />}
        {payments.data && payments.data.length > 0 && (
          <Card className="overflow-x-auto p-0">
            <table className="w-full text-sm">
              <thead className="bg-muted text-left text-xs text-muted-foreground">
                <tr>
                  <th className="px-4 py-2">Kurs</th>
                  <th className="px-4 py-2">Summa</th>
                  <th className="px-4 py-2">Holat</th>
                  <th className="px-4 py-2">Sana</th>
                  <th className="px-4 py-2">Chek</th>
                </tr>
              </thead>
              <tbody>
                {payments.data.map((p) => (
                  <tr key={p.id} className="border-t border-border">
                    <td className="px-4 py-2">{p.course?.title}</td>
                    <td className="px-4 py-2">{formatMoney(p.amount, p.currency)}</td>
                    <td className="px-4 py-2">
                      <Badge tone={p.status === 'paid' ? 'success' : p.status === 'rejected' ? 'danger' : 'warning'}>
                        {paymentStatusLabels[p.status]}
                      </Badge>
                      {p.review_note && <span className="ml-2 text-xs text-muted-foreground">{p.review_note}</span>}
                    </td>
                    <td className="px-4 py-2 text-muted-foreground">{formatDate(p.created_at)}</td>
                    <td className="px-4 py-2">
                      {p.status === 'pending' || p.receipt ? <ReceiptUploader payment={p} compact /> : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        )}
      </section>
    </div>
  )
}

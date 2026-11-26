import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarPlus, Check, Plus, Trash2, Users } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { AssignmentsTab } from '@/features/assessment/AssignmentsTab'
import { useAuth } from '@/features/auth/AuthContext'
import { api } from '@/lib/api'
import { attendanceLabels, attendanceTones, formatDay, formatTime, localDate, weekdayShort } from '@/lib/format'
import type {
  AttendanceReport,
  AttendanceStatus,
  CourseSummary,
  Member,
  Schedule,
  ScheduleDetail,
  ScheduleSession,
  SessionAttendance,
} from '@/lib/types'
import { TenantSelect } from '@/shared/components/TenantSelect'
import { Badge, Card, Empty, ErrorBox, Field, Input, Loading, PageHeader, Select, SuccessBox } from '@/shared/components/ui'
import { useTenantPicker } from '@/shared/hooks/useTenantPicker'

const STATUSES: AttendanceStatus[] = ['present', 'late', 'absent', 'excused']

function weekdaysText(days: number[]) {
  return days.map((d) => weekdayShort[d]).join(', ')
}

export function SchedulePage() {
  const { tenants, slug, setSlug } = useTenantPicker('teacher', 'center_admin')
  const { tenantsWithRole } = useAuth()
  const isAdmin = tenantsWithRole('center_admin').some((m) => m.tenant.slug === slug)
  const [selected, setSelected] = useState<string | null>(null)
  const [creating, setCreating] = useState(false)
  const [status, setStatus] = useState<'active' | 'archived'>('active')

  const schedules = useQuery({
    queryKey: ['schedules', slug, status],
    enabled: !!slug,
    queryFn: async () => (await api<Schedule[]>(`/t/${slug}/schedules`, { query: { status } })).data,
  })

  if (tenants.length === 0)
    return (
      <Empty title="Siz hech qaysi markazda o'qituvchi emassiz">
        Markaz administratori sizni o'qituvchi sifatida qo'shishi kerak.
      </Empty>
    )

  const current = selected && schedules.data?.some((s) => s.id === selected) ? selected : null

  return (
    <div className="grid gap-6">
      <PageHeader
        eyebrow="JADVAL VA DAVOMAT"
        title="Guruhlar"
        description="Guruh oching, kunlar va vaqtni belgilang — darslar jadvalga avtomatik tushadi. Har darsda davomatni belgilang, ota-onalarga Telegram orqali xabar boradi."
        action={<TenantSelect tenants={tenants} value={slug} onChange={(s) => { setSlug(s); setSelected(null) }} />}
      />

      <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
        <div className="grid content-start gap-3">
          <div className="flex gap-2">
            <Button className="flex-1" onClick={() => { setCreating(true); setSelected(null) }}>
              <Plus className="size-4" aria-hidden /> Yangi guruh
            </Button>
            <Select className="w-32" value={status} onChange={(e) => setStatus(e.target.value as 'active' | 'archived')} aria-label="Holat">
              <option value="active">Faol</option>
              <option value="archived">Arxiv</option>
            </Select>
          </div>
          {schedules.isLoading && <Loading />}
          {schedules.error && <ErrorBox error={schedules.error} />}
          {schedules.data?.length === 0 && <Empty title="Guruhlar yo'q" />}
          {schedules.data?.map((s) => (
            <button
              key={s.id}
              type="button"
              onClick={() => { setSelected(s.id); setCreating(false) }}
              className={`grid gap-1 rounded-xl border p-3 text-left transition-colors hover:bg-muted ${current === s.id ? 'border-primary bg-muted' : 'border-border bg-card'}`}
            >
              <span className="font-medium">{s.title}</span>
              <span className="text-xs text-muted-foreground">
                {weekdaysText(s.weekdays)} · {s.start_time}–{s.end_time}
                {s.teacher && ` · ${s.teacher.name}`}
              </span>
              <span className="flex items-center gap-1 text-xs text-muted-foreground">
                <Users className="size-3.5" aria-hidden /> {s.students_count ?? 0} o'quvchi
                {s.next_session && ` · keyingi: ${formatDay(s.next_session.starts_at)} ${formatTime(s.next_session.starts_at)}`}
              </span>
            </button>
          ))}
        </div>

        <div className="min-w-0">
          {creating && slug && (
            <ScheduleForm slug={slug} isAdmin={isAdmin} onDone={(id) => { setCreating(false); setSelected(id) }} />
          )}
          {!creating && current && slug && <ScheduleView slug={slug} id={current} isAdmin={isAdmin} />}
          {!creating && !current && (
            <Empty title="Guruhni tanlang">Chap tomondan guruhni tanlang yoki yangi guruh oching.</Empty>
          )}
        </div>
      </div>
    </div>
  )
}

function ScheduleForm({ slug, isAdmin, onDone, initial }: {
  slug: string
  isAdmin: boolean
  onDone: (id: string) => void
  initial?: ScheduleDetail
}) {
  const queryClient = useQueryClient()
  const [form, setForm] = useState(() => ({
    title: initial?.title ?? '',
    location: initial?.location ?? '',
    weekdays: initial?.weekdays ?? [1, 3, 5],
    start_time: initial?.start_time ?? '14:00',
    end_time: initial?.end_time ?? '15:30',
    starts_on: initial?.starts_on ?? localDate(),
    ends_on: initial?.ends_on ?? '',
    course_id: initial?.course?.id ?? '',
    teacher_id: initial?.teacher?.id ?? '',
  }))

  const courses = useQuery({
    queryKey: ['studio', slug, 'courses'],
    queryFn: async () => (await api<CourseSummary[]>(`/t/${slug}/studio/courses`)).data,
  })
  const members = useQuery({
    queryKey: ['center', slug, 'members'],
    enabled: isAdmin,
    queryFn: async () => (await api<Member[]>(`/t/${slug}/admin/members`)).data,
  })
  const teachers = (members.data ?? []).filter((m) => m.roles.includes('teacher'))

  const save = useMutation({
    mutationFn: () => {
      const body = {
        ...form,
        location: form.location || null,
        ends_on: form.ends_on || null,
        course_id: form.course_id || null,
        ...(isAdmin ? { teacher_id: form.teacher_id || null } : {}),
      }
      if (!isAdmin) delete (body as Partial<typeof body>).teacher_id
      return initial
        ? api<ScheduleDetail>(`/t/${slug}/schedules/${initial.id}`, { method: 'PATCH', body })
        : api<ScheduleDetail>(`/t/${slug}/schedules`, { method: 'POST', body })
    },
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['schedules', slug] })
      queryClient.invalidateQueries({ queryKey: ['schedule', slug, res.data.id] })
      onDone(res.data.id)
    },
  })

  const toggleDay = (d: number) =>
    setForm((f) => ({ ...f, weekdays: f.weekdays.includes(d) ? f.weekdays.filter((x) => x !== d) : [...f.weekdays, d].sort() }))

  return (
    <Card>
      <form
        className="grid gap-4"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <h2 className="text-lg font-semibold">{initial ? 'Guruhni tahrirlash' : 'Yangi guruh'}</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Guruh nomi">
            <Input required minLength={2} value={form.title} placeholder="Matematika — 1-guruh" onChange={(e) => setForm({ ...form, title: e.target.value })} />
          </Field>
          <Field label="Xona / manzil" hint="Onlayn bo'lsa havolani yozing">
            <Input value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} />
          </Field>
          <Field label="Kurs (ixtiyoriy)">
            <Select value={form.course_id} onChange={(e) => setForm({ ...form, course_id: e.target.value })}>
              <option value="">— Kurssiz —</option>
              {courses.data?.map((c) => <option key={c.id} value={c.id}>{c.title}</option>)}
            </Select>
          </Field>
          {isAdmin && (
            <Field label="O'qituvchi">
              <Select value={form.teacher_id} onChange={(e) => setForm({ ...form, teacher_id: e.target.value })}>
                <option value="">— Tayinlanmagan —</option>
                {teachers.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </Select>
            </Field>
          )}
        </div>

        <Field label="Dars kunlari">
          <div className="flex flex-wrap gap-1.5">
            {[1, 2, 3, 4, 5, 6, 7].map((d) => (
              <button
                key={d}
                type="button"
                aria-pressed={form.weekdays.includes(d)}
                onClick={() => toggleDay(d)}
                className={`h-9 min-w-12 rounded-lg border px-2 text-sm font-medium ${form.weekdays.includes(d) ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:bg-muted'}`}
              >
                {weekdayShort[d]}
              </button>
            ))}
          </div>
        </Field>

        <div className="grid gap-4 sm:grid-cols-4">
          <Field label="Boshlanish">
            <Input type="time" required value={form.start_time} onChange={(e) => setForm({ ...form, start_time: e.target.value })} />
          </Field>
          <Field label="Tugash">
            <Input type="time" required value={form.end_time} onChange={(e) => setForm({ ...form, end_time: e.target.value })} />
          </Field>
          <Field label="Birinchi kun">
            <Input type="date" required value={form.starts_on} onChange={(e) => setForm({ ...form, starts_on: e.target.value })} />
          </Field>
          <Field label="Oxirgi kun" hint="Bo'sh — muddatsiz">
            <Input type="date" value={form.ends_on} onChange={(e) => setForm({ ...form, ends_on: e.target.value })} />
          </Field>
        </div>

        {save.error && <ErrorBox error={save.error} />}
        <div className="flex gap-2">
          <Button type="submit" disabled={save.isPending || form.weekdays.length === 0}>
            {save.isPending ? 'Saqlanmoqda…' : initial ? 'Saqlash' : 'Guruh ochish'}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function ScheduleView({ slug, id, isAdmin }: { slug: string; id: string; isAdmin: boolean }) {
  const queryClient = useQueryClient()
  const [tab, setTab] = useState<'sessions' | 'students' | 'assignments' | 'report' | 'edit'>('sessions')
  const [attendanceFor, setAttendanceFor] = useState<string | null>(null)

  const schedule = useQuery({
    queryKey: ['schedule', slug, id],
    queryFn: async () => (await api<ScheduleDetail>(`/t/${slug}/schedules/${id}`)).data,
  })

  const archive = useMutation({
    mutationFn: (status: 'active' | 'archived') => api(`/t/${slug}/schedules/${id}`, { method: 'PATCH', body: { status } }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['schedule'] }).then(() => queryClient.invalidateQueries({ queryKey: ['schedules', slug] })),
  })

  if (schedule.isLoading) return <Loading />
  if (schedule.error) return <ErrorBox error={schedule.error} />
  const s = schedule.data
  if (!s) return null

  if (attendanceFor)
    return <AttendancePanel slug={slug} sessionId={attendanceFor} onClose={() => setAttendanceFor(null)} />

  return (
    <div className="grid gap-4">
      <Card className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold">{s.title}</h2>
          <p className="text-sm text-muted-foreground">
            {weekdaysText(s.weekdays)} · {s.start_time}–{s.end_time}
            {s.location && ` · ${s.location}`}
          </p>
          <p className="text-sm text-muted-foreground">
            {s.course ? `Kurs: ${s.course.title}` : 'Kursga bog\'lanmagan'}
            {s.teacher && ` · O'qituvchi: ${s.teacher.name}`}
          </p>
        </div>
        <div className="flex gap-2">
          {s.status === 'archived' && <Badge>Arxivlangan</Badge>}
          <Button variant="outline" size="sm" disabled={archive.isPending} onClick={() => archive.mutate(s.status === 'active' ? 'archived' : 'active')}>
            {s.status === 'active' ? 'Arxivlash' : 'Faollashtirish'}
          </Button>
        </div>
      </Card>
      {archive.error && <ErrorBox error={archive.error} />}

      <div className="flex flex-wrap gap-1 border-b border-border">
        {([
          ['sessions', 'Darslar'],
          ['students', `O'quvchilar (${s.students.length})`],
          ['assignments', 'Topshiriqlar'],
          ['report', 'Davomat hisoboti'],
          ['edit', 'Sozlamalar'],
        ] as const).map(([key, label]) => (
          <button
            key={key}
            type="button"
            onClick={() => setTab(key)}
            className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${tab === key ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === 'sessions' && <SessionsTab slug={slug} schedule={s} onAttendance={setAttendanceFor} />}
      {tab === 'students' && <StudentsTab slug={slug} schedule={s} />}
      {tab === 'assignments' && <AssignmentsTab slug={slug} scheduleId={s.id} />}
      {tab === 'report' && <ReportTab slug={slug} scheduleId={s.id} />}
      {tab === 'edit' && <ScheduleForm slug={slug} isAdmin={isAdmin} initial={s} onDone={() => setTab('sessions')} />}
    </div>
  )
}

function SessionsTab({ slug, schedule, onAttendance }: { slug: string; schedule: ScheduleDetail; onAttendance: (id: string) => void }) {
  const queryClient = useQueryClient()
  const [extra, setExtra] = useState({ date: localDate(), start: schedule.start_time, end: schedule.end_time, topic: '' })
  const [showExtra, setShowExtra] = useState(false)

  const sessions = useQuery({
    queryKey: ['schedule', slug, schedule.id, 'sessions'],
    queryFn: async () => (await api<ScheduleSession[]>(`/t/${slug}/schedules/${schedule.id}/sessions`)).data,
  })

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['schedule', slug, schedule.id] })

  const update = useMutation({
    mutationFn: ({ id, body }: { id: string; body: Record<string, unknown> }) => api(`/t/${slug}/sessions/${id}`, { method: 'PATCH', body }),
    onSuccess: refresh,
  })
  const add = useMutation({
    mutationFn: () =>
      api(`/t/${slug}/schedules/${schedule.id}/sessions`, {
        method: 'POST',
        body: { starts_at: `${extra.date} ${extra.start}`, ends_at: `${extra.date} ${extra.end}`, topic: extra.topic || null },
      }),
    onSuccess: () => {
      setShowExtra(false)
      refresh()
    },
  })

  // Sahifa ochilgan payt; ro'yxat yangilanganda (dataUpdatedAt) qayta hisoblanadi.
  const now = sessions.dataUpdatedAt || 0
  const opensBefore = 30 * 60 * 1000

  return (
    <div className="grid gap-3">
      <div className="flex justify-end">
        <Button variant="outline" size="sm" onClick={() => setShowExtra((v) => !v)}>
          <CalendarPlus className="size-4" aria-hidden /> Qo'shimcha dars
        </Button>
      </div>

      {showExtra && (
        <Card>
          <form
            className="grid gap-3 sm:grid-cols-[1fr_auto_auto_1fr_auto] sm:items-end"
            onSubmit={(e) => {
              e.preventDefault()
              add.mutate()
            }}
          >
            <Field label="Sana"><Input type="date" required value={extra.date} onChange={(e) => setExtra({ ...extra, date: e.target.value })} /></Field>
            <Field label="Boshlanish"><Input type="time" required value={extra.start} onChange={(e) => setExtra({ ...extra, start: e.target.value })} /></Field>
            <Field label="Tugash"><Input type="time" required value={extra.end} onChange={(e) => setExtra({ ...extra, end: e.target.value })} /></Field>
            <Field label="Mavzu"><Input value={extra.topic} onChange={(e) => setExtra({ ...extra, topic: e.target.value })} /></Field>
            <Button type="submit" disabled={add.isPending}>Qo'shish</Button>
          </form>
          {add.error && <div className="mt-3"><ErrorBox error={add.error} /></div>}
        </Card>
      )}

      {update.error && <ErrorBox error={update.error} />}
      {sessions.isLoading && <Loading />}
      {sessions.error && <ErrorBox error={sessions.error} />}
      {sessions.data?.length === 0 && <Empty title="Darslar yo'q">Guruhning birinchi kuni va dars kunlarini tekshiring.</Empty>}

      {sessions.data && sessions.data.length > 0 && (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-sm">
            <thead className="bg-muted text-left text-xs text-muted-foreground">
              <tr>
                <th className="px-4 py-2">Sana</th>
                <th className="px-4 py-2">Vaqt</th>
                <th className="px-4 py-2">Mavzu</th>
                <th className="px-4 py-2">Holat</th>
                <th className="px-4 py-2" />
              </tr>
            </thead>
            <tbody>
              {sessions.data.map((x) => {
                const start = new Date(x.starts_at).getTime()
                const canMark = x.status === 'scheduled' && start - opensBefore <= now
                const cancelled = x.status === 'cancelled'
                return (
                  <tr key={x.id} className={`border-t border-border ${cancelled ? 'opacity-60' : ''}`}>
                    <td className="px-4 py-2 whitespace-nowrap">{formatDay(x.starts_at)}</td>
                    <td className="px-4 py-2 font-mono tabular-nums whitespace-nowrap">{formatTime(x.starts_at)}–{formatTime(x.ends_at)}</td>
                    <td className="px-4 py-2">{x.topic ?? <span className="text-muted-foreground">—</span>}</td>
                    <td className="px-4 py-2">
                      {cancelled ? (
                        <Badge tone="danger">Bekor</Badge>
                      ) : x.attendance_taken_at ? (
                        <Badge tone="success">Davomat olingan ({x.attendance_count})</Badge>
                      ) : start < now ? (
                        <Badge tone="warning">Davomat olinmagan</Badge>
                      ) : (
                        <Badge>Rejada</Badge>
                      )}
                    </td>
                    <td className="px-4 py-2">
                      <div className="flex justify-end gap-1.5">
                        {canMark && (
                          <Button size="sm" onClick={() => onAttendance(x.id)}>Davomat</Button>
                        )}
                        {start > now && !x.attendance_taken_at && (
                          <Button
                            size="sm"
                            variant="outline"
                            disabled={update.isPending}
                            onClick={() => {
                              if (cancelled || window.confirm("Darsni bekor qilasizmi? O'quvchi va ota-onalarga xabar yuboriladi."))
                                update.mutate({ id: x.id, body: { status: cancelled ? 'scheduled' : 'cancelled' } })
                            }}
                          >
                            {cancelled ? 'Tiklash' : 'Bekor qilish'}
                          </Button>
                        )}
                        {!cancelled && (
                          <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                              const topic = window.prompt('Dars mavzusi:', x.topic ?? '')
                              if (topic !== null) update.mutate({ id: x.id, body: { topic: topic || null } })
                            }}
                          >
                            Mavzu
                          </Button>
                        )}
                      </div>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </Card>
      )}
    </div>
  )
}

function StudentsTab({ slug, schedule }: { slug: string; schedule: ScheduleDetail }) {
  const queryClient = useQueryClient()
  const [form, setForm] = useState({ email: '', name: '' })

  const done = () => {
    queryClient.invalidateQueries({ queryKey: ['schedule', slug, schedule.id] })
    queryClient.invalidateQueries({ queryKey: ['schedules', slug] })
  }

  const add = useMutation({
    mutationFn: (body: Record<string, unknown>) => api(`/t/${slug}/schedules/${schedule.id}/students`, { method: 'POST', body }),
    onSuccess: () => {
      setForm({ email: '', name: '' })
      done()
    },
  })
  const remove = useMutation({
    mutationFn: (userId: string) => api(`/t/${slug}/schedules/${schedule.id}/students/${userId}`, { method: 'DELETE' }),
    onSuccess: done,
  })

  return (
    <div className="grid gap-3">
      <Card>
        <form
          className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
          onSubmit={(e) => {
            e.preventDefault()
            add.mutate({ email: form.email, name: form.name || null })
          }}
        >
          <Field label="O'quvchi emaili"><Input required type="email" placeholder="oquvchi@gmail.com" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
          <Field label="Ism (yangi o'quvchi uchun)"><Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
          <Button type="submit" disabled={add.isPending}>Qo'shish</Button>
        </form>
        {schedule.course && (
          <Button className="mt-3" variant="outline" size="sm" disabled={add.isPending} onClick={() => add.mutate({ from_course: true })}>
            «{schedule.course.title}» kursiga yozilganlarning hammasini qo'shish
          </Button>
        )}
      </Card>
      {add.error && <ErrorBox error={add.error} />}
      {remove.error && <ErrorBox error={remove.error} />}
      {add.isSuccess && <SuccessBox>{add.data.message}</SuccessBox>}

      {schedule.students.length === 0 && <Empty title="Guruhda o'quvchilar yo'q" />}
      {schedule.students.length > 0 && (
        <Card className="p-0">
          {schedule.students.map((u) => (
            <div key={u.id} className="flex items-center justify-between gap-3 border-b border-border px-4 py-2.5 last:border-0">
              <div>
                <p className="font-medium">{u.name}</p>
                <p className="text-xs text-muted-foreground">{u.email ?? u.phone}</p>
              </div>
              <Button
                size="sm"
                variant="ghost"
                aria-label={`${u.name} ni guruhdan chiqarish`}
                disabled={remove.isPending}
                onClick={() => window.confirm(`${u.name} guruhdan chiqarilsinmi?`) && remove.mutate(u.id)}
              >
                <Trash2 className="size-4" />
              </Button>
            </div>
          ))}
        </Card>
      )}
    </div>
  )
}

function AttendancePanel({ slug, sessionId, onClose }: { slug: string; sessionId: string; onClose: () => void }) {
  const queryClient = useQueryClient()
  const [marks, setMarks] = useState<Record<string, AttendanceStatus>>({})
  const [notes, setNotes] = useState<Record<string, string>>({})

  const data = useQuery({
    queryKey: ['attendance', slug, sessionId],
    queryFn: async () => (await api<SessionAttendance>(`/t/${slug}/sessions/${sessionId}/attendance`)).data,
  })

  const save = useMutation({
    mutationFn: (records: { student_id: string; status: AttendanceStatus; note: string | null }[]) =>
      api<SessionAttendance>(`/t/${slug}/sessions/${sessionId}/attendance`, { method: 'PUT', body: { records } }),
    onSuccess: () => {
      setMarks({})
      setNotes({})
      queryClient.invalidateQueries({ queryKey: ['attendance', slug, sessionId] })
      queryClient.invalidateQueries({ queryKey: ['schedule', slug] })
    },
  })

  if (data.isLoading) return <Loading />
  if (data.error) return <ErrorBox error={data.error} />
  const d = data.data
  if (!d) return null

  const statusOf = (id: string, saved?: AttendanceStatus) => marks[id] ?? saved
  const records = d.students
    .map((u) => ({ student_id: u.id, status: statusOf(u.id, u.attendance?.status), note: (notes[u.id] ?? u.attendance?.note ?? '') || null }))
    .filter((r): r is { student_id: string; status: AttendanceStatus; note: string | null } => !!r.status)
  const unmarked = d.students.length - records.length

  return (
    <div className="grid gap-4">
      <Card className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-xs font-semibold tracking-wide text-muted-foreground">DAVOMAT</p>
          <h2 className="text-lg font-semibold">{d.schedule.title}</h2>
          <p className="text-sm text-muted-foreground">
            {formatDay(d.session.starts_at)}, {formatTime(d.session.starts_at)}–{formatTime(d.session.ends_at)}
            {d.session.topic && ` · ${d.session.topic}`}
          </p>
        </div>
        <div className="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            onClick={() => setMarks(Object.fromEntries(d.students.map((u) => [u.id, 'present' as AttendanceStatus])))}
          >
            <Check className="size-4" aria-hidden /> Hammasi keldi
          </Button>
          <Button variant="ghost" size="sm" onClick={onClose}>Orqaga</Button>
        </div>
      </Card>

      {d.students.length === 0 && <Empty title="Guruhda o'quvchilar yo'q">Avval «O'quvchilar» bo'limida o'quvchi qo'shing.</Empty>}

      {d.students.length > 0 && (
        <Card className="p-0">
          {d.students.map((u) => {
            const current = statusOf(u.id, u.attendance?.status)
            return (
              <div key={u.id} className="grid gap-2 border-b border-border px-4 py-3 last:border-0 sm:grid-cols-[1fr_auto] sm:items-center">
                <div>
                  <p className="font-medium">{u.name}</p>
                  <p className="text-xs text-muted-foreground">{u.email ?? u.phone}</p>
                </div>
                <div className="flex flex-wrap gap-1.5" role="radiogroup" aria-label={`${u.name} davomati`}>
                  {STATUSES.map((st) => (
                    <button
                      key={st}
                      type="button"
                      role="radio"
                      aria-checked={current === st}
                      onClick={() => setMarks((m) => ({ ...m, [u.id]: st }))}
                      className={`h-8 rounded-lg border px-3 text-sm font-medium transition-colors ${current === st ? toneClass[attendanceTones[st]] : 'border-border bg-card hover:bg-muted'}`}
                    >
                      {attendanceLabels[st]}
                    </button>
                  ))}
                </div>
                {(current === 'absent' || current === 'late' || current === 'excused') && (
                  <Input
                    className="sm:col-span-2"
                    placeholder="Izoh (ixtiyoriy, ota-onaga ham yuboriladi)"
                    maxLength={500}
                    value={notes[u.id] ?? u.attendance?.note ?? ''}
                    onChange={(e) => setNotes((n) => ({ ...n, [u.id]: e.target.value }))}
                  />
                )}
              </div>
            )
          })}
        </Card>
      )}

      {save.error && <ErrorBox error={save.error} />}
      {save.isSuccess && <SuccessBox>Davomat saqlandi. «Kelmadi»/«Kechikdi» bo'lganlarning ota-onalariga Telegram xabari yuboriladi.</SuccessBox>}
      {d.students.length > 0 && (
        <div className="flex flex-wrap items-center gap-3">
          <Button disabled={save.isPending || records.length === 0} onClick={() => save.mutate(records)}>
            {save.isPending ? 'Saqlanmoqda…' : 'Davomatni saqlash'}
          </Button>
          {unmarked > 0 && <span className="text-sm text-muted-foreground">Belgilanmagan: {unmarked}</span>}
        </div>
      )}
    </div>
  )
}

const toneClass: Record<string, string> = {
  success: 'border-emerald-600 bg-emerald-600 text-white',
  warning: 'border-amber-500 bg-amber-500 text-white',
  danger: 'border-red-600 bg-red-600 text-white',
  info: 'border-sky-600 bg-sky-600 text-white',
}

function ReportTab({ slug, scheduleId }: { slug: string; scheduleId: string }) {
  const report = useQuery({
    queryKey: ['schedule', slug, scheduleId, 'report'],
    queryFn: async () => (await api<AttendanceReport>(`/t/${slug}/schedules/${scheduleId}/attendance-report`)).data,
  })

  if (report.isLoading) return <Loading />
  if (report.error) return <ErrorBox error={report.error} />
  const r = report.data
  if (!r || r.sessions.length === 0) return <Empty title="Hali o'tgan darslar yo'q" />

  const short = (s: AttendanceStatus | undefined) => (s ? { present: '✓', late: 'K', absent: '✗', excused: 'S' }[s] : '·')

  return (
    <div className="grid gap-2">
      <p className="text-xs text-muted-foreground">✓ keldi · K kechikdi · ✗ kelmadi · S sababli · oxirgi 60 kun</p>
      <Card className="overflow-x-auto p-0">
        <table className="w-full text-sm">
          <thead className="bg-muted text-xs text-muted-foreground">
            <tr>
              <th className="sticky left-0 bg-muted px-3 py-2 text-left">O'quvchi</th>
              {r.sessions.map((s) => (
                <th key={s.id} className="px-1.5 py-2 text-center font-normal whitespace-nowrap" title={formatDay(s.starts_at)}>
                  {new Date(s.starts_at).getDate()}.{String(new Date(s.starts_at).getMonth() + 1).padStart(2, '0')}
                </th>
              ))}
              <th className="px-3 py-2 text-right">Davomat</th>
            </tr>
          </thead>
          <tbody>
            {r.students.map((u) => (
              <tr key={u.id} className="border-t border-border">
                <td className="sticky left-0 bg-card px-3 py-2 font-medium whitespace-nowrap">{u.name}</td>
                {r.sessions.map((s) => {
                  const m = u.marks[s.id]
                  return (
                    <td key={s.id} className="px-1.5 py-2 text-center">
                      <span className={m ? '' : 'text-muted-foreground'} title={m ? attendanceLabels[m] : 'Belgilanmagan'}>{short(m)}</span>
                    </td>
                  )
                })}
                <td className="px-3 py-2 text-right font-semibold tabular-nums">
                  {u.stats.attendance_rate === null ? '—' : `${u.stats.attendance_rate}%`}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

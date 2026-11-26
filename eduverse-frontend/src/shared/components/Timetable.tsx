import { useQuery } from '@tanstack/react-query'
import { CalendarDays, ChevronLeft, ChevronRight, MapPin } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { attendanceLabels, attendanceTones, formatDay, formatTime, localDate } from '@/lib/format'
import type { AttendanceSummary, ScheduleSession } from '@/lib/types'
import { Badge, Card, Empty, ErrorBox, Loading } from '@/shared/components/ui'

function mondayOf(d: Date): Date {
  const x = new Date(d.getFullYear(), d.getMonth(), d.getDate())
  x.setDate(x.getDate() - ((x.getDay() + 6) % 7))
  return x
}

/**
 * Ikki haftalik dars jadvali. `basePath` — "/student" yoki "/parent/children/{id}".
 */
export function Timetable({ basePath }: { basePath: string }) {
  const [week, setWeek] = useState(() => mondayOf(new Date()))
  const from = localDate(week)
  const toDate = new Date(week)
  toDate.setDate(toDate.getDate() + 13)
  const to = localDate(toDate)

  const sessions = useQuery({
    queryKey: ['timetable', basePath, from],
    queryFn: async () => (await api<ScheduleSession[]>(`${basePath}/timetable`, { query: { from, to } })).data,
  })

  const shift = (days: number) => {
    const next = new Date(week)
    next.setDate(next.getDate() + days)
    setWeek(next)
  }

  const byDay = new Map<string, ScheduleSession[]>()
  for (const s of sessions.data ?? []) {
    const key = localDate(new Date(s.starts_at))
    byDay.set(key, [...(byDay.get(key) ?? []), s])
  }
  const today = localDate()

  return (
    <div className="grid gap-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="flex items-center gap-2 text-xl font-semibold">
          <CalendarDays className="size-5" aria-hidden /> Dars jadvali
        </h2>
        <div className="flex items-center gap-1">
          <Button variant="outline" size="sm" onClick={() => shift(-14)} aria-label="Oldingi 2 hafta">
            <ChevronLeft className="size-4" />
          </Button>
          <Button variant="outline" size="sm" onClick={() => setWeek(mondayOf(new Date()))}>
            Shu hafta
          </Button>
          <Button variant="outline" size="sm" onClick={() => shift(14)} aria-label="Keyingi 2 hafta">
            <ChevronRight className="size-4" />
          </Button>
        </div>
      </div>

      {sessions.isLoading && <Loading />}
      {sessions.error && <ErrorBox error={sessions.error} />}
      {sessions.data?.length === 0 && (
        <Empty title="Bu davrda darslar yo'q">Markaz sizni guruhga qo'shgach, darslar shu yerda ko'rinadi.</Empty>
      )}

      {[...byDay.entries()].map(([day, list]) => (
        <Card key={day} className={day === today ? 'grid gap-2 border-primary' : 'grid gap-2'}>
          <p className="text-sm font-semibold">
            {formatDay(list[0].starts_at)}
            {day === today && <span className="ml-2 text-primary">· Bugun</span>}
          </p>
          {list.map((s) => (
            <div
              key={s.id}
              className={`flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-2 text-sm ${s.status === 'cancelled' ? 'opacity-60' : ''}`}
            >
              <span className="w-24 font-mono tabular-nums">
                {formatTime(s.starts_at)}–{formatTime(s.ends_at)}
              </span>
              <span className="min-w-0 flex-1">
                <span className={`font-medium ${s.status === 'cancelled' ? 'line-through' : ''}`}>{s.schedule?.title}</span>
                <span className="block text-xs text-muted-foreground">
                  {s.schedule?.tenant?.name}
                  {s.schedule?.teacher && ` · ${s.schedule.teacher.name}`}
                  {s.topic && ` · Mavzu: ${s.topic}`}
                </span>
              </span>
              {s.location && (
                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                  <MapPin className="size-3.5" aria-hidden /> {s.location}
                </span>
              )}
              {s.status === 'cancelled' ? (
                <Badge tone="danger">Bekor qilingan</Badge>
              ) : (
                s.my_attendance && <Badge tone={attendanceTones[s.my_attendance.status]}>{attendanceLabels[s.my_attendance.status]}</Badge>
              )}
            </div>
          ))}
        </Card>
      ))}
    </div>
  )
}

export function AttendanceSummaryCards({ basePath }: { basePath: string }) {
  const summary = useQuery({
    queryKey: ['attendance-summary', basePath],
    queryFn: async () => (await api<AttendanceSummary[]>(`${basePath}/attendance`)).data,
  })

  if (summary.isLoading) return <Loading />
  if (summary.error) return <ErrorBox error={summary.error} />
  if (!summary.data?.length) return null

  return (
    <div className="grid gap-3">
      <h2 className="text-xl font-semibold">Davomat</h2>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {summary.data.map((s) => (
          <Card key={s.schedule.id} className="grid gap-2">
            <div>
              <p className="font-medium">{s.schedule.title}</p>
              <p className="text-xs text-muted-foreground">{s.schedule.tenant}</p>
            </div>
            <p className="text-3xl font-semibold tabular-nums">
              {s.attendance_rate === null ? '—' : `${s.attendance_rate}%`}
            </p>
            <div className="flex flex-wrap gap-1.5">
              <Badge tone="success">Keldi: {s.present}</Badge>
              <Badge tone="warning">Kechikdi: {s.late}</Badge>
              <Badge tone="danger">Kelmadi: {s.absent}</Badge>
              <Badge tone="info">Sababli: {s.excused}</Badge>
            </div>
          </Card>
        ))}
      </div>
    </div>
  )
}

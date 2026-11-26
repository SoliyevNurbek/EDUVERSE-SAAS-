import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { TelegramCard } from '@/features/telegram/TelegramCard'
import { api } from '@/lib/api'
import { relationshipLabels } from '@/lib/format'
import type { CourseSummary, Enrollment, ParentLink, UserSummary, ChildSummary } from '@/lib/types'
import { StudentAssignments } from '@/features/assessment/StudentAssignments'
import { AttendanceSummaryCards, Timetable } from '@/shared/components/Timetable'
import { Badge, Card, Empty, ErrorBox, Field, Input, Loading, PageHeader, Progress, Select, Stat, SuccessBox } from '@/shared/components/ui'

interface ChildProgress {
  child: UserSummary
  summary: ChildSummary
  courses: (Enrollment & { course: CourseSummary })[]
}

export function ParentPage() {
  const queryClient = useQueryClient()
  const [email, setEmail] = useState('')
  const [relationship, setRelationship] = useState('ona')
  const [selected, setSelected] = useState<string | null>(null)

  const children = useQuery({
    queryKey: ['parent', 'children'],
    queryFn: async () => (await api<ParentLink[]>('/parent/children')).data,
  })

  const detail = useQuery({
    queryKey: ['parent', 'child', selected],
    enabled: !!selected,
    queryFn: async () => (await api<ChildProgress>(`/parent/children/${selected}/progress`)).data,
  })

  const link = useMutation({
    mutationFn: () => api('/parent/children/link-requests', { method: 'POST', body: { email, relationship } }),
    onSuccess: () => {
      setEmail('')
      queryClient.invalidateQueries({ queryKey: ['parent', 'children'] })
    },
  })

  return (
    <div className="grid gap-8">
      <PageHeader
        eyebrow="OTA-ONA PORTALI"
        title="Farzandlarim"
        description="Farzandingizning kurslari va natijalarini kuzating. Bog'lanish farzandingiz roziligi bilan faollashadi."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="grid gap-4">
          <h2 className="font-semibold">Farzandni bog'lash</h2>
          <form
            className="grid gap-3"
            onSubmit={(e) => {
              e.preventDefault()
              link.mutate()
            }}
          >
            <Field label="Farzandingizning emaili" hint="Farzandingiz EDUVERSE'da shu email bilan ro'yxatdan o'tgan bo'lishi kerak.">
              <Input type="email" placeholder="farzand@gmail.com" value={email} onChange={(e) => setEmail(e.target.value)} required />
            </Field>
            <Field label="Kim bo'lasiz?">
              <Select value={relationship} onChange={(e) => setRelationship(e.target.value)}>
                <option value="ona">Ona</option>
                <option value="ota">Ota</option>
                <option value="vasiy">Vasiy</option>
              </Select>
            </Field>
            <Button type="submit" disabled={link.isPending}>So'rov yuborish</Button>
          </form>
          {link.error && <ErrorBox error={link.error} />}
          {link.data?.message && <SuccessBox>{link.data.message}</SuccessBox>}
        </Card>
        <TelegramCard />
      </div>

      <section className="grid gap-4">
        {children.isLoading && <Loading />}
        {children.error && <ErrorBox error={children.error} />}
        {children.data?.length === 0 && <Empty title="Hali bog'langan farzand yo'q" />}
        <div className="workspace-grid">
          {children.data?.map((c) => (
            <Card key={c.id} className="grid gap-3">
              <div className="flex items-center justify-between">
                <p className="font-semibold">{c.child.name}</p>
                <Badge tone={c.status === 'active' ? 'success' : c.status === 'pending' ? 'warning' : 'danger'}>
                  {c.status === 'active' ? 'Faol' : c.status === 'pending' ? 'Tasdiq kutilmoqda' : 'Rad etilgan'}
                </Badge>
              </div>
              <p className="text-xs text-muted-foreground">{relationshipLabels[c.relationship] ?? c.relationship}</p>
              {c.summary && (
                <>
                  <p className="text-sm text-muted-foreground">
                    {c.summary.active_courses} ta kurs · {c.summary.completed_courses} ta tugatilgan
                  </p>
                  <Progress value={c.summary.average_progress} />
                  <Button variant="outline" onClick={() => setSelected(c.id)}>Batafsil</Button>
                </>
              )}
            </Card>
          ))}
        </div>
      </section>

      {selected && (
        <section className="grid gap-4">
          {detail.isLoading && <Loading />}
          {detail.error && <ErrorBox error={detail.error} />}
          {detail.data && (
            <>
              <h2 className="text-xl font-semibold">{detail.data.child.name} — natijalar</h2>
              <div className="stack-grid">
                <Stat label="Faol kurslar" value={detail.data.summary.active_courses} />
                <Stat label="Tugatilgan kurslar" value={detail.data.summary.completed_courses} />
                <Stat label="O'rtacha natija" value={`${detail.data.summary.average_progress}%`} />
              </div>
              <Card className="overflow-x-auto p-0">
                <table className="w-full text-sm">
                  <thead className="bg-muted text-left text-xs text-muted-foreground">
                    <tr>
                      <th className="px-4 py-2">Kurs</th>
                      <th className="px-4 py-2">Markaz</th>
                      <th className="px-4 py-2 w-48">Natija</th>
                    </tr>
                  </thead>
                  <tbody>
                    {detail.data.courses.map((e) => (
                      <tr key={e.id} className="border-t border-border">
                        <td className="px-4 py-2"><Link to={`/kurslar/${e.course.id}`}>{e.course.title}</Link></td>
                        <td className="px-4 py-2 text-muted-foreground">{e.course.tenant?.name}</td>
                        <td className="px-4 py-2">
                          {e.status === 'active' ? (
                            <div className="flex items-center gap-2">
                              <Progress value={e.progress_percent} /> <span className="text-xs">{e.progress_percent}%</span>
                            </div>
                          ) : (
                            <Badge tone="warning">To'lov kutilmoqda</Badge>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </Card>
              <h3 className="text-lg font-semibold">Uy vazifalari va testlar</h3>
              <StudentAssignments childLinkId={selected} />
              <AttendanceSummaryCards basePath={`/parent/children/${selected}`} />
              <Timetable basePath={`/parent/children/${selected}`} />
            </>
          )}
        </section>
      )}
    </div>
  )
}

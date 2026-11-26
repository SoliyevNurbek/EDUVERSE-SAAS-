import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ClipboardList, ListChecks, Megaphone, Plus, Trash2, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/button'
import { api, ApiError } from '@/lib/api'
import { formatDate } from '@/lib/format'
import type { Assignment, AssignmentDetail, AssignmentType, Submission } from '@/lib/types'
import { Badge, Card, Empty, ErrorBox, Field, Input, Loading, SuccessBox, Textarea } from '@/shared/components/ui'

const typeLabel: Record<AssignmentType, string> = { homework: 'Uy vazifasi', quiz: 'Test' }

/** Guruh sahifasidagi «Topshiriqlar» bo'limi: o'qituvchi yaratadi, e'lon qiladi, baholaydi. */
export function AssignmentsTab({ slug, scheduleId }: { slug: string; scheduleId: string }) {
  const [open, setOpen] = useState<string | null>(null)
  const [creating, setCreating] = useState(false)

  const list = useQuery({
    queryKey: ['assignments', slug, scheduleId],
    queryFn: async () => {
      const res = await api<Assignment[]>(`/t/${slug}/schedules/${scheduleId}/assignments`)
      return { items: res.data, students: (res.meta as { students?: number } | undefined)?.students ?? 0 }
    },
  })

  if (open) return <AssignmentReview slug={slug} id={open} onBack={() => setOpen(null)} />
  if (creating) return <AssignmentForm slug={slug} scheduleId={scheduleId} onDone={(id) => { setCreating(false); if (id) setOpen(id) }} />
  if (list.isLoading) return <Loading />
  if (list.error) return <ErrorBox error={list.error} />

  const items = list.data?.items ?? []

  return (
    <div className="grid gap-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-muted-foreground">Uy vazifasi — o'qituvchi baholaydi. Test — tizim avtomatik baholaydi.</p>
        <Button onClick={() => setCreating(true)}><Plus /> Yangi topshiriq</Button>
      </div>

      {items.length === 0 ? (
        <Empty title="Hali topshiriq yo'q">Birinchi uy vazifasi yoki testni yarating — o'quvchilar va ota-onalarga xabar boradi.</Empty>
      ) : (
        <ul className="grid gap-2">
          {items.map((a) => (
            <li key={a.id}>
              <button type="button" onClick={() => setOpen(a.id)} className="w-full text-left">
                <Card className="flex flex-wrap items-center justify-between gap-3 p-4 transition hover:border-gold">
                  <div className="flex min-w-0 items-center gap-3">
                    <span className="workspace-icon">{a.type === 'quiz' ? <ListChecks size={18} /> : <ClipboardList size={18} />}</span>
                    <div className="min-w-0">
                      <p className="truncate font-medium">{a.title}</p>
                      <p className="text-xs text-muted-foreground">
                        {typeLabel[a.type]} · {a.max_score} ball{a.due_at && ` · muddat: ${formatDate(a.due_at)}`}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    {a.status === 'draft' ? <Badge tone="warning">Qoralama</Badge> : <Badge tone="success">E'lon qilingan</Badge>}
                    <span className="text-xs text-muted-foreground tabular-nums">{a.submissions_count ?? 0}/{list.data?.students ?? 0} topshirdi</span>
                  </div>
                </Card>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

interface DraftQuestion {
  prompt: string
  options: string[]
  correct_option: number
  points: number
}

const emptyQuestion = (): DraftQuestion => ({ prompt: '', options: ['', ''], correct_option: 0, points: 1 })

function AssignmentForm({ slug, scheduleId, onDone }: { slug: string; scheduleId: string; onDone: (id?: string) => void }) {
  const queryClient = useQueryClient()
  const [type, setType] = useState<AssignmentType>('homework')
  const [title, setTitle] = useState('')
  const [description, setDescription] = useState('')
  const [due, setDue] = useState('')
  const [maxScore, setMaxScore] = useState('10')
  const [questions, setQuestions] = useState<DraftQuestion[]>([emptyQuestion()])

  const save = useMutation({
    mutationFn: () => api<Assignment>(`/t/${slug}/schedules/${scheduleId}/assignments`, {
      method: 'POST',
      body: {
        type,
        title,
        description: description || null,
        due_at: due ? new Date(due).toISOString() : null,
        ...(type === 'homework' ? { max_score: Number(maxScore) || 10 } : { questions }),
      },
    }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['assignments', slug, scheduleId] })
      onDone(res.data.id)
    },
  })

  const patch = (i: number, q: Partial<DraftQuestion>) => setQuestions((qs) => qs.map((x, j) => (j === i ? { ...x, ...q } : x)))
  const err = (key: string) => (save.error instanceof ApiError ? save.error.errors[key]?.[0] : undefined)

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate()
  }

  return (
    <Card className="grid gap-4">
      <div className="flex items-center justify-between">
        <h3 className="text-lg">Yangi topshiriq</h3>
        <Button variant="ghost" size="sm" onClick={() => onDone()}><X /> Bekor qilish</Button>
      </div>
      <form className="grid gap-4" onSubmit={onSubmit}>
        <div className="flex gap-2" role="radiogroup" aria-label="Topshiriq turi">
          {(['homework', 'quiz'] as const).map((t) => (
            <Button key={t} type="button" variant={type === t ? 'default' : 'outline'} aria-pressed={type === t} onClick={() => setType(t)}>
              {t === 'quiz' ? <ListChecks /> : <ClipboardList />} {typeLabel[t]}
            </Button>
          ))}
        </div>
        <div className="grid gap-3 md:grid-cols-[2fr_1fr_1fr]">
          <Field label="Nomi" error={err('title')}>
            <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder={type === 'quiz' ? 'Kasrlar bo\'yicha test' : 'Mashq 12–15'} required />
          </Field>
          <Field label="Muddat (ixtiyoriy)" error={err('due_at')}>
            <Input type="datetime-local" value={due} onChange={(e) => setDue(e.target.value)} />
          </Field>
          {type === 'homework' ? (
            <Field label="Maksimal ball" error={err('max_score')}>
              <Input type="number" min={1} max={1000} value={maxScore} onChange={(e) => setMaxScore(e.target.value)} />
            </Field>
          ) : (
            <Field label="Maksimal ball" hint="Savollar ballari yig'indisi">
              <Input value={questions.reduce((s, q) => s + (q.points || 0), 0)} readOnly />
            </Field>
          )}
        </div>
        <Field label={type === 'quiz' ? 'Ko\'rsatma (ixtiyoriy)' : 'Vazifa matni'} error={err('description')}>
          <Textarea rows={3} value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Nima qilish kerakligini yozing" />
        </Field>

        {type === 'quiz' && (
          <div className="grid gap-3">
            {err('questions') && <p className="text-sm text-destructive">{err('questions')}</p>}
            {questions.map((q, i) => (
              <div key={i} className="grid gap-3 rounded-xl border border-border bg-background/60 p-4">
                <div className="flex items-start gap-2">
                  <span className="mt-2 text-sm font-semibold tabular-nums">{i + 1}.</span>
                  <Input className="flex-1" value={q.prompt} onChange={(e) => patch(i, { prompt: e.target.value })} placeholder="Savol matni" required aria-label={`${i + 1}-savol`} />
                  <Input className="w-20" type="number" min={1} max={100} value={q.points} onChange={(e) => patch(i, { points: Number(e.target.value) || 1 })} aria-label="Ball" title="Ball" />
                  {questions.length > 1 && (
                    <Button type="button" variant="ghost" size="icon" aria-label="Savolni o'chirish" onClick={() => setQuestions((qs) => qs.filter((_, j) => j !== i))}><Trash2 /></Button>
                  )}
                </div>
                <div className="grid gap-2 pl-6">
                  {q.options.map((opt, k) => (
                    <label key={k} className="flex items-center gap-2 text-sm">
                      <input type="radio" name={`correct-${i}`} checked={q.correct_option === k} onChange={() => patch(i, { correct_option: k })} aria-label="To'g'ri javob" />
                      <Input value={opt} onChange={(e) => patch(i, { options: q.options.map((o, m) => (m === k ? e.target.value : o)) })} placeholder={`${k + 1}-variant`} required />
                      {q.options.length > 2 && (
                        <Button type="button" variant="ghost" size="icon" aria-label="Variantni o'chirish" onClick={() => patch(i, {
                          options: q.options.filter((_, m) => m !== k),
                          correct_option: q.correct_option === k ? 0 : q.correct_option > k ? q.correct_option - 1 : q.correct_option,
                        })}><X /></Button>
                      )}
                    </label>
                  ))}
                  {q.options.length < 8 && (
                    <button type="button" className="auth-link justify-self-start text-xs" onClick={() => patch(i, { options: [...q.options, ''] })}>+ variant qo'shish</button>
                  )}
                  <p className="text-xs text-muted-foreground">Doiracha — to'g'ri javob. O'quvchi uni testni topshirgandan keyin ko'radi.</p>
                </div>
              </div>
            ))}
            <Button type="button" variant="outline" className="justify-self-start" onClick={() => setQuestions((qs) => [...qs, emptyQuestion()])}><Plus /> Savol qo'shish</Button>
          </div>
        )}

        {save.error && !err('title') && <ErrorBox error={save.error} />}
        <div className="flex gap-2">
          <Button type="submit" size="lg" disabled={save.isPending}>{save.isPending ? 'Saqlanmoqda…' : 'Qoralama sifatida saqlash'}</Button>
        </div>
      </form>
    </Card>
  )
}

function AssignmentReview({ slug, id, onBack }: { slug: string; id: string; onBack: () => void }) {
  const queryClient = useQueryClient()
  const key = ['assignment', slug, id]

  const detail = useQuery({
    queryKey: key,
    queryFn: async () => (await api<AssignmentDetail>(`/t/${slug}/assignments/${id}`)).data,
  })

  const refresh = () => Promise.all([
    queryClient.invalidateQueries({ queryKey: key }),
    queryClient.invalidateQueries({ queryKey: ['assignments', slug] }),
  ])

  const publish = useMutation({
    mutationFn: () => api(`/t/${slug}/assignments/${id}/publish`, { method: 'POST' }),
    onSuccess: refresh,
  })

  const remove = useMutation({
    mutationFn: () => api(`/t/${slug}/assignments/${id}`, { method: 'DELETE' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['assignments', slug] })
      onBack()
    },
  })

  if (detail.isLoading) return <Loading />
  if (detail.error) return <ErrorBox error={detail.error} />
  const a = detail.data
  if (!a) return null

  const submitted = a.roster.filter((r) => r.submission).length

  return (
    <div className="grid gap-4">
      <Button variant="ghost" size="sm" className="justify-self-start" onClick={onBack}><ArrowLeft /> Topshiriqlar</Button>
      <Card className="grid gap-3">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs uppercase tracking-[0.16em] text-muted-foreground">{typeLabel[a.type]} · {a.max_score} ball</p>
            <h3 className="text-xl">{a.title}</h3>
            {a.due_at && <p className="text-sm text-muted-foreground">Muddat: {formatDate(a.due_at)}{a.is_overdue && ' (o\'tgan)'}</p>}
          </div>
          <div className="flex flex-wrap gap-2">
            {a.status === 'draft' ? (
              <Button onClick={() => publish.mutate()} disabled={publish.isPending}><Megaphone /> E'lon qilish</Button>
            ) : (
              <Badge tone="success">E'lon qilingan · {submitted}/{a.roster.length} topshirdi</Badge>
            )}
            {submitted === 0 && (
              <Button variant="destructive" disabled={remove.isPending} onClick={() => confirm('Topshiriq o\'chirilsinmi?') && remove.mutate()}><Trash2 /> O'chirish</Button>
            )}
          </div>
        </div>
        {a.description && <p className="whitespace-pre-line text-sm">{a.description}</p>}
        {publish.isSuccess && <SuccessBox>Topshiriq e'lon qilindi — o'quvchilarga xabar yuborildi.</SuccessBox>}
        {(publish.error || remove.error) && <ErrorBox error={publish.error ?? remove.error} />}

        {a.questions && a.questions.length > 0 && (
          <ol className="grid gap-2 text-sm">
            {a.questions.map((q) => (
              <li key={q.position} className="rounded-xl border border-border px-4 py-3">
                <p className="font-medium">{q.position}. {q.prompt} <span className="text-xs text-muted-foreground">({q.points} ball)</span></p>
                <ul className="mt-1 grid gap-0.5 pl-4">
                  {q.options.map((o, k) => (
                    <li key={k} className={k === q.correct_option ? 'font-medium text-emerald-700' : 'text-muted-foreground'}>
                      {k === q.correct_option ? '✓' : '○'} {o}
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ol>
        )}
      </Card>

      <h3 className="text-lg">O'quvchilar javoblari</h3>
      {a.roster.length === 0 ? (
        <Empty title="Guruhda o'quvchi yo'q">Avval «O'quvchilar» bo'limida o'quvchi qo'shing.</Empty>
      ) : (
        <div className="grid gap-2">
          {a.roster.map((r) => (
            <RosterRow key={r.student.id} slug={slug} assignment={a} name={r.student.name} submission={r.submission} onGraded={refresh} />
          ))}
        </div>
      )}
    </div>
  )
}

function RosterRow({ slug, assignment, name, submission, onGraded }: {
  slug: string
  assignment: AssignmentDetail
  name: string
  submission: Submission | null
  onGraded: () => unknown
}) {
  const [score, setScore] = useState(submission?.score?.toString() ?? '')
  const [feedback, setFeedback] = useState(submission?.feedback ?? '')

  const grade = useMutation({
    mutationFn: () => api(`/t/${slug}/submissions/${submission!.id}/grade`, { method: 'PUT', body: { score: Number(score), feedback: feedback || null } }),
    onSuccess: onGraded,
  })

  return (
    <Card className="grid gap-3 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="font-medium">{name}</p>
        {!submission ? (
          <Badge>Topshirmagan</Badge>
        ) : (
          <div className="flex items-center gap-2">
            {submission.is_late && <Badge tone="warning">Kechikkan</Badge>}
            {submission.status === 'graded'
              ? <Badge tone="success">{submission.score}/{assignment.max_score}</Badge>
              : <Badge tone="info">Tekshirish kutilmoqda</Badge>}
            <span className="text-xs text-muted-foreground">{formatDate(submission.submitted_at)}</span>
          </div>
        )}
      </div>

      {submission && assignment.type === 'homework' && (
        <>
          <p className="whitespace-pre-line rounded-xl bg-muted/60 px-4 py-3 text-sm">{submission.answer_text}</p>
          <form className="grid gap-2 md:grid-cols-[120px_1fr_auto] md:items-end" onSubmit={(e) => { e.preventDefault(); grade.mutate() }}>
            <Field label={`Ball (0–${assignment.max_score})`}>
              <Input type="number" min={0} max={assignment.max_score} value={score} onChange={(e) => setScore(e.target.value)} required />
            </Field>
            <Field label="Izoh (ixtiyoriy)">
              <Input value={feedback} onChange={(e) => setFeedback(e.target.value)} placeholder="Yaxshi ish! 3-masalani qayta ko'ring." />
            </Field>
            <Button type="submit" disabled={grade.isPending}>{submission.status === 'graded' ? 'Bahoni yangilash' : 'Baholash'}</Button>
          </form>
          {grade.error && <ErrorBox error={grade.error} />}
        </>
      )}
    </Card>
  )
}


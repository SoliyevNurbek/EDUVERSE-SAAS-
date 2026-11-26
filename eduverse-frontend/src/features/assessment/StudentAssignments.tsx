import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, CheckCircle2, ClipboardList, ListChecks, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { formatDate } from '@/lib/format'
import type { Assignment } from '@/lib/types'
import { Badge, Card, Empty, ErrorBox, Loading, SuccessBox, Textarea } from '@/shared/components/ui'

function StatusBadge({ a }: { a: Assignment }) {
  const s = a.submission
  if (s?.status === 'graded') return <Badge tone="success">{s.score}/{a.max_score}</Badge>
  if (s) return <Badge tone="info">Tekshirilmoqda</Badge>
  if (a.is_overdue) return <Badge tone="danger">Muddati o'tgan</Badge>
  return <Badge tone="warning">Bajarilmagan</Badge>
}

/**
 * O'quvchi: o'z topshiriqlari va ularni bajarish. Ota-ona: `childLinkId` bilan — faqat ko'rish.
 */
export function StudentAssignments({ childLinkId }: { childLinkId?: string }) {
  const [open, setOpen] = useState<string | null>(null)
  const readOnly = Boolean(childLinkId)

  const list = useQuery({
    queryKey: ['my-assignments', childLinkId ?? 'self'],
    queryFn: async () => (await api<Assignment[]>(childLinkId ? `/parent/children/${childLinkId}/assignments` : '/student/assignments')).data,
  })

  if (open && !readOnly) return <AssignmentWork id={open} onBack={() => setOpen(null)} />
  if (list.isLoading) return <Loading />
  if (list.error) return <ErrorBox error={list.error} />

  const items = list.data ?? []
  if (items.length === 0) {
    return <Empty title="Topshiriqlar yo'q">{readOnly ? 'O\'qituvchi topshiriq berganda shu yerda ko\'rinadi.' : 'O\'qituvchingiz uy vazifasi yoki test berganda shu yerda paydo bo\'ladi.'}</Empty>
  }

  return (
    <ul className="grid gap-2">
      {items.map((a) => {
        const pending = !a.submission && !readOnly
        const body = (
          <Card className={`flex flex-wrap items-center justify-between gap-3 p-4 ${pending ? 'transition hover:border-gold' : ''}`}>
            <div className="flex min-w-0 items-center gap-3">
              <span className="workspace-icon">{a.type === 'quiz' ? <ListChecks size={18} /> : <ClipboardList size={18} />}</span>
              <div className="min-w-0">
                <p className="truncate font-medium">{a.title}</p>
                <p className="text-xs text-muted-foreground">
                  {a.type === 'quiz' ? 'Test' : 'Uy vazifasi'} · {a.schedule?.title}
                  {a.due_at && ` · muddat: ${formatDate(a.due_at)}`}
                </p>
                {a.submission?.feedback && <p className="mt-1 text-xs italic text-foreground/80">O'qituvchi: «{a.submission.feedback}»</p>}
              </div>
            </div>
            <StatusBadge a={a} />
          </Card>
        )
        return (
          <li key={a.id}>
            {readOnly ? body : <button type="button" className="w-full text-left" onClick={() => setOpen(a.id)}>{body}</button>}
          </li>
        )
      })}
    </ul>
  )
}

function AssignmentWork({ id, onBack }: { id: string; onBack: () => void }) {
  const queryClient = useQueryClient()
  const [text, setText] = useState<string | null>(null)
  const [answers, setAnswers] = useState<Record<number, number>>({})

  const detail = useQuery({
    queryKey: ['assignment-work', id],
    queryFn: async () => (await api<Assignment>(`/assignments/${id}`)).data,
  })

  const submit = useMutation({
    mutationFn: (body: object) => api(`/assignments/${id}/submit`, { method: 'POST', body }),
    onSuccess: () => Promise.all([
      queryClient.invalidateQueries({ queryKey: ['assignment-work', id] }),
      queryClient.invalidateQueries({ queryKey: ['my-assignments'] }),
      queryClient.invalidateQueries({ queryKey: ['notifications'] }),
    ]),
  })

  if (detail.isLoading) return <Loading />
  if (detail.error) return <ErrorBox error={detail.error} />
  const a = detail.data
  if (!a) return null

  const s = a.submission
  const questions = a.questions ?? []
  const graded = s?.status === 'graded'
  const answerText = text ?? s?.answer_text ?? ''

  return (
    <div className="grid gap-4">
      <Button variant="ghost" size="sm" className="justify-self-start" onClick={onBack}><ArrowLeft /> Topshiriqlar</Button>
      <Card className="grid gap-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs uppercase tracking-[0.16em] text-muted-foreground">{a.type === 'quiz' ? 'Test' : 'Uy vazifasi'} · {a.max_score} ball</p>
            <h3 className="text-xl">{a.title}</h3>
            <p className="text-sm text-muted-foreground">
              {a.tenant?.name} · {a.schedule?.title}{a.due_at && ` · muddat: ${formatDate(a.due_at)}`}
            </p>
          </div>
          <StatusBadge a={a} />
        </div>
        {a.description && <p className="whitespace-pre-line text-sm">{a.description}</p>}
        {s?.feedback && <SuccessBox>O'qituvchi izohi: {s.feedback}</SuccessBox>}

        {a.type === 'homework' ? (
          <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); submit.mutate({ answer_text: answerText }) }}>
            <Textarea rows={8} value={answerText} onChange={(e) => setText(e.target.value)} disabled={graded} placeholder="Javobingizni shu yerga yozing…" aria-label="Javob" />
            {!graded && (
              <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" size="lg" disabled={submit.isPending || !answerText.trim()}>
                  {submit.isPending ? 'Yuborilmoqda…' : s ? 'Javobni yangilash' : 'Javobni yuborish'}
                </Button>
                {a.is_overdue && <span className="text-xs text-amber-700">Muddat o'tgan — javob «kechikkan» deb belgilanadi.</span>}
              </div>
            )}
          </form>
        ) : (
          <form className="grid gap-3" onSubmit={(e) => {
            e.preventDefault()
            if (Object.keys(answers).length < questions.length && !confirm('Barcha savollarga javob bermadingiz. Baribir topshirasizmi?')) return
            submit.mutate({ answers: questions.map((_, i) => answers[i] ?? null) })
          }}>
            {questions.map((q, i) => {
              const chosen = s ? s.answers?.[i] ?? null : answers[i]
              return (
                <fieldset key={q.position} className="grid gap-2 rounded-xl border border-border p-4" disabled={Boolean(s)}>
                  <legend className="px-1 text-sm font-medium">{q.position}. {q.prompt} <span className="text-xs font-normal text-muted-foreground">({q.points} ball)</span></legend>
                  {q.options.map((o, k) => {
                    const correct = s && q.correct_option === k
                    const wrong = s && chosen === k && q.correct_option !== k
                    return (
                      <label key={k} className={`flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm ${correct ? 'bg-emerald-50 text-emerald-800' : wrong ? 'bg-red-50 text-red-700' : ''}`}>
                        <input type="radio" name={`q-${i}`} checked={chosen === k} onChange={() => setAnswers((x) => ({ ...x, [i]: k }))} />
                        <span className="flex-1">{o}</span>
                        {correct && <CheckCircle2 className="size-4" aria-label="To'g'ri javob" />}
                        {wrong && <XCircle className="size-4" aria-label="Noto'g'ri" />}
                      </label>
                    )
                  })}
                </fieldset>
              )
            })}
            {!s && (
              <Button type="submit" size="lg" className="justify-self-start" disabled={submit.isPending}>
                {submit.isPending ? 'Tekshirilmoqda…' : 'Testni topshirish'}
              </Button>
            )}
            {s && <p className="font-display text-2xl">Natija: {s.score}/{a.max_score}</p>}
          </form>
        )}
        {submit.isSuccess && a.type === 'homework' && <SuccessBox>Javobingiz yuborildi. O'qituvchi baholagach xabar olasiz.</SuccessBox>}
        {submit.error && <ErrorBox error={submit.error} />}
      </Card>
    </div>
  )
}

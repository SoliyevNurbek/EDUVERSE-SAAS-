import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Lock, PlayCircle } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/features/auth/AuthContext'
import { api } from '@/lib/api'
import { formatDuration, formatPrice, levelLabels } from '@/lib/format'
import type { CourseDetail, Enrollment, LessonOutline, Payment, PaymentMethod } from '@/lib/types'
import { ReceiptUploader } from '@/shared/components/ReceiptUploader'
import { YouTubePlayer, VideoCredit } from '@/shared/components/YouTubePlayer'
import { Badge, Card, ErrorBox, Field, Loading, Progress, SuccessBox, Textarea } from '@/shared/components/ui'

interface EnrollResult {
  enrollment: Enrollment
  payment: Payment | null
  payment_instructions: string | null
  payment_methods: PaymentMethod[]
}

export function CourseDetailPage() {
  const { courseId = '' } = useParams()
  const { user } = useAuth()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [note, setNote] = useState('')
  const [preview, setPreview] = useState<LessonOutline | null>(null)

  const course = useQuery({
    queryKey: ['course', courseId, user?.id ?? 'guest'],
    queryFn: async () => (await api<CourseDetail>(`/marketplace/courses/${courseId}`)).data,
  })

  const enroll = useMutation({
    mutationFn: () => api<EnrollResult>(`/courses/${courseId}/enroll`, { method: 'POST', body: { payer_note: note || null } }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['course', courseId] })
      queryClient.invalidateQueries({ queryKey: ['student'] })
    },
  })

  if (course.isLoading) return <Loading />
  if (course.error) return <ErrorBox error={course.error} />
  const c = course.data
  if (!c) return null

  const enrollment = c.enrollment
  const active = enrollment?.status === 'active'
  const pending = enrollment?.status === 'pending_payment'
  const pendingPayment = c.pending_payment ?? (enroll.data?.data.payment?.status === 'pending' ? enroll.data.data.payment : null)
  const completed = new Set(c.completed_lesson_ids ?? [])
  const allLessons = c.sections.flatMap((s) => s.lessons)
  const firstOpen = allLessons.find((l) => active || l.is_preview)
  const shownPreview = preview ?? allLessons.find((l) => l.is_preview && l.video) ?? null

  return (
    <div className="grid gap-8 lg:grid-cols-[1fr_340px]">
      <div className="grid gap-6">
        <div>
          <div className="mb-3 flex flex-wrap gap-1.5">
            {c.category && <Badge>{c.category.name}</Badge>}
            <Badge>{levelLabels[c.level]}</Badge>
            <Badge tone={c.is_free ? 'success' : 'info'}>{formatPrice(c.price, c.currency)}</Badge>
          </div>
          <h1 className="text-3xl font-semibold tracking-tight text-foreground">{c.title}</h1>
          {c.summary && <p className="mt-3 text-muted-foreground">{c.summary}</p>}
          <p className="mt-3 text-sm text-muted-foreground">
            {c.tenant && (
              <>
                <Link to={`/markazlar/${c.tenant.slug}`}>{c.tenant.name}</Link> ·{' '}
              </>
            )}
            O'qituvchi: {c.instructor?.name} · {c.lessons_count} dars
            {c.students_count !== null && ` · ${c.students_count} o'quvchi`}
          </p>
        </div>

        {shownPreview?.video && !active && (
          <div className="grid gap-2">
            <p className="text-sm font-medium">Bepul ko'rish: {shownPreview.title}</p>
            <YouTubePlayer video={shownPreview.video} title={shownPreview.title} />
            <VideoCredit video={shownPreview.video} />
          </div>
        )}

        {c.description && (
          <Card>
            <h2 className="mb-2 text-lg font-semibold">Kurs haqida</h2>
            <p className="whitespace-pre-line text-sm leading-relaxed text-muted-foreground">{c.description}</p>
          </Card>
        )}

        <Card>
          <h2 className="mb-4 text-lg font-semibold">Kurs dasturi</h2>
          <div className="grid gap-5">
            {c.sections.map((s, si) => (
              <div key={s.id}>
                <p className="mb-2 text-sm font-semibold text-foreground">
                  {si + 1}. {s.title}
                </p>
                <ul className="grid gap-1">
                  {s.lessons.map((l) => {
                    const open = active || l.is_preview
                    const done = completed.has(l.id)
                    return (
                      <li key={l.id}>
                        <button
                          type="button"
                          disabled={!open}
                          onClick={() => {
                            if (active) navigate(`/darslar/${l.id}`)
                            else if (l.video) setPreview(l)
                            else if (user) navigate(`/darslar/${l.id}`)
                            else navigate('/kirish')
                          }}
                          className="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                        >
                          {done ? (
                            <CheckCircle2 className="size-4 text-emerald-600" aria-label="Tugatilgan" />
                          ) : open ? (
                            <PlayCircle className="size-4 text-primary" aria-hidden="true" />
                          ) : (
                            <Lock className="size-4 text-muted-foreground" aria-label="Yopiq" />
                          )}
                          <span className="flex-1">{l.title}</span>
                          {l.is_preview && !active && <Badge tone="success">Bepul ko'rish</Badge>}
                          {formatDuration(l.duration_seconds) && (
                            <span className="text-xs text-muted-foreground">{formatDuration(l.duration_seconds)}</span>
                          )}
                        </button>
                      </li>
                    )
                  })}
                </ul>
              </div>
            ))}
          </div>
        </Card>
      </div>

      <aside className="lg:sticky lg:top-24 lg:self-start">
        <Card className="grid gap-4">
          {c.thumbnail_url && <img src={c.thumbnail_url} alt="" className="aspect-video w-full rounded-lg object-cover" />}
          <p className="text-2xl font-semibold">{formatPrice(c.price, c.currency)}</p>

          {active && enrollment && (
            <>
              <div className="grid gap-1.5">
                <div className="flex justify-between text-sm">
                  <span>Natijangiz</span>
                  <span className="font-medium">{enrollment.progress_percent}%</span>
                </div>
                <Progress value={enrollment.progress_percent} />
              </div>
              {firstOpen && (
                <Button size="lg" onClick={() => navigate(`/darslar/${(allLessons.find((l) => !completed.has(l.id)) ?? firstOpen).id}`)}>
                  {enrollment.progress_percent > 0 ? 'Davom ettirish' : "O'qishni boshlash"}
                </Button>
              )}
              {enrollment.completed_at && <SuccessBox>Tabriklaymiz! Siz bu kursni tugatdingiz.</SuccessBox>}
            </>
          )}

          {!active && !user && (
            <Button size="lg" onClick={() => navigate(`/kirish?qaytish=/kurslar/${c.id}`)}>
              Kursga yozilish uchun kiring
            </Button>
          )}

          {!active && user && (
            <>
              {!c.is_free && !(pending && pendingPayment) && (
                <Field label="To'lov izohi (ixtiyoriy)" hint="Masalan: to'lov sanasi yoki karta egasining ismi">
                  <Textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={1000} className="min-h-16" />
                </Field>
              )}
              {!(pending && pendingPayment) && (
                <Button size="lg" onClick={() => enroll.mutate()} disabled={enroll.isPending}>
                  {enroll.isPending ? 'Yuborilmoqda…' : c.is_free ? 'Bepul yozilish' : "Kursga yozilish (to'lov)"}
                </Button>
              )}
            </>
          )}

          {enroll.error && <ErrorBox error={enroll.error} />}
          {enroll.data?.message && <SuccessBox>{enroll.data.message}</SuccessBox>}

          {pending && pendingPayment && (
            <div className="grid gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
              <div>
                <p className="font-medium">
                  {pendingPayment.receipt ? "Chek yuborildi — markaz tekshirmoqda" : "1-qadam: to'lovni amalga oshiring"}
                </p>
                {!pendingPayment.receipt && <p className="mt-1">2-qadam: to'lov chekini (skrinshot yoki PDF) yuklang.</p>}
              </div>
              <ReceiptUploader payment={pendingPayment} />
            </div>
          )}

          {!c.is_free && (
            <p className="text-xs text-muted-foreground">
              Hozircha to'lov chek orqali tekshiriladi. Click va Payme orqali onlayn to'lov keyinroq ulanadi.
            </p>
          )}
        </Card>
      </aside>
    </div>
  )
}

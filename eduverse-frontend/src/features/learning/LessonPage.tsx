import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, CheckCircle2 } from 'lucide-react'
import { useCallback } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import type { CourseDetail, Enrollment, Lesson } from '@/lib/types'
import { LessonVideo } from '@/shared/components/LessonVideo'
import { Card, ErrorBox, Loading, Progress, SuccessBox } from '@/shared/components/ui'

export function LessonPage() {
  const { lessonId = '' } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const lesson = useQuery({
    queryKey: ['lesson', lessonId],
    queryFn: async () => (await api<Lesson>(`/lessons/${lessonId}`)).data,
  })

  const courseId = lesson.data?.course.id
  const course = useQuery({
    queryKey: ['course', courseId, 'player'],
    enabled: !!courseId,
    queryFn: async () => (await api<CourseDetail>(`/marketplace/courses/${courseId}`)).data,
  })

  const complete = useMutation({
    mutationFn: () =>
      api<{ enrollment: Enrollment }>(`/lessons/${lessonId}/progress`, {
        method: 'POST',
        body: { watched_seconds: lesson.data?.duration_seconds ?? 0, completed: true },
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['lesson', lessonId] })
      queryClient.invalidateQueries({ queryKey: ['course'] })
      queryClient.invalidateQueries({ queryKey: ['student'] })
    },
  })

  const enrolledNow = course.data?.enrollment?.status === 'active'
  // Shaxsiy video: ko'rilgan vaqt har ~30 soniyada saqlanadi (tugatish — tugma bilan).
  const saveWatched = useCallback(
    (seconds: number) => {
      if (!enrolledNow) return
      api(`/lessons/${lessonId}/progress`, { method: 'POST', body: { watched_seconds: seconds, completed: false } }).catch(() => {})
    },
    [lessonId, enrolledNow],
  )

  if (lesson.isLoading) return <Loading />
  if (lesson.error)
    return (
      <div className="grid gap-4">
        <ErrorBox error={lesson.error} />
        <Button variant="outline" onClick={() => navigate(-1)}>Orqaga</Button>
      </div>
    )
  const l = lesson.data
  if (!l) return null

  const all = course.data?.sections.flatMap((s) => s.lessons) ?? []
  const index = all.findIndex((x) => x.id === l.id)
  const prev = index > 0 ? all[index - 1] : null
  const next = index >= 0 && index < all.length - 1 ? all[index + 1] : null
  const done = new Set(course.data?.completed_lesson_ids ?? [])
  const enrolled = course.data?.enrollment?.status === 'active'

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_300px]">
      <div className="grid gap-4">
        <Link to={`/kurslar/${l.course.id}`} className="flex items-center gap-1 text-sm">
          <ArrowLeft className="size-4" aria-hidden="true" /> {l.course.title}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight">{l.title}</h1>
        <p className="text-sm text-muted-foreground">Bo'lim: {l.section.title}</p>

        {l.video ? (
          <LessonVideo lessonId={l.id} video={l.video} title={l.title} onProgress={saveWatched} />
        ) : (
          <Card className="text-sm text-muted-foreground">Bu darsda video yo'q.</Card>
        )}

        {l.content && (
          <Card>
            <h2 className="mb-2 font-semibold">Dars matni</h2>
            <p className="whitespace-pre-line text-sm leading-relaxed text-muted-foreground">{l.content}</p>
          </Card>
        )}

        <div className="flex flex-wrap items-center gap-2">
          {enrolled && !l.progress.completed && (
            <Button size="lg" onClick={() => complete.mutate()} disabled={complete.isPending}>
              <CheckCircle2 aria-hidden="true" /> {complete.isPending ? 'Saqlanmoqda…' : 'Darsni tugatdim'}
            </Button>
          )}
          {l.progress.completed && <SuccessBox>Bu dars tugatilgan.</SuccessBox>}
          <span className="flex-1" />
          {prev && (
            <Button variant="outline" onClick={() => navigate(`/darslar/${prev.id}`)} disabled={!enrolled && !prev.is_preview}>
              <ArrowLeft aria-hidden="true" /> Oldingi
            </Button>
          )}
          {next && (
            <Button variant="outline" onClick={() => navigate(`/darslar/${next.id}`)} disabled={!enrolled && !next.is_preview}>
              Keyingi <ArrowRight aria-hidden="true" />
            </Button>
          )}
        </div>
        {complete.error && <ErrorBox error={complete.error} />}
      </div>

      <aside className="lg:sticky lg:top-24 lg:self-start">
        <Card className="grid gap-3">
          {course.data?.enrollment && (
            <div className="grid gap-1.5">
              <div className="flex justify-between text-sm">
                <span>Kurs natijasi</span>
                <span className="font-medium">{course.data.enrollment.progress_percent}%</span>
              </div>
              <Progress value={course.data.enrollment.progress_percent} />
            </div>
          )}
          <ul className="grid gap-1 text-sm">
            {all.map((x, i) => (
              <li key={x.id}>
                <Link
                  to={`/darslar/${x.id}`}
                  className={`flex items-center gap-2 rounded-md px-2 py-1.5 no-underline ${x.id === l.id ? 'bg-muted font-medium text-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                  {done.has(x.id) ? (
                    <CheckCircle2 className="size-3.5 text-emerald-600" aria-label="Tugatilgan" />
                  ) : (
                    <span className="w-3.5 text-center text-xs">{i + 1}</span>
                  )}
                  <span className="truncate">{x.title}</span>
                </Link>
              </li>
            ))}
          </ul>
        </Card>
      </aside>
    </div>
  )
}

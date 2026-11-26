import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Eye, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { courseStatusLabels, formatDate } from '@/lib/format'
import type { Category, CourseDetail, Enrollment, Section, UserSummary } from '@/lib/types'
import { Badge, Card, ErrorBox, Field, Input, Loading, Progress, Select, SuccessBox, Textarea } from '@/shared/components/ui'
import { useStudioVideos } from './useStudioVideos'
import { VideoLibrary } from './VideoLibrary'

type Student = Enrollment & { student: UserSummary }

export function CourseEditorPage() {
  const { tenant = '', courseId = '' } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const base = `/t/${tenant}/studio`
  const key = ['studio', tenant, 'course', courseId]

  const course = useQuery({
    queryKey: key,
    queryFn: async () => (await api<CourseDetail>(`${base}/courses/${courseId}`)).data,
  })
  const categories = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: async () => (await api<Category[]>('/marketplace/categories')).data,
  })
  const students = useQuery({
    queryKey: [...key, 'students'],
    queryFn: async () => (await api<Student[]>(`${base}/courses/${courseId}/students`)).data,
  })

  const setData = (data: CourseDetail) => queryClient.setQueryData(key, data)

  const action = useMutation({
    mutationFn: (path: string) => api<CourseDetail>(`${base}/courses/${courseId}/${path}`, { method: 'POST' }),
    onSuccess: (res) => setData(res.data),
  })

  const remove = useMutation({
    mutationFn: () => api(`${base}/courses/${courseId}`, { method: 'DELETE' }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['studio', tenant] })
      navigate('/studiya')
    },
  })

  const [sectionTitle, setSectionTitle] = useState('')
  const addSection = useMutation({
    mutationFn: () => api<CourseDetail>(`${base}/courses/${courseId}/sections`, { method: 'POST', body: { title: sectionTitle } }),
    onSuccess: (res) => {
      setData(res.data)
      setSectionTitle('')
    },
  })

  if (course.isLoading) return <Loading />
  if (course.error) return <ErrorBox error={course.error} />
  const c = course.data
  if (!c) return null

  return (
    <div className="grid gap-6">
      <Link to="/studiya" className="flex items-center gap-1 text-sm">
        <ArrowLeft className="size-4" aria-hidden="true" /> Kurslarim
      </Link>

      <div className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold tracking-tight">{c.title}</h1>
        <Badge tone={c.status === 'published' ? 'success' : 'warning'}>{courseStatusLabels[c.status]}</Badge>
        {c.status === 'published' ? (
          <>
            <Button variant="outline" asChild>
              <Link to={`/kurslar/${c.id}`}><Eye aria-hidden="true" /> Ko'rish</Link>
            </Button>
            <Button variant="outline" onClick={() => action.mutate('unpublish')} disabled={action.isPending}>Qoralamaga qaytarish</Button>
          </>
        ) : (
          <Button onClick={() => action.mutate('publish')} disabled={action.isPending}>Nashr qilish</Button>
        )}
        <Button
          variant="destructive"
          onClick={() => {
            if (window.confirm("Kursni o'chirasizmi? O'quvchilari bo'lsa, kurs arxivlanadi.")) remove.mutate()
          }}
        >
          <Trash2 aria-hidden="true" /> O'chirish
        </Button>
      </div>
      {action.error && <ErrorBox error={action.error} />}
      {action.data?.message && <SuccessBox>{action.data.message}</SuccessBox>}
      {remove.error && <ErrorBox error={remove.error} />}

      <div className="grid gap-6 lg:grid-cols-[1fr_380px]">
        <div className="grid gap-4">
          <h2 className="text-lg font-semibold">Kurs dasturi</h2>
          {c.sections.map((s) => (
            <SectionEditor tenant={tenant} key={s.id} section={s} base={base} onChange={setData} />
          ))}
          <Card>
            <form
              className="flex gap-2"
              onSubmit={(e) => {
                e.preventDefault()
                addSection.mutate()
              }}
            >
              <Input value={sectionTitle} onChange={(e) => setSectionTitle(e.target.value)} placeholder="Yangi bo'lim nomi, masalan: Kirish" required />
              <Button type="submit" disabled={addSection.isPending}>Bo'lim qo'shish</Button>
            </form>
            {addSection.error && <div className="mt-2"><ErrorBox error={addSection.error} /></div>}
          </Card>
          <VideoLibrary tenant={tenant} />
        </div>

        <div className="grid content-start gap-4">
          <CourseInfoForm key={c.id} course={c} base={base} categories={categories.data ?? []} onSaved={setData} />

          <Card className="grid gap-2">
            <h2 className="font-semibold">O'quvchilar ({students.data?.length ?? 0})</h2>
            {students.data?.map((s) => (
              <div key={s.id} className="grid gap-1 border-t border-border pt-2 text-sm">
                <div className="flex justify-between">
                  <span>{s.student.name}</span>
                  <span className="text-xs text-muted-foreground">{s.student.email ?? s.student.phone}</span>
                </div>
                {s.status === 'active' ? <Progress value={s.progress_percent} /> : <Badge tone="warning">To'lov kutilmoqda</Badge>}
                <span className="text-xs text-muted-foreground">Yozilgan: {formatDate(s.enrolled_at)}</span>
              </div>
            ))}
          </Card>
        </div>
      </div>
    </div>
  )
}

function SectionEditor({ section, base, tenant, onChange }: {
  section: Section
  base: string
  tenant: string
  onChange: (data: CourseDetail) => void
}) {
  const emptyLesson = { title: '', video_url: '', video_id: '', content: '', is_preview: false, duration_minutes: '' }
  const [lesson, setLesson] = useState(emptyLesson)
  const [source, setSource] = useState<'youtube' | 'upload'>('youtube')
  const [open, setOpen] = useState(false)
  const videos = useStudioVideos(tenant)
  const attachable = (videos.data ?? []).filter((v) => v.status !== 'failed' && v.status !== 'uploading')

  const add = useMutation({
    mutationFn: () =>
      api<CourseDetail>(`${base}/sections/${section.id}/lessons`, {
        method: 'POST',
        body: {
          ...lesson,
          video_url: source === 'youtube' ? lesson.video_url || null : null,
          video_id: source === 'upload' ? lesson.video_id || null : null,
          duration_minutes: lesson.duration_minutes ? Number(lesson.duration_minutes) : null,
        },
      }),
    onSuccess: (res) => {
      onChange(res.data)
      setLesson(emptyLesson)
      setOpen(false)
    },
  })

  const removeLesson = useMutation({
    mutationFn: (id: string) => api<CourseDetail>(`${base}/lessons/${id}`, { method: 'DELETE' }),
    onSuccess: (res) => onChange(res.data),
  })

  const togglePreview = useMutation({
    mutationFn: ({ id, value }: { id: string; value: boolean }) =>
      api<CourseDetail>(`${base}/lessons/${id}`, { method: 'PATCH', body: { is_preview: value } }),
    onSuccess: (res) => onChange(res.data),
  })

  const setVideo = useMutation({
    mutationFn: ({ id, videoId }: { id: string; videoId: string }) =>
      api<CourseDetail>(`${base}/lessons/${id}`, {
        method: 'PATCH',
        body: videoId ? { video_id: videoId } : { video_url: null },
      }),
    onSuccess: (res) => onChange(res.data),
  })

  const removeSection = useMutation({
    mutationFn: () => api<CourseDetail>(`${base}/sections/${section.id}`, { method: 'DELETE' }),
    onSuccess: (res) => onChange(res.data),
  })

  return (
    <Card className="grid gap-3">
      <div className="flex items-center justify-between gap-2">
        <h3 className="font-semibold">{section.title}</h3>
        <Button
          size="sm"
          variant="ghost"
          onClick={() => {
            if (window.confirm("Bo'lim va undagi barcha darslar o'chiriladi. Davom etasizmi?")) removeSection.mutate()
          }}
        >
          <Trash2 aria-hidden="true" /> Bo'limni o'chirish
        </Button>
      </div>

      <ul className="grid gap-2">
        {section.lessons.map((l) => (
          <li key={l.id} className="flex items-center gap-3 rounded-lg border border-border p-2">
            {l.video?.thumbnail_url ? (
              <img src={l.video.thumbnail_url} alt="" className="h-12 w-20 rounded object-cover" />
            ) : (
              <span className="grid h-12 w-20 place-items-center rounded bg-muted text-xs text-muted-foreground">Video yo'q</span>
            )}
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium">{l.title}</p>
              {l.video?.provider === 'youtube' && (
                <a className="text-xs" href={l.video.watch_url ?? '#'} target="_blank" rel="noreferrer">
                  {l.video.title ?? l.video.youtube_id}
                </a>
              )}
              {l.video?.provider === 'private' && (
                <p className="truncate text-xs text-muted-foreground">
                  Yuklangan: {l.video.title}
                  {l.video.status !== 'ready' && ' (tayyorlanmoqda)'}
                </p>
              )}
            </div>
            {attachable.length > 0 && (
              <Select
                aria-label="Yuklangan videoni biriktirish"
                className="h-9 w-44 text-xs"
                value={l.video?.provider === 'private' ? l.video.id : ''}
                disabled={setVideo.isPending}
                onChange={(e) => {
                  if (!e.target.value && l.video?.provider === 'youtube') return
                  setVideo.mutate({ id: l.id, videoId: e.target.value })
                }}
              >
                <option value="">{l.video?.provider === 'youtube' ? 'YouTube video' : 'Yuklangan video…'}</option>
                {attachable.map((v) => (
                  <option key={v.id} value={v.id}>{v.title}</option>
                ))}
              </Select>
            )}
            <label className="flex items-center gap-1 text-xs">
              <input
                type="checkbox"
                checked={l.is_preview}
                onChange={(e) => togglePreview.mutate({ id: l.id, value: e.target.checked })}
              />
              Bepul ko'rish
            </label>
            <Button
              size="icon-sm"
              variant="ghost"
              aria-label="Darsni o'chirish"
              onClick={() => {
                if (window.confirm(`«${l.title}» darsini o'chirasizmi?`)) removeLesson.mutate(l.id)
              }}
            >
              <Trash2 aria-hidden="true" />
            </Button>
          </li>
        ))}
      </ul>

      {open ? (
        <form
          className="grid gap-3 rounded-lg bg-muted/50 p-3"
          onSubmit={(e) => {
            e.preventDefault()
            add.mutate()
          }}
        >
          <Field label="Dars nomi"><Input value={lesson.title} onChange={(e) => setLesson({ ...lesson, title: e.target.value })} required /></Field>
          <div className="flex flex-wrap gap-4 text-sm" role="radiogroup" aria-label="Video manbasi">
            <label className="flex items-center gap-2">
              <input type="radio" name={`src-${section.id}`} checked={source === 'youtube'} onChange={() => setSource('youtube')} /> YouTube havolasi
            </label>
            <label className="flex items-center gap-2">
              <input type="radio" name={`src-${section.id}`} checked={source === 'upload'} onChange={() => setSource('upload')} /> Yuklangan video
            </label>
          </div>
          {source === 'youtube' ? (
            <Field label="YouTube havolasi" hint="Masalan: https://www.youtube.com/watch?v=bzJQ6qOP_Ic yoki https://youtu.be/…">
              <Input value={lesson.video_url} onChange={(e) => setLesson({ ...lesson, video_url: e.target.value })} placeholder="https://www.youtube.com/watch?v=…" />
            </Field>
          ) : (
            <Field label="Video" hint={attachable.length === 0 ? "Avval yuqoridagi «Videolar» bo'limidan video yuklang." : 'Qayta ishlanayotgan videoni ham tanlash mumkin — tayyor bo\'lgach ko\'rinadi.'}>
              <Select value={lesson.video_id} onChange={(e) => setLesson({ ...lesson, video_id: e.target.value })}>
                <option value="">Videosiz</option>
                {attachable.map((v) => (
                  <option key={v.id} value={v.id}>{v.title}{v.status !== 'ready' ? ' (tayyorlanmoqda)' : ''}</option>
                ))}
              </Select>
            </Field>
          )}
          <Field label="Dars matni (ixtiyoriy)"><Textarea value={lesson.content} onChange={(e) => setLesson({ ...lesson, content: e.target.value })} /></Field>
          <div className="flex flex-wrap items-center gap-4">
            <Field label="Davomiyligi (daqiqa)">
              <Input type="number" min={0} className="w-32" value={lesson.duration_minutes} onChange={(e) => setLesson({ ...lesson, duration_minutes: e.target.value })} />
            </Field>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={lesson.is_preview} onChange={(e) => setLesson({ ...lesson, is_preview: e.target.checked })} />
              Bepul ko'rish uchun ochiq
            </label>
          </div>
          {add.error && <ErrorBox error={add.error} />}
          <div className="flex gap-2">
            <Button type="submit" disabled={add.isPending}>{add.isPending ? 'Qo\'shilmoqda…' : 'Darsni qo\'shish'}</Button>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>Bekor qilish</Button>
          </div>
        </form>
      ) : (
        <Button variant="outline" onClick={() => setOpen(true)}>+ Dars qo'shish</Button>
      )}
      {(removeLesson.error || togglePreview.error || removeSection.error || setVideo.error) && (
        <ErrorBox error={removeLesson.error ?? togglePreview.error ?? removeSection.error ?? setVideo.error} />
      )}
    </Card>
  )
}

function CourseInfoForm({ course, base, categories, onSaved }: {
  course: CourseDetail
  base: string
  categories: Category[]
  onSaved: (data: CourseDetail) => void
}) {
  const [form, setForm] = useState(() => ({
    title: course.title,
    summary: course.summary ?? '',
    description: course.description ?? '',
    price: String(Number(course.price)),
    level: course.level as string,
    category: course.category?.slug ?? '',
    thumbnail_url: course.thumbnail_url ?? '',
  }))

  const save = useMutation({
    mutationFn: () =>
      api<CourseDetail>(`${base}/courses/${course.id}`, {
        method: 'PATCH',
        body: { ...form, category: form.category || null, thumbnail_url: form.thumbnail_url || null },
      }),
    onSuccess: (res) => onSaved(res.data),
  })

  return (
    <Card>
      <form
        className="grid gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <h2 className="font-semibold">Kurs ma'lumotlari</h2>
        <Field label="Nomi"><Input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required /></Field>
        <Field label="Qisqacha tavsif"><Input value={form.summary} onChange={(e) => setForm({ ...form, summary: e.target.value })} maxLength={500} /></Field>
        <Field label="To'liq tavsif"><Textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></Field>
        <div className="grid grid-cols-2 gap-3">
          <Field label="Narx (so'm)" hint="0 — bepul">
            <Input type="number" min={0} step={1000} value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} />
          </Field>
          <Field label="Daraja">
            <Select value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })}>
              <option value="beginner">Boshlang'ich</option>
              <option value="intermediate">O'rta</option>
              <option value="advanced">Yuqori</option>
            </Select>
          </Field>
        </div>
        <Field label="Kategoriya">
          <Select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
            <option value="">Tanlanmagan</option>
            {categories.map((cat) => <option key={cat.id} value={cat.slug}>{cat.name}</option>)}
          </Select>
        </Field>
        <Field label="Muqova rasmi (https havola)" hint="Bo'sh qoldirilsa, birinchi videoli dars rasmi avtomatik qo'yiladi.">
          <Input type="url" value={form.thumbnail_url} onChange={(e) => setForm({ ...form, thumbnail_url: e.target.value })} placeholder="https://i.ytimg.com/vi/VIDEO_ID/hqdefault.jpg" />
        </Field>
        <Button type="submit" disabled={save.isPending}>{save.isPending ? 'Saqlanmoqda…' : 'Saqlash'}</Button>
        {save.error && <ErrorBox error={save.error} />}
        {save.isSuccess && <SuccessBox>Saqlandi.</SuccessBox>}
      </form>
    </Card>
  )
}

import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Film, RotateCcw, Trash2, Upload } from 'lucide-react'
import { useRef, useState } from 'react'
import { Button } from '@/components/ui/button'
import { ApiError, api } from '@/lib/api'
import type { StudioVideo, VideoStatus, VideoUploadState } from '@/lib/types'
import { useStudioVideos, videosKey } from './useStudioVideos'
import { Badge, Card, ErrorBox, Field, Input, Progress } from '@/shared/components/ui'

const statusLabels: Record<VideoStatus, { label: string; tone: 'neutral' | 'success' | 'warning' | 'danger' | 'info' }> = {
  uploading: { label: 'Yuklash tugallanmagan', tone: 'warning' },
  queued: { label: 'Navbatda', tone: 'info' },
  processing: { label: 'Qayta ishlanmoqda', tone: 'info' },
  ready: { label: 'Tayyor', tone: 'success' },
  failed: { label: 'Xato', tone: 'danger' },
}

function formatSize(bytes: number | null) {
  if (!bytes) return ''
  return bytes >= 1024 ** 3 ? `${(bytes / 1024 ** 3).toFixed(1)} GB` : `${Math.max(1, Math.round(bytes / 1024 ** 2))} MB`
}

function formatDuration(s: number | null) {
  if (!s) return ''
  const m = Math.floor(s / 60)
  return `${m}:${String(s % 60).padStart(2, '0')}`
}

/** Bo'laklarni ketma-ket yuboradi; tarmoq uzilsa har bo'lak 4 martagacha qayta yuboriladi. Yuklangan bo'laklar o'tkazib yuboriladi. */
async function sendChunks(base: string, file: File, state: VideoUploadState, onProgress: (done: number) => void, signal: AbortSignal) {
  const done = new Set(state.uploaded_chunks)
  onProgress(done.size)

  for (let i = 0; i < state.total_chunks; i++) {
    if (done.has(i)) continue
    const blob = file.slice(i * state.chunk_size, Math.min(file.size, (i + 1) * state.chunk_size))

    for (let attempt = 1; ; attempt++) {
      if (signal.aborted) throw new ApiError(0, "Yuklash to'xtatildi.")
      const form = new FormData()
      form.append('chunk', blob, 'chunk')
      try {
        await api(`${base}/videos/${state.video.id}/chunks/${i}`, { method: 'POST', body: form })
        break
      } catch (e) {
        const retriable = e instanceof ApiError && (e.status === 0 || e.status >= 500 || e.status === 429)
        if (!retriable || attempt >= 4) throw e
        await new Promise((r) => setTimeout(r, attempt * 2000))
      }
    }
    done.add(i)
    onProgress(done.size)
  }

  return api<StudioVideo>(`${base}/videos/${state.video.id}/complete`, { method: 'POST' })
}

export function VideoLibrary({ tenant }: { tenant: string }) {
  const base = `/t/${tenant}/studio`
  const queryClient = useQueryClient()
  const videos = useStudioVideos(tenant)
  const fileRef = useRef<HTMLInputElement>(null)
  const abort = useRef<AbortController | null>(null)
  const [file, setFile] = useState<File | null>(null)
  const [title, setTitle] = useState('')
  const [progress, setProgress] = useState<{ done: number; total: number } | null>(null)
  const [message, setMessage] = useState<string | null>(null)
  // "Davom ettirish" bosilganda qaysi video uchun fayl tanlanayotgani (dialog bekor qilinsa ham keyingi tanlovda tozalanadi).
  const resumeRef = useRef<StudioVideo | null>(null)

  const refresh = () => queryClient.invalidateQueries({ queryKey: videosKey(tenant) })

  const upload = useMutation({
    mutationFn: async ({ file, title, resume }: { file: File; title: string; resume?: StudioVideo }) => {
      abort.current = new AbortController()
      let state: VideoUploadState
      if (resume) {
        if (resume.size !== file.size) throw new ApiError(422, 'Bu boshqa fayl: hajmi mos kelmadi. Avvalgi faylni tanlang.')
        state = (await api<VideoUploadState>(`${base}/videos/${resume.id}`)).data
      } else {
        state = (await api<VideoUploadState>(`${base}/videos`, { method: 'POST', body: { title, filename: file.name, size: file.size } })).data
        refresh()
      }
      setProgress({ done: 0, total: state.total_chunks })
      return sendChunks(base, file, state, (done) => setProgress({ done, total: state.total_chunks }), abort.current.signal)
    },
    onSuccess: (res) => {
      setMessage(res.message ?? 'Video yuklandi.')
      setFile(null)
      setTitle('')
      if (fileRef.current) fileRef.current.value = ''
    },
    onSettled: () => {
      setProgress(null)
      refresh()
    },
  })

  const remove = useMutation({
    mutationFn: (id: string) => api(`${base}/videos/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      refresh()
      queryClient.invalidateQueries({ queryKey: ['studio', tenant, 'course'] })
    },
  })

  const retry = useMutation({
    mutationFn: (id: string) => api(`${base}/videos/${id}/retry`, { method: 'POST' }),
    onSuccess: refresh,
  })

  const pick = (f: File | null, resume?: StudioVideo) => {
    setMessage(null)
    upload.reset()
    if (!f) return
    if (resume) {
      upload.mutate({ file: f, title: resume.title, resume })
      return
    }
    setFile(f)
    if (!title) setTitle(f.name.replace(/\.[^.]+$/, ''))
  }

  const busy = upload.isPending

  return (
    <Card className="grid gap-4">
      <div className="flex items-center gap-2">
        <Film className="size-5 text-muted-foreground" aria-hidden="true" />
        <h2 className="text-lg font-semibold">Videolar</h2>
      </div>
      <p className="text-sm text-muted-foreground">
        O'z videongizni yuklang — u himoyalangan holda faqat kursga yozilgan o'quvchilarga ko'rsatiladi (havolani tarqatib bo'lmaydi).
        MP4, MOV, MKV yoki WEBM, 2 GB gacha. Yuklangach bir necha daqiqa qayta ishlanadi.
      </p>

      <form
        className="grid gap-3 rounded-lg bg-muted/50 p-3"
        onSubmit={(e) => {
          e.preventDefault()
          if (file) upload.mutate({ file, title })
        }}
      >
        <input
          ref={fileRef}
          type="file"
          accept="video/*,.mkv"
          className="text-sm"
          disabled={busy}
          onClick={(e) => {
            if (!e.isTrusted) return
            resumeRef.current = null
          }}
          onChange={(e) => {
            const resume = resumeRef.current ?? undefined
            resumeRef.current = null
            pick(e.target.files?.[0] ?? null, resume)
            if (resume) e.target.value = ''
          }}
        />
        {file && (
          <Field label="Video nomi">
            <Input value={title} onChange={(e) => setTitle(e.target.value)} required maxLength={255} disabled={busy} />
          </Field>
        )}
        {progress && (
          <div className="grid gap-1.5">
            <div className="flex justify-between text-xs text-muted-foreground">
              <span>Yuklanmoqda… Sahifani yopmang.</span>
              <span>{Math.round((progress.done / Math.max(1, progress.total)) * 100)}%</span>
            </div>
            <Progress value={(progress.done / Math.max(1, progress.total)) * 100} />
          </div>
        )}
        {upload.error && <ErrorBox error={upload.error} />}
        {message && <p className="text-sm text-emerald-700">{message}</p>}
        <div className="flex gap-2">
          {file && !busy && (
            <Button type="submit">
              <Upload aria-hidden="true" /> Yuklash
            </Button>
          )}
          {busy && (
            <Button type="button" variant="ghost" onClick={() => abort.current?.abort()}>
              To'xtatish
            </Button>
          )}
        </div>
      </form>

      {videos.error && <ErrorBox error={videos.error} />}
      {videos.data && videos.data.length > 0 && (
        <ul className="grid gap-2">
          {videos.data.map((v) => (
            <li key={v.id} className="flex flex-wrap items-center gap-3 rounded-lg border border-border p-2">
              {v.thumbnail_url ? (
                <img src={v.thumbnail_url} alt="" className="h-12 w-20 rounded object-cover" />
              ) : (
                <span className="grid h-12 w-20 place-items-center rounded bg-muted">
                  <Film className="size-4 text-muted-foreground" aria-hidden="true" />
                </span>
              )}
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium">{v.title}</p>
                <p className="text-xs text-muted-foreground">
                  {[formatDuration(v.duration_seconds), v.renditions.join(' / '), formatSize(v.size), v.lessons_count ? `${v.lessons_count} darsda` : null]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
                {v.error && <p className="text-xs text-red-700">{v.error}</p>}
              </div>
              <Badge tone={statusLabels[v.status].tone}>{statusLabels[v.status].label}</Badge>
              {v.status === 'uploading' && !busy && (
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    resumeRef.current = v
                    fileRef.current?.click()
                  }}
                >
                  Davom ettirish
                </Button>
              )}
              {v.status === 'failed' && (
                <Button size="icon-sm" variant="ghost" aria-label="Qayta ishlash" onClick={() => retry.mutate(v.id)} disabled={retry.isPending}>
                  <RotateCcw aria-hidden="true" />
                </Button>
              )}
              {v.status !== 'processing' && (
                <Button
                  size="icon-sm"
                  variant="ghost"
                  aria-label="Videoni o'chirish"
                  disabled={busy}
                  onClick={() => {
                    const warn = v.lessons_count ? ` U ${v.lessons_count} ta darsdan olib tashlanadi.` : ''
                    if (window.confirm(`«${v.title}» videosini o'chirasizmi?${warn}`)) remove.mutate(v.id)
                  }}
                >
                  <Trash2 aria-hidden="true" />
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {(remove.error || retry.error) && <ErrorBox error={remove.error ?? retry.error} />}
    </Card>
  )
}

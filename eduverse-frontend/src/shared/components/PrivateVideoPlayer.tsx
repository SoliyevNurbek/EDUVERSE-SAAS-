import { useCallback, useEffect, useRef, useState } from 'react'
import type HlsType from 'hls.js'
import { RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { ApiError, api, apiUrl } from '@/lib/api'
import type { PlaybackSession, Video } from '@/lib/types'

/**
 * Shaxsiy (HLS, AES-128) video pleyeri.
 * Har ochilganda server qisqa muddatli ko'rish sessiyasini beradi; playlist, segment va kalit URL'lari shu token bilan.
 * hls.js alohida chunk bo'lib faqat kerak bo'lganda yuklanadi. iOS Safari — o'zining HLS'i.
 */
export function PrivateVideoPlayer({ lessonId, video, title, onProgress }: {
  lessonId: string
  video: Video
  title: string
  /** Har ~30 soniyada ko'rilgan eng katta pozitsiya (soniya). */
  onProgress?: (seconds: number) => void
}) {
  const ref = useRef<HTMLVideoElement>(null)
  const [error, setError] = useState<string | null>(null)
  const [attempt, setAttempt] = useState(0)
  const [poster, setPoster] = useState<string | null>(video.thumbnail_url)
  const resumeAt = useRef(0)

  const retry = useCallback(() => {
    resumeAt.current = ref.current?.currentTime ?? resumeAt.current
    setError(null)
    setAttempt((n) => n + 1)
  }, [])

  useEffect(() => {
    if (video.status !== 'ready') return
    const el = ref.current
    if (!el) return

    let hls: HlsType | null = null
    let cancelled = false

    ;(async () => {
      let session: PlaybackSession
      try {
        session = (await api<PlaybackSession>(`/lessons/${lessonId}/playback`, { method: 'POST' })).data
      } catch (e) {
        if (!cancelled) setError(e instanceof ApiError ? e.firstMessage : 'Videoni ochib bo\'lmadi.')
        return
      }
      if (cancelled) return
      if (session.poster) setPoster(session.poster)

      const src = apiUrl(session.path)
      const seek = () => {
        if (resumeAt.current > 0) el.currentTime = resumeAt.current
      }

      const { default: Hls } = await import('hls.js')
      if (cancelled) return

      if (Hls.isSupported()) {
        hls = new Hls({ enableWorker: true, lowLatencyMode: false, maxBufferLength: 30 })
        hls.on(Hls.Events.ERROR, (_e, data) => {
          if (!data.fatal) return
          // 403 — sessiya muddati tugagan yoki kirish huquqi olingan.
          const status = data.response?.code
          if (status === 403) setError("Ko'rish muddati tugadi yoki kirish huquqi yo'q.")
          else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) hls?.recoverMediaError()
          else setError("Video yuklanmadi. Internet aloqasini tekshiring.")
        })
        hls.once(Hls.Events.MANIFEST_PARSED, seek)
        hls.loadSource(src)
        hls.attachMedia(el)
      } else if (el.canPlayType('application/vnd.apple.mpegurl')) {
        el.src = src
        el.addEventListener('loadedmetadata', seek, { once: true })
      } else {
        setError("Brauzeringiz bu videoni qo'llab-quvvatlamaydi. Chrome, Edge, Firefox yoki Safari'ning yangi versiyasidan foydalaning.")
      }
    })()

    return () => {
      cancelled = true
      hls?.destroy()
      el.removeAttribute('src')
      el.load()
    }
  }, [lessonId, video.status, attempt])

  // Natijani har 30 soniyada (va to'xtatilganda) yuborish.
  useEffect(() => {
    const el = ref.current
    if (!el || !onProgress) return
    let maxSeen = 0
    let lastSent = 0
    const tick = () => {
      maxSeen = Math.max(maxSeen, Math.floor(el.currentTime))
      if (maxSeen - lastSent >= 30) {
        lastSent = maxSeen
        onProgress(maxSeen)
      }
    }
    const flush = () => {
      if (maxSeen > lastSent) {
        lastSent = maxSeen
        onProgress(maxSeen)
      }
    }
    el.addEventListener('timeupdate', tick)
    el.addEventListener('pause', flush)
    el.addEventListener('ended', flush)
    return () => {
      el.removeEventListener('timeupdate', tick)
      el.removeEventListener('pause', flush)
      el.removeEventListener('ended', flush)
    }
  }, [onProgress])

  if (video.status !== 'ready') {
    return (
      <div className="grid aspect-video place-items-center rounded-xl border border-border bg-muted text-sm text-muted-foreground">
        {video.status === 'failed' ? "Videoni qayta ishlab bo'lmadi." : 'Video tayyorlanmoqda… Birozdan keyin qayta oching.'}
      </div>
    )
  }

  return (
    <div className="relative overflow-hidden rounded-xl border border-border bg-black">
      <video
        ref={ref}
        className="aspect-video w-full"
        controls
        playsInline
        preload="metadata"
        poster={poster ?? undefined}
        controlsList="nodownload"
        onContextMenu={(e) => e.preventDefault()}
        aria-label={title}
      />
      {error && (
        <div className="absolute inset-0 grid place-items-center bg-black/75 p-4 text-center text-sm text-white">
          <div className="grid justify-items-center gap-3">
            <p>{error}</p>
            <Button size="sm" variant="secondary" onClick={retry}>
              <RefreshCw aria-hidden="true" /> Qayta urinish
            </Button>
          </div>
        </div>
      )}
    </div>
  )
}

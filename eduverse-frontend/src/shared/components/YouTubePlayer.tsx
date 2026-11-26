import type { Video } from '@/lib/types'

export function YouTubePlayer({ video, title }: { video: Video; title: string }) {
  if (!video.embed_url) return null

  return (
    <div className="overflow-hidden rounded-xl border border-border bg-black">
      <div className="relative aspect-video">
        <iframe
          className="absolute inset-0 size-full"
          src={`${video.embed_url}?rel=0&modestbranding=1`}
          title={title}
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
          referrerPolicy="strict-origin-when-cross-origin"
          allowFullScreen
        />
      </div>
    </div>
  )
}

export function VideoCredit({ video }: { video: Video }) {
  return (
    <p className="text-xs text-muted-foreground">
      Video manbasi:{' '}
      {video.author_url ? (
        <a className="underline underline-offset-2" href={video.author_url} target="_blank" rel="noreferrer">
          {video.author_name ?? 'YouTube kanali'}
        </a>
      ) : (
        video.author_name ?? 'YouTube'
      )}
      {video.watch_url && (
        <>
          {' · '}
          <a className="underline underline-offset-2" href={video.watch_url} target="_blank" rel="noreferrer">
            YouTube'da ochish
          </a>
        </>
      )}
    </p>
  )
}

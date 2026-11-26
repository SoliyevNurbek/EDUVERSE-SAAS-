import type { Video } from '@/lib/types'
import { PrivateVideoPlayer } from './PrivateVideoPlayer'
import { VideoCredit, YouTubePlayer } from './YouTubePlayer'

/** Dars videosi: YouTube (embed) yoki markazning shaxsiy videosi (HLS). */
export function LessonVideo({ lessonId, video, title, onProgress }: {
  lessonId: string
  video: Video
  title: string
  onProgress?: (seconds: number) => void
}) {
  if (video.provider === 'private') {
    return <PrivateVideoPlayer lessonId={lessonId} video={video} title={title} onProgress={onProgress} />
  }

  return (
    <>
      <YouTubePlayer video={video} title={title} />
      <VideoCredit video={video} />
    </>
  )
}

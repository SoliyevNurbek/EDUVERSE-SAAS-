import { useQuery } from '@tanstack/react-query'
import { api } from '@/lib/api'
import type { StudioVideo } from '@/lib/types'

export const videosKey = (tenant: string) => ['studio', tenant, 'videos']

/** Markaz videolari ro'yxati (qayta ishlanayotgan bo'lsa har 5 soniyada yangilanadi). */
export function useStudioVideos(tenant: string) {
  return useQuery({
    queryKey: videosKey(tenant),
    queryFn: async () => (await api<StudioVideo[]>(`/t/${tenant}/studio/videos`)).data,
    refetchInterval: (q) => (q.state.data?.some((v) => v.status === 'queued' || v.status === 'processing') ? 5000 : false),
  })
}

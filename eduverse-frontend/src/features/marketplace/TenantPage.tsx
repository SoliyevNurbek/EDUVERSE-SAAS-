import { useQuery } from '@tanstack/react-query'
import { useParams } from 'react-router'
import { api } from '@/lib/api'
import type { CourseSummary, TenantSummary } from '@/lib/types'
import { CourseCard } from '@/shared/components/CourseCard'
import { Empty, ErrorBox, Loading, PageHeader } from '@/shared/components/ui'

export function TenantPage() {
  const { slug = '' } = useParams()
  const tenant = useQuery({
    queryKey: ['tenant', slug],
    queryFn: async () => (await api<TenantSummary & { courses: CourseSummary[] }>(`/marketplace/tenants/${slug}`)).data,
  })

  if (tenant.isLoading) return <Loading />
  if (tenant.error) return <ErrorBox error={tenant.error} />
  const t = tenant.data
  if (!t) return null

  return (
    <div>
      <PageHeader
        eyebrow={t.type === 'center' ? "O'QUV MARKAZI" : "MUSTAQIL O'QITUVCHI"}
        title={t.name}
        description={
          <>
            {t.description}
            {(t.city || t.phone) && (
              <span className="mt-2 block">
                {t.city}
                {t.phone && ` · ${t.phone}`}
              </span>
            )}
            {t.telegram_url && (
              <a className="mt-1 block" href={t.telegram_url} target="_blank" rel="noreferrer">Telegram kanali</a>
            )}
          </>
        }
      />
      {t.courses.length === 0 ? (
        <Empty title="Hozircha nashr qilingan kurs yo'q" />
      ) : (
        <div className="workspace-grid">
          {t.courses.map((c) => <CourseCard key={c.id} course={c} />)}
        </div>
      )}
    </div>
  )
}

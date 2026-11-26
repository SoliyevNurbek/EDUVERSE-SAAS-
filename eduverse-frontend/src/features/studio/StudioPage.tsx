import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import { courseStatusLabels, formatPrice } from '@/lib/format'
import type { Category, CourseDetail, CourseSummary } from '@/lib/types'
import { TenantSelect } from '@/shared/components/TenantSelect'
import { Badge, Card, Empty, ErrorBox, Field, Input, Loading, PageHeader, Select } from '@/shared/components/ui'
import { useTenantPicker } from '@/shared/hooks/useTenantPicker'

export function StudioPage() {
  const { tenants, slug, setSlug } = useTenantPicker('teacher', 'center_admin')
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [title, setTitle] = useState('')
  const [price, setPrice] = useState('0')
  const [category, setCategory] = useState('')

  const courses = useQuery({
    queryKey: ['studio', slug, 'courses'],
    enabled: !!slug,
    queryFn: async () => (await api<CourseSummary[]>(`/t/${slug}/studio/courses`)).data,
  })
  const categories = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: async () => (await api<Category[]>('/marketplace/categories')).data,
  })

  const create = useMutation({
    mutationFn: () =>
      api<CourseDetail>(`/t/${slug}/studio/courses`, {
        method: 'POST',
        body: { title, price: price || '0', category: category || null },
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['studio', slug] })
      navigate(`/studiya/${slug}/${res.data.id}`)
    },
  })

  if (tenants.length === 0)
    return (
      <Empty title="Siz hech qaysi markazda o'qituvchi emassiz">
        Markaz administratori sizni o'qituvchi sifatida qo'shishi kerak.
      </Empty>
    )

  return (
    <div className="grid gap-6">
      <PageHeader
        eyebrow="O'QITUVCHI STUDIYASI"
        title="Kurslarim"
        description="Kurs yarating, bo'lim va darslarni qo'shing, YouTube havolalarini biriktiring va nashr qiling."
        action={<TenantSelect tenants={tenants} value={slug} onChange={setSlug} />}
      />

      <Card>
        <form
          className="grid items-end gap-3 md:grid-cols-[1fr_180px_200px_auto]"
          onSubmit={(e) => {
            e.preventDefault()
            create.mutate()
          }}
        >
          <Field label="Yangi kurs nomi">
            <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Masalan: Algebra asoslari" required minLength={3} />
          </Field>
          <Field label="Narx (so'm)">
            <Input type="number" min={0} step={1000} value={price} onChange={(e) => setPrice(e.target.value)} />
          </Field>
          <Field label="Kategoriya">
            <Select value={category} onChange={(e) => setCategory(e.target.value)}>
              <option value="">Tanlanmagan</option>
              {categories.data?.map((c) => <option key={c.id} value={c.slug}>{c.name}</option>)}
            </Select>
          </Field>
          <Button size="lg" type="submit" disabled={create.isPending}>
            <Plus aria-hidden="true" /> Yaratish
          </Button>
        </form>
        {create.error && <div className="mt-3"><ErrorBox error={create.error} /></div>}
      </Card>

      {courses.isLoading && <Loading />}
      {courses.error && <ErrorBox error={courses.error} />}
      {courses.data?.length === 0 && <Empty title="Hali kurs yo'q">Yuqoridagi forma orqali birinchi kursingizni yarating.</Empty>}

      <div className="workspace-grid">
        {courses.data?.map((c) => (
          <button key={c.id} type="button" className="text-left" onClick={() => navigate(`/studiya/${slug}/${c.id}`)}>
            <Card className="grid h-full gap-2 transition hover:shadow-md">
              <div className="flex items-center justify-between gap-2">
                <Badge tone={c.status === 'published' ? 'success' : c.status === 'draft' ? 'warning' : 'neutral'}>
                  {courseStatusLabels[c.status]}
                </Badge>
                <span className="text-xs text-muted-foreground">{formatPrice(c.price, c.currency)}</span>
              </div>
              <p className="font-semibold">{c.title}</p>
              <p className="text-xs text-muted-foreground">
                {c.lessons_count} dars · {c.students_count ?? 0} o'quvchi · {c.instructor?.name}
              </p>
            </Card>
          </button>
        ))}
      </div>
    </div>
  )
}

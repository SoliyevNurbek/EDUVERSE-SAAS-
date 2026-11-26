import { useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { Search } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import type { Category, CourseSummary } from '@/lib/types'
import { CourseCard } from '@/shared/components/CourseCard'
import { Empty, ErrorBox, Input, Loading, PageHeader, Select } from '@/shared/components/ui'

export function CoursesPage() {
  const [params, setParams] = useSearchParams()
  const [term, setTerm] = useState(params.get('q') ?? '')
  const filters = {
    q: params.get('q') ?? undefined,
    category: params.get('kategoriya') ?? undefined,
    price: params.get('narx') ?? undefined,
    level: params.get('daraja') ?? undefined,
  }

  const categories = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: async () => (await api<Category[]>('/marketplace/categories')).data,
  })

  const courses = useInfiniteQuery({
    queryKey: ['marketplace', 'courses', filters],
    initialPageParam: undefined as string | undefined,
    queryFn: ({ pageParam }) =>
      api<CourseSummary[]>('/marketplace/courses', { query: { ...filters, cursor: pageParam, per_page: '12' } }),
    getNextPageParam: (last) => (last.meta?.has_more ? (last.meta.next_cursor ?? undefined) : undefined),
  })

  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value) next.set(key, value)
    else next.delete(key)
    setParams(next, { replace: true })
  }

  const items = courses.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <div>
      <PageHeader eyebrow="KATALOG" title="Kurslar" description="O'zingizga mos kursni toping va bugunoq o'rganishni boshlang." />

      <form
        className="mb-6 grid gap-3 md:grid-cols-[1fr_200px_160px_160px]"
        onSubmit={(e) => {
          e.preventDefault()
          update('q', term.trim())
        }}
      >
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-3 size-4 text-muted-foreground" aria-hidden="true" />
          <Input
            className="pl-9"
            placeholder="Kurs nomi bo'yicha qidirish…"
            value={term}
            onChange={(e) => setTerm(e.target.value)}
            aria-label="Qidirish"
          />
        </div>
        <Select aria-label="Kategoriya" value={filters.category ?? ''} onChange={(e) => update('kategoriya', e.target.value)}>
          <option value="">Barcha kategoriyalar</option>
          {categories.data?.map((c) => <option key={c.id} value={c.slug}>{c.name}</option>)}
        </Select>
        <Select aria-label="Narx" value={filters.price ?? ''} onChange={(e) => update('narx', e.target.value)}>
          <option value="">Har qanday narx</option>
          <option value="free">Bepul</option>
          <option value="paid">Pullik</option>
        </Select>
        <Select aria-label="Daraja" value={filters.level ?? ''} onChange={(e) => update('daraja', e.target.value)}>
          <option value="">Barcha darajalar</option>
          <option value="beginner">Boshlang'ich</option>
          <option value="intermediate">O'rta</option>
          <option value="advanced">Yuqori</option>
        </Select>
      </form>

      {courses.isLoading && <Loading />}
      {courses.error && <ErrorBox error={courses.error} />}
      {!courses.isLoading && items.length === 0 && !courses.error && (
        <Empty title="Kurs topilmadi">Qidiruv shartlarini o'zgartirib ko'ring.</Empty>
      )}

      <div className="workspace-grid">
        {items.map((c) => <CourseCard key={c.id} course={c} />)}
      </div>

      {courses.hasNextPage && (
        <div className="mt-6 text-center">
          <Button variant="outline" onClick={() => courses.fetchNextPage()} disabled={courses.isFetchingNextPage}>
            {courses.isFetchingNextPage ? 'Yuklanmoqda…' : "Yana ko'rsatish"}
          </Button>
        </div>
      )}
    </div>
  )
}

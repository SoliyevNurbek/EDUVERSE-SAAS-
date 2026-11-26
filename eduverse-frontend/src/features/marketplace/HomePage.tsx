import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Building2, GraduationCap, PlayCircle, ShieldCheck } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { api } from '@/lib/api'
import type { Category, CourseSummary, TenantSummary } from '@/lib/types'
import { CourseCard } from '@/shared/components/CourseCard'
import { Card, ErrorBox, Loading } from '@/shared/components/ui'

export function HomePage() {
  const courses = useQuery({
    queryKey: ['marketplace', 'courses', 'latest'],
    queryFn: async () => (await api<CourseSummary[]>('/marketplace/courses', { query: { per_page: '6' } })).data,
  })
  const categories = useQuery({
    queryKey: ['marketplace', 'categories'],
    queryFn: async () => (await api<Category[]>('/marketplace/categories')).data,
  })
  const tenants = useQuery({
    queryKey: ['marketplace', 'tenants'],
    queryFn: async () => (await api<TenantSummary[]>('/marketplace/tenants')).data,
  })

  return (
    <div className="dashboard-page">
      <section className="foundation-panel">
        <div className="foundation-content">
          <span className="foundation-label">
            <span className="status-dot" aria-hidden="true" />
            O'ZBEKISTON TA'LIM PLATFORMASI
          </span>
          <h2>Bilim olishning <em>nafis</em> va qulay yo'li.</h2>
          <p>
            EDUVERSE o'quv markazlari, mustaqil o'qituvchilar, o'quvchilar va ota-onalarni bitta
            platformada birlashtiradi. Video darslarni ko'ring, natijangizni kuzating, ota-onangiz esa
            Telegram orqali xabardor bo'lsin.
          </p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Button asChild size="lg" className="btn-gold">
              <Link to="/kurslar">
                Kurslarni ko'rish <ArrowRight aria-hidden="true" />
              </Link>
            </Button>
            <Button asChild size="lg" variant="outline" className="btn-ghost-light">
              <Link to="/kirish?rejim=royxat">Ro'yxatdan o'tish</Link>
            </Button>
          </div>
          <div className="hero-stats">
            <div><strong>{tenants.data?.length ?? '—'}</strong><span>o'quv markazi</span></div>
            <div><strong>{categories.data?.reduce((n, c) => n + (c.courses_count ?? 0), 0) ?? '—'}</strong><span>kurs</span></div>
            <div><strong>24/7</strong><span>video darslar</span></div>
          </div>
        </div>
        <div className="foundation-mark" aria-hidden="true">E</div>
      </section>

      <section className="stack-grid">
        {[
          { icon: PlayCircle, title: 'Video darslar', text: "YouTube'dagi sifatli o'zbekcha darslar tartibli kurslarga jamlangan." },
          { icon: GraduationCap, title: 'Natijani kuzatish', text: "Har bir tugatilgan dars saqlanadi, kurs foizi avtomatik hisoblanadi." },
          { icon: ShieldCheck, title: 'Ota-ona nazorati', text: "Ota-ona farzandi roziligi bilan bog'lanadi va natijalarni ko'radi." },
        ].map(({ icon: Icon, title, text }) => (
          <article className="stack-card" key={title}>
            <span className="workspace-icon"><Icon aria-hidden="true" size={20} strokeWidth={1.6} /></span>
            <h3>{title}</h3>
            <p>{text}</p>
          </article>
        ))}
      </section>

      <section className="workspace-section">
        <div className="section-heading">
          <div>
            <p className="eyebrow">YO'NALISHLAR</p>
            <h2>Kategoriyalar</h2>
          </div>
        </div>
        {categories.isLoading && <Loading />}
        <div className="flex flex-wrap gap-2">
          {categories.data?.map((c) => (
            <Link
              key={c.id}
              to={`/kurslar?kategoriya=${c.slug}`}
              className="chip-link"
            >
              {c.name} <span className="text-muted-foreground">· {c.courses_count ?? 0}</span>
            </Link>
          ))}
        </div>
      </section>

      <section className="workspace-section">
        <div className="section-heading">
          <div>
            <p className="eyebrow">YANGI KURSLAR</p>
            <h2>So'nggi qo'shilgan kurslar</h2>
          </div>
          <Link className="auth-link text-sm" to="/kurslar">Barchasi →</Link>
        </div>
        {courses.isLoading && <Loading />}
        {courses.error && <ErrorBox error={courses.error} />}
        <div className="workspace-grid">
          {courses.data?.map((c) => <CourseCard key={c.id} course={c} />)}
        </div>
      </section>

      <section className="workspace-section">
        <div className="section-heading">
          <div>
            <p className="eyebrow">HAMKORLAR</p>
            <h2>O'quv markazlari va o'qituvchilar</h2>
          </div>
        </div>
        <div className="workspace-grid">
          {tenants.data?.map((t) => (
            <Link key={t.id} to={`/markazlar/${t.slug}`} className="no-underline">
              <Card className="h-full transition duration-300 hover:-translate-y-1 hover:border-gold/50 hover:shadow-[var(--shadow-lift)]">
                <div className="flex items-center gap-3">
                  <span className="workspace-icon"><Building2 aria-hidden="true" size={18} /></span>
                  <div>
                    <p className="font-display text-lg text-foreground">{t.name}</p>
                    <p className="text-xs text-muted-foreground">
                      {t.type === 'center' ? "O'quv markazi" : "Mustaqil o'qituvchi"}
                      {t.city ? ` · ${t.city}` : ''} · {t.courses_count ?? 0} kurs
                    </p>
                  </div>
                </div>
                {t.description && <p className="mt-3 text-sm text-muted-foreground">{t.description}</p>}
              </Card>
            </Link>
          ))}
        </div>
      </section>
    </div>
  )
}

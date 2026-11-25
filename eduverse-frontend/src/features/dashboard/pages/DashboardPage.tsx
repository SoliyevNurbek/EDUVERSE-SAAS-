import {
  ArrowUpRight,
  BookOpen,
  Building2,
  GraduationCap,
  HeartHandshake,
  Store,
} from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'

const workspaces = [
  {
    title: 'Marketplace',
    description: 'Discover courses and education centers.',
    to: '/marketplace',
    icon: Store,
    number: '01',
  },
  {
    title: 'Student learning',
    description: 'Courses, lessons, progress, and assessments.',
    to: '/student',
    icon: BookOpen,
    number: '02',
  },
  {
    title: 'Teacher studio',
    description: 'Course creation and instructor workspace.',
    to: '/teacher',
    icon: GraduationCap,
    number: '03',
  },
  {
    title: 'Parent portal',
    description: 'A future home for family learning updates.',
    to: '/parent',
    icon: HeartHandshake,
    number: '04',
  },
  {
    title: 'Center administration',
    description: 'Tenant operations and education center tools.',
    to: '/center-admin',
    icon: Building2,
    number: '05',
  },
]

export function DashboardPage() {
  return (
    <div className="dashboard-page">
      <section className="page-heading">
        <div>
          <p className="eyebrow">PROJECT OVERVIEW</p>
          <h1>Build a better way to learn.</h1>
          <p className="page-intro">
            EDUVERSE brings education centers, independent teachers, students,
            and families into one platform.
          </p>
        </div>
        <Button asChild variant="outline" className="heading-action">
          <Link to="/marketplace">
            Explore workspaces
            <ArrowUpRight aria-hidden="true" />
          </Link>
        </Button>
      </section>

      <section className="foundation-panel" aria-labelledby="foundation-title">
        <div className="foundation-content">
          <span className="foundation-label">
            <span className="status-dot" aria-hidden="true" />
            FOUNDATION IN PROGRESS
          </span>
          <h2 id="foundation-title">The project scaffold is ready.</h2>
          <p>
            Frontend and backend are now separate local projects. Product
            modules, tenant rules, and database migrations remain staged behind
            the architecture and API decisions.
          </p>
        </div>
        <div className="foundation-mark" aria-hidden="true">
          E
        </div>
      </section>

      <section className="stack-section" aria-labelledby="stack-title">
        <div className="section-heading">
          <div>
            <p className="eyebrow">APPLICATION FOUNDATION</p>
            <h2 id="stack-title">Two apps. One contract.</h2>
          </div>
        </div>
        <div className="stack-grid">
          <article className="stack-card">
            <span className="stack-index">01 / FRONTEND</span>
            <h3>React application</h3>
            <p>React, TypeScript, Vite, Tailwind, and shadcn/ui.</p>
            <span className="stack-state">Scaffolded</span>
          </article>
          <article className="stack-card">
            <span className="stack-index">02 / BACKEND</span>
            <h3>Laravel API</h3>
            <p>Laravel 13 modular monolith foundation on PHP 8.3.</p>
            <span className="stack-state">Scaffolded</span>
          </article>
          <article className="stack-card">
            <span className="stack-index">03 / INTEGRATION</span>
            <h3>Versioned API</h3>
            <p>Frontend integration will follow the approved /api/v1 contract.</p>
            <span className="stack-state is-pending">Not connected</span>
          </article>
        </div>
      </section>

      <section className="workspace-section" aria-labelledby="workspaces-title">
        <div className="section-heading">
          <div>
            <p className="eyebrow">PRODUCT AREAS</p>
            <h2 id="workspaces-title">Designed around every learner.</h2>
          </div>
          <span className="section-caption">Scaffold routes only</span>
        </div>
        <div className="workspace-grid">
          {workspaces.map(({ title, description, to, icon: Icon, number }) => (
            <Link className="workspace-card" key={to} to={to}>
              <div className="workspace-card-top">
                <span className="workspace-icon">
                  <Icon aria-hidden="true" size={20} strokeWidth={1.8} />
                </span>
                <span className="workspace-number">{number}</span>
              </div>
              <h3>{title}</h3>
              <p>{description}</p>
              <span className="workspace-link">
                Open workspace <ArrowUpRight aria-hidden="true" size={15} />
              </span>
            </Link>
          ))}
        </div>
      </section>
    </div>
  )
}

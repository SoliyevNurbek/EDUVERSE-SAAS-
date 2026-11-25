import {
  BookOpen,
  Building2,
  GraduationCap,
  LayoutDashboard,
  Store,
  UsersRound,
  Workflow,
  type LucideIcon,
} from 'lucide-react'
import { NavLink, Outlet } from 'react-router'

const navigationItems: {
  label: string
  to: string
  icon: LucideIcon
  end?: boolean
}[] = [
  { label: 'Overview', to: '/', icon: LayoutDashboard, end: true },
  { label: 'Marketplace', to: '/marketplace', icon: Store },
  { label: 'Student', to: '/student', icon: BookOpen },
  { label: 'Teacher studio', to: '/teacher', icon: GraduationCap },
  { label: 'Parent portal', to: '/parent', icon: UsersRound },
  { label: 'Center admin', to: '/center-admin', icon: Building2 },
  { label: 'Platform admin', to: '/platform-admin', icon: Workflow },
]

export function AppShell() {
  return (
    <div className="app-shell">
      <aside className="app-sidebar">
        <NavLink className="brand" to="/" aria-label="EDUVERSE home">
          <span className="brand-mark">E</span>
          <span className="brand-name">EDUVERSE</span>
        </NavLink>

        <p className="navigation-label">WORKSPACE</p>
        <nav className="primary-navigation" aria-label="Main navigation">
          {navigationItems.map(({ label, to, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              className={({ isActive }) =>
                isActive ? 'navigation-link is-active' : 'navigation-link'
              }
            >
              <Icon aria-hidden="true" size={18} strokeWidth={1.8} />
              <span>{label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="sidebar-note">
          <span className="status-dot" aria-hidden="true" />
          <span>Project scaffold</span>
        </div>
      </aside>

      <div className="app-main">
        <header className="topbar">
          <span className="topbar-caption">EDUCATION MARKETPLACE SAAS</span>
          <span className="environment-badge">Local development</span>
        </header>
        <main className="page-content">
          <Outlet />
        </main>
      </div>
    </div>
  )
}

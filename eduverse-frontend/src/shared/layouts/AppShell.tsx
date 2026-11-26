import {
  BookOpen,
  Building2,
  CalendarDays,
  GraduationCap,
  Home,
  LayoutDashboard,
  LogIn,
  LogOut,
  Store,
  UsersRound,
  Workflow,
  type LucideIcon,
} from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { useAuth } from '@/features/auth/AuthContext'
import { NotificationBell } from '@/features/notifications/NotificationBell'

interface NavItem {
  label: string
  to: string
  icon: LucideIcon
  end?: boolean
}

export function AppShell() {
  const { user, signOut, tenantsWithRole } = useAuth()
  const navigate = useNavigate()

  const items: NavItem[] = [
    { label: 'Bosh sahifa', to: '/', icon: Home, end: true },
    { label: 'Kurslar', to: '/kurslar', icon: Store },
  ]

  if (user) {
    items.push({ label: 'Mening kabinetim', to: '/kabinet', icon: LayoutDashboard })
    items.push({ label: 'Ota-ona portali', to: '/ota-ona', icon: UsersRound })
    if (tenantsWithRole('teacher', 'center_admin').length > 0)
      items.push({ label: "O'qituvchi studiyasi", to: '/studiya', icon: GraduationCap })
    if (tenantsWithRole('teacher', 'center_admin').length > 0)
      items.push({ label: 'Jadval va davomat', to: '/jadval', icon: CalendarDays })
    if (tenantsWithRole('center_admin').length > 0)
      items.push({ label: 'Markaz boshqaruvi', to: '/markaz', icon: Building2 })
    if (user.is_platform_admin) items.push({ label: 'Platforma', to: '/platforma', icon: Workflow })
  }

  return (
    <div className="app-shell">
      <aside className="app-sidebar">
        <NavLink className="brand" to="/" aria-label="EDUVERSE bosh sahifa">
          <span className="brand-mark">E</span>
          <span className="brand-name">EDUVERSE</span>
        </NavLink>

        <p className="navigation-label">MENYU</p>
        <nav className="primary-navigation" aria-label="Asosiy menyu">
          {items.map(({ label, to, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              className={({ isActive }) => (isActive ? 'navigation-link is-active' : 'navigation-link')}
            >
              <Icon aria-hidden="true" size={18} strokeWidth={1.8} />
              <span>{label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="sidebar-note">
          <BookOpen aria-hidden="true" size={14} />
          <span>Bilim — kelajak poydevori</span>
        </div>
      </aside>

      <div className="app-main">
        <header className="topbar">
          <span className="topbar-caption">TA'LIM MARKETPLEYSI</span>
          {user ? (
            <div className="user-chip text-sm">
              <NotificationBell />
              <span className="avatar" aria-hidden="true">
                {user.avatar_url ? <img src={user.avatar_url} alt="" referrerPolicy="no-referrer" /> : user.name.slice(0, 1).toUpperCase()}
              </span>
              <span className="hidden leading-tight sm:block">
                <span className="block font-medium text-foreground">{user.name}</span>
                <span className="block text-xs text-muted-foreground">{user.email}</span>
              </span>
              <button
                type="button"
                className="environment-badge flex items-center gap-1.5"
                onClick={async () => {
                  await signOut()
                  navigate('/')
                }}
              >
                <LogOut size={13} aria-hidden="true" /> Chiqish
              </button>
            </div>
          ) : (
            <NavLink to="/kirish" className="environment-badge flex items-center gap-1.5 no-underline">
              <LogIn size={13} aria-hidden="true" /> Kirish
            </NavLink>
          )}
        </header>
        <main className="page-content">
          <Outlet />
        </main>
      </div>
    </div>
  )
}

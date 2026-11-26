import { useState } from 'react'
import { useAuth } from '@/features/auth/AuthContext'
import type { Role } from '@/lib/types'

/** Foydalanuvchi berilgan rolga ega bo'lgan markazlar va tanlangan markaz slugi. */
export function useTenantPicker(...roles: Role[]) {
  const { tenantsWithRole } = useAuth()
  const tenants = tenantsWithRole(...roles)
  const [picked, setSlug] = useState('')
  const slug = tenants.some((m) => m.tenant.slug === picked) ? picked : (tenants[0]?.tenant.slug ?? '')

  return { tenants, slug, setSlug }
}

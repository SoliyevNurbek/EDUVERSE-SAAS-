import type { Membership } from '@/lib/types'
import { Select } from './ui'

export function TenantSelect({ tenants, value, onChange }: {
  tenants: Membership[]
  value: string
  onChange: (slug: string) => void
}) {
  if (tenants.length <= 1) return null

  return (
    <Select aria-label="Markazni tanlash" className="w-64" value={value} onChange={(e) => onChange(e.target.value)}>
      {tenants.map((m) => (
        <option key={m.tenant.slug} value={m.tenant.slug}>{m.tenant.name}</option>
      ))}
    </Select>
  )
}

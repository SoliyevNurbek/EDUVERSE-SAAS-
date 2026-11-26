import type { CourseLevel, Role } from './types'

export function formatPrice(price: string, currency = 'UZS'): string {
  const amount = Number(price)
  if (!amount) return 'Bepul'
  const formatted = new Intl.NumberFormat('uz-UZ', { maximumFractionDigits: 0 })
    .format(amount)
    .replace(/,/g, ' ')
  return currency === 'UZS' ? `${formatted} so'm` : `${formatted} ${currency}`
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return '—'
  const d = new Date(iso)
  const months = [
    'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun',
    'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr',
  ]
  const time = d.toLocaleTimeString('uz-UZ', { hour: '2-digit', minute: '2-digit', hour12: false })
  return `${d.getDate()}-${months[d.getMonth()]} ${d.getFullYear()}, ${time}`
}

export const levelLabels: Record<CourseLevel, string> = {
  beginner: "Boshlang'ich",
  intermediate: "O'rta",
  advanced: 'Yuqori',
}

export const roleLabels: Record<Role, string> = {
  center_admin: 'Markaz administratori',
  teacher: "O'qituvchi",
  student: "O'quvchi",
}

export const courseStatusLabels: Record<string, string> = {
  draft: 'Qoralama',
  published: 'Nashr qilingan',
  archived: 'Arxivlangan',
}

export const paymentStatusLabels: Record<string, string> = {
  pending: 'Tekshirilmoqda',
  paid: "To'langan",
  rejected: 'Rad etilgan',
  cancelled: 'Bekor qilingan',
}

export function formatFileSize(bytes: number | null | undefined): string {
  if (!bytes) return ''
  return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

export const tenantStatusLabels: Record<string, string> = {
  active: 'Faol',
  pending: 'Kutilmoqda',
  suspended: "To'xtatilgan",
}

export const relationshipLabels: Record<string, string> = {
  ota: 'Ota',
  ona: 'Ona',
  vasiy: 'Vasiy',
}

export function formatDuration(seconds: number | null): string | null {
  if (!seconds) return null
  const m = Math.round(seconds / 60)
  return `${m} daqiqa`
}

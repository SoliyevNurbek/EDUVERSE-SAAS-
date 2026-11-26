import type { CourseLevel, Role } from './types'

/** Kurs narxi: 0 bo'lsa «Bepul». */
export function formatPrice(price: string, currency = 'UZS'): string {
  return Number(price) ? formatMoney(price, currency) : 'Bepul'
}

/** Pul summasi (tushum, to'lov): 0 ham «0 so'm» bo'lib ko'rinadi. */
export function formatMoney(value: string | number, currency = 'UZS'): string {
  const amount = Number(value) || 0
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

export const weekdayShort = ['', 'Du', 'Se', 'Chor', 'Pay', 'Ju', 'Sha', 'Yak']
export const weekdayLong = ['', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba', 'Yakshanba']

export const attendanceLabels: Record<string, string> = {
  present: 'Keldi',
  late: 'Kechikdi',
  absent: 'Kelmadi',
  excused: 'Sababli',
}

export const attendanceTones: Record<string, 'success' | 'warning' | 'danger' | 'info'> = {
  present: 'success',
  late: 'warning',
  absent: 'danger',
  excused: 'info',
}

export function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('uz-UZ', { hour: '2-digit', minute: '2-digit', hour12: false })
}

/** "Chorshanba, 2-dekabr" */
export function formatDay(iso: string): string {
  const d = new Date(iso)
  const months = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr']
  return `${weekdayLong[((d.getDay() + 6) % 7) + 1]}, ${d.getDate()}-${months[d.getMonth()]}`
}

/** Mahalliy sana "YYYY-MM-DD" (input type=date uchun). */
export function localDate(d: Date = new Date()): string {
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}

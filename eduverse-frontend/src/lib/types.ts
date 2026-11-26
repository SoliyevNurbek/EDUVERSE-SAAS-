export type Role = 'center_admin' | 'teacher' | 'student'

export interface TenantSummary {
  id: string
  slug: string
  name: string
  type: 'center' | 'independent'
  city: string | null
  status?: string
  description?: string | null
  phone?: string | null
  telegram_url?: string | null
  website_url?: string | null
  payment_instructions?: string | null
  courses_count?: number
}

export interface UserSummary {
  id: string
  name: string
  phone?: string
}

export interface Membership {
  tenant: TenantSummary
  roles: Role[]
}

export interface Me extends UserSummary {
  phone: string
  is_platform_admin: boolean
  memberships: Membership[]
  telegram: { linked: boolean; username: string | null }
}

export interface Category {
  id: string
  slug: string
  name: string
  icon: string | null
  courses_count?: number
}

export interface Video {
  id: string
  provider: 'youtube'
  youtube_id: string | null
  watch_url: string | null
  embed_url: string | null
  title: string | null
  author_name: string | null
  author_url: string | null
  thumbnail_url: string | null
}

export interface LessonOutline {
  id: string
  title: string
  position: number
  duration_seconds: number | null
  is_preview: boolean
  has_video: boolean
  video: Video | null
}

export interface Section {
  id: string
  title: string
  position: number
  lessons: LessonOutline[]
}

export type CourseLevel = 'beginner' | 'intermediate' | 'advanced'

export interface CourseSummary {
  id: string
  title: string
  slug: string
  summary: string | null
  thumbnail_url: string | null
  price: string
  currency: string
  is_free: boolean
  level: CourseLevel
  language: string
  status: 'draft' | 'published' | 'archived'
  lessons_count: number
  students_count: number | null
  published_at: string | null
  tenant: TenantSummary | null
  instructor: UserSummary | null
  category: Category | null
}

export interface Enrollment {
  id: string
  status: 'active' | 'pending_payment' | 'cancelled'
  progress_percent: number
  enrolled_at: string | null
  completed_at: string | null
}

export interface CourseDetail extends CourseSummary {
  description: string | null
  sections: Section[]
  enrollment?: Enrollment | null
  completed_lesson_ids?: string[]
  pending_payment?: Payment | null
}

export interface Lesson extends LessonOutline {
  content: string | null
  section: { id: string; title: string }
  course: { id: string; title: string }
  progress: { watched_seconds: number; completed: boolean }
}

export interface Payment {
  id: string
  provider: 'manual' | 'click' | 'payme'
  amount: string
  currency: string
  status: 'pending' | 'paid' | 'rejected' | 'cancelled'
  payer_note: string | null
  review_note: string | null
  paid_at: string | null
  created_at: string | null
  course: { id: string; title: string } | null
  payer: UserSummary | null
  receipt: { name: string; mime: string; size: number; uploaded_at: string | null } | null
  payment_instructions?: string | null
}

export interface PaymentMethod {
  key: 'manual' | 'click' | 'payme'
  label: string
}

export interface ChildSummary {
  active_courses: number
  completed_courses: number
  average_progress: number
}

export interface ParentLink {
  id: string
  status: 'pending' | 'active' | 'rejected'
  relationship: string
  child: UserSummary
  summary: ChildSummary | null
}

export interface IncomingParentRequest {
  id: string
  status: 'pending' | 'active' | 'rejected'
  relationship: string
  parent: UserSummary
}

export interface Member extends UserSummary {
  roles: Role[]
}

export interface ApiEnvelope<T> {
  data: T
  message?: string
  meta?: { next_cursor: string | null; has_more: boolean }
}

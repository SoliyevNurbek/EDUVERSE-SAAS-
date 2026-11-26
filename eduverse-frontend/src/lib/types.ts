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
  email?: string | null
  phone?: string | null
  avatar_url?: string
}

export interface Membership {
  tenant: TenantSummary
  roles: Role[]
}

export interface Me extends UserSummary {
  email: string | null
  phone: string | null
  has_password: boolean
  google_linked: boolean
  passkeys_count: number
  is_platform_admin: boolean
  memberships: Membership[]
  telegram: { linked: boolean; username: string | null }
}

export interface PasskeyItem {
  id: string
  name: string
  synced: boolean
  created_at: string | null
  last_used_at: string | null
}

export interface Category {
  id: string
  slug: string
  name: string
  icon: string | null
  courses_count?: number
}

export type VideoStatus = 'uploading' | 'queued' | 'processing' | 'ready' | 'failed'

export interface Video {
  id: string
  provider: 'youtube' | 'private'
  status: VideoStatus
  duration_seconds: number | null
  youtube_id: string | null
  watch_url: string | null
  embed_url: string | null
  title: string | null
  author_name: string | null
  author_url: string | null
  thumbnail_url: string | null
}

/** Studiyadagi yuklangan (shaxsiy) video. */
export interface StudioVideo {
  id: string
  title: string
  original_name: string | null
  status: VideoStatus
  error: string | null
  size: number | null
  duration_seconds: number | null
  height: number | null
  renditions: string[]
  thumbnail_url: string | null
  lessons_count: number | null
  created_at: string | null
  processed_at: string | null
}

export interface VideoUploadState {
  video: StudioVideo
  chunk_size: number
  total_chunks: number
  uploaded_chunks: number[]
}

export interface PlaybackSession {
  path: string
  expires_at: string
  poster: string | null
  duration_seconds: number | null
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
  meta?: { next_cursor?: string | null; has_more?: boolean; unread?: number }
}

export type AssignmentType = 'homework' | 'quiz'

export interface QuizQuestion {
  position: number
  prompt: string
  options: string[]
  points: number
  /** Faqat o'qituvchiga yoki o'quvchi testni topshirgandan keyin keladi. */
  correct_option?: number
}

export interface Submission {
  id: string
  status: 'submitted' | 'graded'
  answer_text: string | null
  answers: (number | null)[] | null
  score: number | null
  feedback: string | null
  is_late: boolean
  submitted_at: string | null
  graded_at: string | null
}

export interface Assignment {
  id: string
  type: AssignmentType
  title: string
  description: string | null
  due_at: string | null
  is_overdue: boolean
  max_score: number
  status: 'draft' | 'published'
  published_at: string | null
  created_at: string | null
  schedule?: { id: string; title: string }
  tenant?: TenantSummary
  submissions_count?: number
  questions?: QuizQuestion[]
  submission?: Submission | null
}

export interface AssignmentDetail extends Assignment {
  roster: { student: { id: string; name: string }; submission: Submission | null }[]
}

export interface AppNotification {
  id: string
  body: string
  tenant: TenantSummary | null
  channels: ('telegram' | 'email')[]
  read: boolean
  created_at: string
}

export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused'

export interface AttendanceMark {
  status: AttendanceStatus
  note: string | null
  marked_at: string | null
}

export interface ScheduleSession {
  id: string
  starts_at: string
  ends_at: string
  location: string | null
  topic: string | null
  status: 'scheduled' | 'cancelled'
  is_manual: boolean
  attendance_taken_at: string | null
  attendance_count?: number
  my_attendance?: AttendanceMark | null
  schedule?: {
    id: string
    title: string
    tenant: TenantSummary | null
    teacher: UserSummary | null
    course: { id: string; title: string } | null
  }
}

export interface Schedule {
  id: string
  title: string
  location: string | null
  timezone: string
  weekdays: number[]
  start_time: string
  end_time: string
  starts_on: string
  ends_on: string | null
  status: 'active' | 'archived'
  course: { id: string; title: string } | null
  teacher: UserSummary | null
  students_count: number | null
  next_session?: ScheduleSession | null
}

export interface ScheduleDetail extends Schedule {
  students: UserSummary[]
  upcoming_sessions: ScheduleSession[]
}

export interface AttendanceStats {
  present: number
  late: number
  absent: number
  excused: number
  total: number
  attendance_rate: number | null
}

export interface SessionAttendance {
  session: ScheduleSession
  schedule: Schedule
  students: (UserSummary & { attendance: AttendanceMark | null })[]
}

export interface AttendanceReport {
  sessions: ScheduleSession[]
  students: (UserSummary & { marks: Record<string, AttendanceStatus>; stats: AttendanceStats })[]
}

export type AttendanceSummary = { schedule: { id: string; title: string; tenant: string | null } } & AttendanceStats

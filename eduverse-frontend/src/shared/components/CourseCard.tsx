import { BookOpen, Users } from 'lucide-react'
import { Link } from 'react-router'
import { formatPrice, levelLabels } from '@/lib/format'
import type { CourseSummary } from '@/lib/types'
import { Badge } from './ui'

export function CourseCard({ course, to }: { course: CourseSummary; to?: string }) {
  return (
    <Link
      to={to ?? `/kurslar/${course.id}`}
      className="group flex flex-col overflow-hidden rounded-xl border border-border bg-card no-underline transition hover:-translate-y-0.5 hover:shadow-lg"
    >
      <div className="relative aspect-video bg-muted">
        {course.thumbnail_url ? (
          <img src={course.thumbnail_url} alt="" loading="lazy" className="size-full object-cover" />
        ) : (
          <div className="grid size-full place-items-center text-muted-foreground">
            <BookOpen aria-hidden="true" />
          </div>
        )}
        <span className="absolute left-3 top-3">
          <Badge tone={course.is_free ? 'success' : 'info'}>{formatPrice(course.price, course.currency)}</Badge>
        </span>
      </div>
      <div className="flex flex-1 flex-col gap-2 p-4">
        <div className="flex flex-wrap gap-1.5">
          {course.category && <Badge>{course.category.name}</Badge>}
          <Badge>{levelLabels[course.level]}</Badge>
        </div>
        <h3 className="text-base font-semibold leading-snug text-foreground">{course.title}</h3>
        {course.summary && <p className="line-clamp-2 text-sm text-muted-foreground">{course.summary}</p>}
        <div className="mt-auto flex items-center justify-between pt-2 text-xs text-muted-foreground">
          <span>{course.tenant?.name}</span>
          <span className="flex items-center gap-3">
            <span className="flex items-center gap-1">
              <BookOpen className="size-3.5" aria-hidden="true" /> {course.lessons_count} dars
            </span>
            {course.students_count !== null && (
              <span className="flex items-center gap-1">
                <Users className="size-3.5" aria-hidden="true" /> {course.students_count}
              </span>
            )}
          </span>
        </div>
      </div>
    </Link>
  )
}

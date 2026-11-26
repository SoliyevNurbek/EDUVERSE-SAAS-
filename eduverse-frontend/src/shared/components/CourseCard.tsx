import { BookOpen, Users } from 'lucide-react'
import { Link } from 'react-router'
import { formatPrice, levelLabels } from '@/lib/format'
import type { CourseSummary } from '@/lib/types'
import { Badge } from './ui'

export function CourseCard({ course, to }: { course: CourseSummary; to?: string }) {
  return (
    <Link
      to={to ?? `/kurslar/${course.id}`}
      className="course-card group"
    >
      <div className="cover">
        {course.thumbnail_url ? (
          <img src={course.thumbnail_url} alt="" loading="lazy" />
        ) : (
          <div className="grid size-full place-items-center font-display text-5xl italic text-gold/60">
            {course.title.slice(0, 1)}
          </div>
        )}
        <span className={course.is_free ? 'price-tag is-free' : 'price-tag'}>{formatPrice(course.price, course.currency)}</span>
      </div>
      <div className="flex flex-1 flex-col gap-2.5 p-5">
        <div className="flex flex-wrap gap-1.5">
          {course.category && <Badge>{course.category.name}</Badge>}
          <Badge>{levelLabels[course.level]}</Badge>
        </div>
        <h3 className="mt-1">{course.title}</h3>
        {course.summary && <p className="line-clamp-2 text-sm text-muted-foreground">{course.summary}</p>}
        <div className="mt-auto flex items-center justify-between border-t border-border pt-3.5 text-xs text-muted-foreground">
          <span className="font-medium text-foreground/80">{course.tenant?.name}</span>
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

import type { ReactNode } from 'react'
import { Route, Routes } from 'react-router'
import { LoginPage } from '@/features/auth/LoginPage'
import { RequireAuth } from '@/features/auth/RequireAuth'
import { CenterAdminPage } from '@/features/center-admin/CenterAdminPage'
import { LessonPage } from '@/features/learning/LessonPage'
import { CourseDetailPage } from '@/features/marketplace/CourseDetailPage'
import { CoursesPage } from '@/features/marketplace/CoursesPage'
import { HomePage } from '@/features/marketplace/HomePage'
import { TenantPage } from '@/features/marketplace/TenantPage'
import { ParentPage } from '@/features/parent/ParentPage'
import { SchedulePage } from '@/features/schedule/SchedulePage'
import { PlatformAdminPage } from '@/features/platform-admin/PlatformAdminPage'
import { CourseEditorPage } from '@/features/studio/CourseEditorPage'
import { StudioPage } from '@/features/studio/StudioPage'
import { StudentPage } from '@/features/student/StudentPage'
import { NotFoundPage } from '@/shared/components/NotFoundPage'
import { AppShell } from '@/shared/layouts/AppShell'

const guarded = (element: ReactNode) => <RequireAuth>{element}</RequireAuth>

export function AppRoutes() {
  return (
    <Routes>
      <Route element={<AppShell />}>
        <Route index element={<HomePage />} />
        <Route path="kurslar" element={<CoursesPage />} />
        <Route path="kurslar/:courseId" element={<CourseDetailPage />} />
        <Route path="markazlar/:slug" element={<TenantPage />} />
        <Route path="kirish" element={<LoginPage />} />
        <Route path="darslar/:lessonId" element={guarded(<LessonPage />)} />
        <Route path="kabinet" element={guarded(<StudentPage />)} />
        <Route path="ota-ona" element={guarded(<ParentPage />)} />
        <Route path="studiya" element={guarded(<StudioPage />)} />
        <Route path="studiya/:tenant/:courseId" element={guarded(<CourseEditorPage />)} />
        <Route path="jadval" element={guarded(<SchedulePage />)} />
        <Route path="markaz" element={guarded(<CenterAdminPage />)} />
        <Route path="platforma" element={guarded(<PlatformAdminPage />)} />
        <Route path="*" element={<NotFoundPage />} />
      </Route>
    </Routes>
  )
}

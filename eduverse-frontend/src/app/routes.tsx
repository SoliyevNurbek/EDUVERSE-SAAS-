import { Route, Routes } from 'react-router'
import { DashboardPage } from '@/features/dashboard/pages/DashboardPage'
import { FeaturePlaceholderPage } from '@/shared/components/FeaturePlaceholderPage'
import { AppShell } from '@/shared/layouts/AppShell'

export function AppRoutes() {
  return (
    <Routes>
      <Route element={<AppShell />}>
        <Route index element={<DashboardPage />} />
        <Route
          path="marketplace"
          element={
            <FeaturePlaceholderPage
              title="Marketplace"
              description="Public course discovery and enrollment will be built here."
            />
          }
        />
        <Route
          path="student"
          element={
            <FeaturePlaceholderPage
              title="Student workspace"
              description="Course access, learning progress, assessments, and certificates will live here."
            />
          }
        />
        <Route
          path="teacher"
          element={
            <FeaturePlaceholderPage
              title="Teacher studio"
              description="Instructor profiles, course authoring, and learner management will live here."
            />
          }
        />
        <Route
          path="parent"
          element={
            <FeaturePlaceholderPage
              title="Parent portal"
              description="Linked children, progress, attendance, and schedules will live here."
            />
          }
        />
        <Route
          path="center-admin"
          element={
            <FeaturePlaceholderPage
              title="Center administration"
              description="Tenant settings, staff, courses, and center reporting will live here."
            />
          }
        />
        <Route
          path="platform-admin"
          element={
            <FeaturePlaceholderPage
              title="Platform administration"
              description="Platform operations and tenant oversight will live here."
            />
          }
        />
        <Route
          path="*"
          element={
            <FeaturePlaceholderPage
              title="Page not found"
              description="This route is not part of the current application scaffold."
            />
          }
        />
      </Route>
    </Routes>
  )
}

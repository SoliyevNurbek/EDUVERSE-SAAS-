import type { PropsWithChildren } from 'react'
import { Navigate, useLocation } from 'react-router'
import { Loading } from '@/shared/components/ui'
import { useAuth } from './AuthContext'

export function RequireAuth({ children }: PropsWithChildren) {
  const { user, isLoading } = useAuth()
  const location = useLocation()

  if (isLoading) return <Loading />
  if (!user) return <Navigate to={`/kirish?qaytish=${encodeURIComponent(location.pathname)}`} replace />

  return <>{children}</>
}

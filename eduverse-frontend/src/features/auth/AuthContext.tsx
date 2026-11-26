import { useQuery, useQueryClient } from '@tanstack/react-query'
import { createContext, useCallback, useContext, useMemo, type PropsWithChildren } from 'react'
import { api, getToken, setToken } from '@/lib/api'
import type { Me, Role } from '@/lib/types'

interface AuthValue {
  user: Me | null
  isLoading: boolean
  signIn: (token: string) => Promise<void>
  signOut: () => Promise<void>
  refresh: () => Promise<unknown>
  tenantsWithRole: (...roles: Role[]) => Me['memberships']
}

const AuthContext = createContext<AuthValue | null>(null)

export function AuthProvider({ children }: PropsWithChildren) {
  const queryClient = useQueryClient()

  const meQuery = useQuery({
    queryKey: ['me'],
    queryFn: async () => (getToken() ? (await api<Me>('/me')).data : null),
    staleTime: 60_000,
    retry: false,
  })

  const signIn = useCallback(
    async (token: string) => {
      setToken(token)
      await queryClient.invalidateQueries()
    },
    [queryClient],
  )

  const signOut = useCallback(async () => {
    try {
      await api('/auth/logout', { method: 'POST' })
    } catch {
      // token allaqachon yaroqsiz bo'lishi mumkin
    }
    setToken(null)
    queryClient.clear()
    await queryClient.invalidateQueries()
  }, [queryClient])

  const user = meQuery.data ?? null

  const value = useMemo<AuthValue>(
    () => ({
      user,
      isLoading: meQuery.isLoading,
      signIn,
      signOut,
      refresh: () => meQuery.refetch(),
      tenantsWithRole: (...roles: Role[]) =>
        (user?.memberships ?? []).filter((m) => m.roles.some((r) => roles.includes(r))),
    }),
    [user, meQuery, signIn, signOut],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// oxlint-disable-next-line react/only-export-components
export function useAuth(): AuthValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth AuthProvider ichida ishlatilishi kerak')
  return ctx
}

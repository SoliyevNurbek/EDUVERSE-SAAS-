import { useEffect, useRef, useState } from 'react'

interface GoogleId {
  initialize: (o: { client_id: string; callback: (r: { credential: string }) => void; ux_mode?: string; auto_select?: boolean }) => void
  renderButton: (el: HTMLElement, o: Record<string, unknown>) => void
}

declare global {
  interface Window {
    google?: { accounts: { id: GoogleId } }
  }
}

let scriptPromise: Promise<void> | null = null

function loadGis(): Promise<void> {
  if (window.google?.accounts?.id) return Promise.resolve()
  scriptPromise ??= new Promise<void>((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://accounts.google.com/gsi/client'
    s.async = true
    s.onload = () => resolve()
    s.onerror = () => {
      scriptPromise = null
      reject(new Error('Google skripti yuklanmadi'))
    }
    document.head.appendChild(s)
  })
  return scriptPromise
}

/** Google Identity Services rasmiy tugmasi. ID token backendda tokeninfo orqali tekshiriladi. */
export function GoogleButton({ clientId, onCredential, text = 'continue_with' }: {
  clientId: string
  onCredential: (credential: string) => void
  text?: 'signin_with' | 'signup_with' | 'continue_with'
}) {
  const ref = useRef<HTMLDivElement>(null)
  const cb = useRef(onCredential)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    cb.current = onCredential
  }, [onCredential])

  useEffect(() => {
    let cancelled = false
    loadGis()
      .then(() => {
        if (cancelled || !ref.current || !window.google) return
        window.google.accounts.id.initialize({ client_id: clientId, callback: (r) => cb.current(r.credential) })
        window.google.accounts.id.renderButton(ref.current, {
          type: 'standard', theme: 'outline', size: 'large', shape: 'pill', text, logo_alignment: 'center',
          width: Math.min(ref.current.offsetWidth || 360, 400),
        })
      })
      .catch(() => !cancelled && setFailed(true))
    return () => {
      cancelled = true
    }
  }, [clientId, text])

  if (failed) return <p className="text-center text-xs text-muted-foreground">Google xizmatiga ulanib bo'lmadi. Internetni tekshiring.</p>
  return <div ref={ref} className="flex min-h-11 w-full justify-center" />
}

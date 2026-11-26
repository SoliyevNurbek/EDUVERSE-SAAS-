import { AlertCircle, CheckCircle2, Loader2 } from 'lucide-react'
import type { ComponentProps, PropsWithChildren, ReactNode } from 'react'
import { cn } from '@/lib/utils'
import { ApiError } from '@/lib/api'

export function Card({ className, ...props }: ComponentProps<'div'>) {
  return <div className={cn('content-start rounded-2xl border border-border bg-card p-6 shadow-[var(--shadow-soft)]', className)} {...props} />
}

export function PageHeader({ eyebrow, title, description, action }: {
  eyebrow?: string
  title: string
  description?: ReactNode
  action?: ReactNode
}) {
  return (
    <div className="page-heading mb-9">
      <div>
        {eyebrow && <p className="eyebrow">{eyebrow}</p>}
        <h1>{title}</h1>
        {description && <p className="page-intro">{description}</p>}
      </div>
      {action && <div className="heading-action">{action}</div>}
    </div>
  )
}

export function Field({ label, hint, error, children }: PropsWithChildren<{
  label: string
  hint?: ReactNode
  error?: string
}>) {
  return (
    <label className="grid content-start gap-1.5 text-sm">
      <span className="text-[13px] font-medium tracking-wide text-foreground/85">{label}</span>
      {children}
      {hint && !error && <span className="text-xs text-muted-foreground">{hint}</span>}
      {error && <span className="text-xs text-destructive">{error}</span>}
    </label>
  )
}

const inputClass =
  'w-full rounded-xl border border-input bg-card px-3.5 py-2 text-sm text-foreground shadow-[inset_0_1px_2px_oklch(0.2_0.03_268/4%)] outline-none transition placeholder:text-muted-foreground/60 focus:border-gold-strong focus:ring-4 focus:ring-gold/20 disabled:opacity-60'

export function Input({ className, ...props }: ComponentProps<'input'>) {
  return <input className={cn(inputClass, 'h-11', className)} {...props} />
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
  return <textarea className={cn(inputClass, 'min-h-24', className)} {...props} />
}

export function Select({ className, ...props }: ComponentProps<'select'>) {
  return <select className={cn(inputClass, 'h-11', className)} {...props} />
}

export function Badge({ tone = 'neutral', children }: PropsWithChildren<{
  tone?: 'neutral' | 'success' | 'warning' | 'danger' | 'info'
}>) {
  const tones = {
    neutral: 'border-border bg-muted text-muted-foreground',
    success: 'border-emerald-200/70 bg-emerald-50 text-emerald-800',
    warning: 'border-amber-200/80 bg-amber-50 text-amber-800',
    danger: 'border-red-200/70 bg-red-50 text-red-700',
    info: 'border-[oklch(0.76_0.1_80/40%)] bg-accent text-accent-foreground',
  }
  return (
    <span className={cn('inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium tracking-wide', tones[tone])}>
      {children}
    </span>
  )
}

export function Loading({ label = 'Yuklanmoqda…' }: { label?: string }) {
  return (
    <div className="flex items-center gap-2 py-10 text-sm text-muted-foreground">
      <Loader2 className="size-4 animate-spin" aria-hidden="true" /> {label}
    </div>
  )
}

export function ErrorBox({ error }: { error: unknown }) {
  const message =
    error instanceof ApiError ? error.firstMessage : error instanceof Error ? error.message : 'Xatolik yuz berdi.'
  return (
    <div role="alert" className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50/80 px-3.5 py-3 text-sm text-red-700">
      <AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <span>{message}</span>
    </div>
  )
}

export function SuccessBox({ children }: PropsWithChildren) {
  return (
    <div role="status" className="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50/80 px-3.5 py-3 text-sm text-emerald-800">
      <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <span>{children}</span>
    </div>
  )
}

export function Empty({ title, children }: PropsWithChildren<{ title: string }>) {
  return (
    <div className="rounded-2xl border border-dashed border-[oklch(0.76_0.1_80/45%)] bg-card/60 px-6 py-12 text-center">
      <p className="font-display text-lg text-foreground">{title}</p>
      {children && <div className="mt-2 text-sm text-muted-foreground">{children}</div>}
    </div>
  )
}

export function Progress({ value }: { value: number }) {
  return (
    <div className="h-2 w-full overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100}>
      <div className="h-full rounded-full bg-gradient-to-r from-gold to-gold-strong transition-all" style={{ width: `${Math.min(100, value)}%` }} />
    </div>
  )
}

export function Stat({ label, value }: { label: string; value: ReactNode }) {
  return (
    <Card className="relative overflow-hidden p-5">
      <span className="absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r from-gold/0 via-gold to-gold/0" aria-hidden="true" />
      <p className="text-[11px] font-medium uppercase tracking-[0.16em] text-muted-foreground">{label}</p>
      <p className="mt-2 font-display text-3xl font-normal tracking-tight text-foreground">{value}</p>
    </Card>
  )
}

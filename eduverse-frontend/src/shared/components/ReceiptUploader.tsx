import { useMutation, useQueryClient } from '@tanstack/react-query'
import { FileCheck2, Upload } from 'lucide-react'
import { useRef, useState } from 'react'
import { Button } from '@/components/ui/button'
import { api, openProtectedFile } from '@/lib/api'
import { formatDate, formatFileSize } from '@/lib/format'
import type { Payment } from '@/lib/types'
import { ErrorBox, SuccessBox } from '@/shared/components/ui'

const MAX_MB = 5
const ACCEPT = 'image/jpeg,image/png,image/webp,application/pdf'

/** O'quvchi to'lov chekini yuklaydi. Chek faqat to'lov "Tekshirilmoqda" holatida o'zgartiriladi. */
export function ReceiptUploader({ payment, compact = false }: { payment: Payment; compact?: boolean }) {
  const queryClient = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const [localError, setLocalError] = useState<string | null>(null)
  const [viewError, setViewError] = useState<unknown>(null)

  const upload = useMutation({
    mutationFn: (file: File) => {
      const form = new FormData()
      form.append('receipt', file)
      return api<Payment>(`/payments/${payment.id}/receipt`, { method: 'POST', body: form })
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['course'] })
      queryClient.invalidateQueries({ queryKey: ['student'] })
    },
  })

  function pick(file: File | undefined) {
    setLocalError(null)
    if (!file) return
    if (file.size > MAX_MB * 1024 * 1024) {
      setLocalError(`Fayl hajmi ${MAX_MB} MB dan oshmasligi kerak.`)
      return
    }
    upload.mutate(file)
  }

  const receipt = payment.receipt

  return (
    <div className="grid gap-2">
      {!compact && payment.payment_instructions && (
        <p className="whitespace-pre-line text-sm">{payment.payment_instructions}</p>
      )}

      {receipt && (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <FileCheck2 className="size-4 text-emerald-600" aria-hidden />
          <button
            type="button"
            className="underline underline-offset-2"
            onClick={() => openProtectedFile(`/payments/${payment.id}/receipt`).catch(setViewError)}
          >
            {receipt.name}
          </button>
          <span className="text-xs text-muted-foreground">
            {formatFileSize(receipt.size)} · {formatDate(receipt.uploaded_at)}
          </span>
        </div>
      )}

      {payment.status === 'pending' && (
        <>
          <input
            ref={input}
            type="file"
            accept={ACCEPT}
            className="hidden"
            onChange={(e) => {
              pick(e.target.files?.[0])
              e.target.value = ''
            }}
          />
          <Button
            type="button"
            variant={receipt ? 'outline' : 'default'}
            size={compact ? 'sm' : 'default'}
            disabled={upload.isPending}
            onClick={() => input.current?.click()}
          >
            <Upload className="size-4" aria-hidden />
            {upload.isPending ? 'Yuklanmoqda…' : receipt ? 'Chekni almashtirish' : 'Chekni yuklash'}
          </Button>
          {!compact && <p className="text-xs text-muted-foreground">Rasm (JPG, PNG, WEBP) yoki PDF, {MAX_MB} MB gacha.</p>}
        </>
      )}

      {localError && <ErrorBox error={new Error(localError)} />}
      {upload.error && <ErrorBox error={upload.error} />}
      {viewError != null && <ErrorBox error={viewError} />}
      {upload.isSuccess && !compact && <SuccessBox>{upload.data.message ?? 'Chek yuklandi.'}</SuccessBox>}
    </div>
  )
}

import { ArrowLeft, Layers3 } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'

export function NotFoundPage() {
  return (
    <section className="placeholder-page">
      <span className="placeholder-icon">
        <Layers3 aria-hidden="true" size={22} />
      </span>
      <p className="eyebrow">404</p>
      <h1>Sahifa topilmadi</h1>
      <p className="placeholder-description">Siz qidirgan sahifa mavjud emas yoki ko'chirilgan.</p>
      <p className="placeholder-note" />
      <Button asChild variant="outline">
        <Link to="/">
          <ArrowLeft aria-hidden="true" />
          Bosh sahifaga qaytish
        </Link>
      </Button>
    </section>
  )
}

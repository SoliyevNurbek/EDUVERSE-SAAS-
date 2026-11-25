import { ArrowLeft, Layers3 } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'

interface FeaturePlaceholderPageProps {
  title: string
  description: string
}

export function FeaturePlaceholderPage({
  title,
  description,
}: FeaturePlaceholderPageProps) {
  return (
    <section className="placeholder-page">
      <span className="placeholder-icon">
        <Layers3 aria-hidden="true" size={22} />
      </span>
      <p className="eyebrow">FEATURE SCAFFOLD</p>
      <h1>{title}</h1>
      <p className="placeholder-description">{description}</p>
      <p className="placeholder-note">
        This workspace is a navigation placeholder; its business workflows are
        not implemented yet.
      </p>
      <Button asChild variant="outline">
        <Link to="/">
          <ArrowLeft aria-hidden="true" />
          Back to overview
        </Link>
      </Button>
    </section>
  )
}

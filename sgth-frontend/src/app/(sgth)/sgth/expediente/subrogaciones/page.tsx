import type { Metadata } from 'next'
import { SubrogacionesView } from './SubrogacionesView'

export const metadata: Metadata = {
  title: 'Subrogaciones y encargos',
  description: 'Administración de subrogaciones y encargos de puestos del GAD Provincial de Esmeraldas',
}

interface Props {
  /** `?vence=30` deja solo las activas que terminan en 30 días (el Inicio de Talento Humano). */
  searchParams: Promise<{ vence?: string }>
}

export default async function SubrogacionesPage({ searchParams }: Props) {
  const { vence } = await searchParams

  // La clave vuelve a montar la vista si la URL cambia estando en ella: el
  // menú lleva al listado sin filtro.
  return <SubrogacionesView key={vence ?? ''} vence={vence} />
}

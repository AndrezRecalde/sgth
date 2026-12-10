import type { Metadata } from 'next'
import { AvanceEstudianteView } from '@/features/pasantias/components/AvanceEstudianteView'

export const metadata: Metadata = {
  title: 'Avance de la pasantía',
  // Sin indexar: cada dirección es el enlace personal de un estudiante.
  robots: { index: false, follow: false },
  // Que el código no viaje en el Referer si el estudiante sigue un enlace.
  referrer: 'no-referrer',
}

interface Props {
  params: Promise<{ codigo: string }>
}

export default async function AvanceEstudiantePage({ params }: Props) {
  const { codigo } = await params

  return <AvanceEstudianteView codigo={codigo} />
}

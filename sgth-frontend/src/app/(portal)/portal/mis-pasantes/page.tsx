import type { Metadata } from 'next'
import { MisPasantesView } from './MisPasantesView'

export const metadata: Metadata = {
  title: 'Mis pasantes',
  description: 'Los estudiantes de pasantía que el servidor tiene a su cargo como tutor',
}

export default function MisPasantesPage() {
  return <MisPasantesView />
}

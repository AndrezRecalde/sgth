import type { Metadata } from 'next'
import { FeriadosView } from './FeriadosView'

export const metadata: Metadata = {
  title: 'Feriados',
  description: 'Calendario de días no laborables del GAD Provincial de Esmeraldas',
}

export default function FeriadosPage() {
  return <FeriadosView />
}

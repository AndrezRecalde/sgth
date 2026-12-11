import type { Metadata } from 'next'
import { ActividadesSoporteView } from './ActividadesSoporteView'

export const metadata: Metadata = {
  title: 'Actividades de soporte',
  description: 'Tickets resueltos, mantenimientos, préstamos y demás trabajo de soporte técnico en un rango de fechas, en Excel o PDF',
}

export default function ActividadesSoportePage() {
  return <ActividadesSoporteView />
}

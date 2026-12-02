import type { Metadata } from 'next'
import { MisBienesView } from '@/features/portal/components/MisBienesView'

export const metadata: Metadata = {
  title: 'Mis bienes',
  description: 'Los bienes que el registro de Activos Fijos y Bodega tiene a su nombre, y los equipos de TIC que usa',
}

export default function MisBienesPage() {
  return <MisBienesView />
}

import type { Metadata } from 'next'
import { BienesInstitucionalesView } from './BienesInstitucionalesView'

export const metadata: Metadata = {
  title: 'Bienes institucionales',
  description: 'Todos los bienes del registro de Activos Fijos y Bodega, con su custodio y sus traspasos',
}

export default function BienesInstitucionalesPage() {
  return <BienesInstitucionalesView />
}

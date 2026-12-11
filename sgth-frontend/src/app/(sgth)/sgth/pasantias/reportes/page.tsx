import type { Metadata } from 'next'
import { ReportesPasantiasView } from './ReportesPasantiasView'

export const metadata: Metadata = {
  title: 'Reportes de pasantías',
  description: 'El listado para el Ministerio del Trabajo, los indicadores y el historial por cédula',
}

export default function ReportesPasantiasPage() {
  return <ReportesPasantiasView />
}

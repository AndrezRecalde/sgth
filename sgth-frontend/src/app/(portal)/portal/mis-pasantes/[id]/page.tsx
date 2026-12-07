import type { Metadata } from 'next'
import { MiPasanteView } from './MiPasanteView'

export const metadata: Metadata = {
  title: 'Asistencia del estudiante',
  description: 'La práctica del estudiante y su hoja de firmas, mes por mes',
}

interface Props {
  params: Promise<{ id: string }>
}

export default async function MiPasantePage({ params }: Props) {
  const { id } = await params

  return <MiPasanteView id={Number(id)} />
}

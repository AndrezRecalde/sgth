import type { Metadata } from 'next'
import { AccionesPersonalView } from './AccionesPersonalView'

export const metadata: Metadata = {
  title: 'Acciones de Personal',
  description: 'Bandeja y registro de acciones de personal del GAD Provincial de Esmeraldas',
}

interface Props {
  /**
   * `?seccion=` abre una sección y `?estado=` la bandeja en ese estado: así
   * llegan las filas del Inicio de Talento Humano.
   */
  searchParams: Promise<{ seccion?: string; estado?: string }>
}

export default async function AccionesPersonalPage({ searchParams }: Props) {
  const { seccion, estado } = await searchParams

  // La clave vuelve a montar la vista si la URL cambia estando en ella: el
  // menú lleva a la bandeja en borrador.
  return <AccionesPersonalView key={`${seccion ?? ''}|${estado ?? ''}`} seccion={seccion} estado={estado} />
}

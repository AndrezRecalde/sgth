import type { Metadata } from 'next'
import { ExpedienteView } from './ExpedienteView'

export const metadata: Metadata = {
  title: 'Expediente Digital',
  description: 'Gestión de expedientes de servidores públicos del GAD Provincial de Esmeraldas',
}

interface Props {
  /** `?situacion=` abre el listado con esa situación ya puesta (el Inicio de Talento Humano). */
  searchParams: Promise<{ situacion?: string }>
}

export default async function ExpedientePage({ searchParams }: Props) {
  const { situacion } = await searchParams

  // La clave vuelve a montar la vista si la URL cambia estando en ella —el
  // menú lleva al listado sin filtro—: si no, el filtro de antes seguiría puesto.
  return <ExpedienteView key={situacion ?? ''} situacion={situacion} />
}

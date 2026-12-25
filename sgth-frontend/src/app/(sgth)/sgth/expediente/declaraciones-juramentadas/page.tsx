import type { Metadata } from 'next'
import { DeclaracionesJuramentadasView } from '@/features/expediente/components/DeclaracionesJuramentadasView'
import { destinoDeDeclaraciones, type ParametrosDeDeclaraciones } from '@/features/expediente/utils/destinoDeDeclaraciones'

export const metadata: Metadata = {
  title: 'Declaraciones juramentadas',
  description: 'Las declaraciones juramentadas de todos los servidores y el archivo para la Contraloría',
}

interface Props {
  /**
   * `?pestana=` abre una pestaña y los demás, sus filtros: así llega la fila
   * del Inicio de Talento Humano.
   */
  searchParams: Promise<ParametrosDeDeclaraciones>
}

export default async function DeclaracionesJuramentadasPage({ searchParams }: Props) {
  const destino = destinoDeDeclaraciones(await searchParams)

  // La clave vuelve a montar la vista si la dirección cambia estando en ella:
  // el menú lleva a la pantalla sin filtros.
  return <DeclaracionesJuramentadasView key={JSON.stringify(destino)} destino={destino} />
}

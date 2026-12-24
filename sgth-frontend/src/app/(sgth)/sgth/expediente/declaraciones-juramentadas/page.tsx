import type { Metadata } from 'next'
import { DeclaracionesJuramentadasView } from '@/features/expediente/components/DeclaracionesJuramentadasView'

export const metadata: Metadata = {
  title: 'Declaraciones juramentadas',
  description: 'Las declaraciones juramentadas de todos los servidores y el archivo para la Contraloría',
}

export default function DeclaracionesJuramentadasPage() {
  return <DeclaracionesJuramentadasView />
}

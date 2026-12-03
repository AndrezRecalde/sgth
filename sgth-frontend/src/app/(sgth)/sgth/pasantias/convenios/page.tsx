import type { Metadata } from 'next'
import { ConveniosView } from './ConveniosView'

export const metadata: Metadata = {
  title: 'Convenios de pasantías',
  description: 'Los convenios con las instituciones educativas y las modalidades de pasantía que recibe la institución',
}

export default function ConveniosPasantiasPage() {
  return <ConveniosView />
}

import type { Metadata } from 'next'
import { RegistroPasantiaView } from './RegistroPasantiaView'

export const metadata: Metadata = {
  title: 'Registrar pasantía',
  description: 'El estudiante, la institución educativa que lo envía y su práctica en el GADPE',
}

export default function RegistrarPasantiaPage() {
  return <RegistroPasantiaView />
}

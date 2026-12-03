import type { Metadata } from 'next'
import { PasantiasView } from './PasantiasView'

export const metadata: Metadata = {
  title: 'Pasantías',
  description: 'Los estudiantes de pasantía y prácticas preprofesionales en la institución',
}

export default function PasantiasPage() {
  return <PasantiasView />
}

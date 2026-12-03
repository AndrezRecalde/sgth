import type { Metadata } from 'next'
import { InstitucionesView } from './InstitucionesView'

export const metadata: Metadata = {
  title: 'Instituciones educativas',
  description: 'Las universidades, institutos y colegios de los que vienen los estudiantes de pasantía',
}

export default function InstitucionesEducativasPage() {
  return <InstitucionesView />
}

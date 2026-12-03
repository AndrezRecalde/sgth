import type { Metadata } from 'next'
import { PasantiaView } from './PasantiaView'

export const metadata: Metadata = {
  title: 'Ficha de la pasantía',
  description: 'El estudiante, su práctica, el tutor y los documentos',
}

interface Props {
  params: Promise<{ id: string }>
}

export default async function PasantiaPage({ params }: Props) {
  const { id } = await params

  return <PasantiaView id={Number(id)} />
}

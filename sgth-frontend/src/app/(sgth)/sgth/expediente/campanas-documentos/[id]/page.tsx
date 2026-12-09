import type { Metadata } from 'next'
import { AvanceCampanaView } from '@/features/expediente/components/AvanceCampanaView'

export const metadata: Metadata = {
  title: 'Avance de la campaña',
  description: 'Quién entregó su cédula y su papeleta, por documento y por unidad',
}

interface Props {
  params: Promise<{ id: string }>
}

export default async function AvanceCampanaPage({ params }: Props) {
  const { id } = await params

  return <AvanceCampanaView campanaId={Number(id)} />
}

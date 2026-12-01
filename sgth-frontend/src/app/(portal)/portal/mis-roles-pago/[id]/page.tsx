import type { Metadata } from 'next'
import { MiRolPagoView } from '@/features/portal/components/MiRolPagoView'

export const metadata: Metadata = {
  title: 'Rol de pago',
  description: 'Un rol de pago: los ingresos, los descuentos y lo que se paga',
}

interface Props {
  params: Promise<{ id: string }>
}

export default async function MiRolPagoPage({ params }: Props) {
  const { id } = await params

  return <MiRolPagoView id={Number(id)} />
}

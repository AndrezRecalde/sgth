import type { Metadata } from 'next'
import { MisRolesPagoView } from '@/features/portal/components/MisRolesPagoView'

export const metadata: Metadata = {
  title: 'Mis roles de pago',
  description: 'Los roles de pago que la Dirección Financiera cerró en el sistema financiero',
}

export default function MisRolesPagoPage() {
  return <MisRolesPagoView />
}

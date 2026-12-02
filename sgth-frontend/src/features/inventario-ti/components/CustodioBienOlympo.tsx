import { Text } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import type { BienInstitucional } from '@/types/api'

/** Quién tiene un bien de Olympo: el nombre, y debajo su cédula y su unidad allá. */
export function CustodioBienOlympo({ custodio }: { custodio: BienInstitucional['custodio'] }) {
  if (!custodio) {
    return <StatusBadge>Sin custodio</StatusBadge>
  }

  return (
    <div>
      <Text size="sm">{custodio.nombre}</Text>
      <Text size="xs" c="dimmed">{[custodio.cedula, custodio.unidad].filter(Boolean).join(' · ')}</Text>
      {/* Salió de la institución y el bien sigue a su nombre: es lo que hay que corregir. */}
      {!custodio.activo && <StatusBadge tone="warning" mt={4}>Inactivo en Olympo</StatusBadge>}
    </div>
  )
}

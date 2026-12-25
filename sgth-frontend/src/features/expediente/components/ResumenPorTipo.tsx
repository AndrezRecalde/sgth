import { SimpleGrid } from '@mantine/core'
import { IconDoorExit, IconFileCertificate, IconRefresh, IconUserPlus } from '@tabler/icons-react'
import { StatCard } from '@/components/ui'
import type { ResumenDeDeclaraciones } from '@/types/api'

/** Cuántas hay de cada tipo de declaración. Sin `resumen` todavía, carga. */
export function ResumenPorTipo({ resumen }: { resumen?: ResumenDeDeclaraciones }) {
  return (
    <SimpleGrid cols={{ base: 2, md: 4 }}>
      <StatCard label="Total" value={resumen?.total ?? 0} icon={IconFileCertificate} loading={!resumen} />
      <StatCard label="Inicio de gestión" value={resumen?.inicio_gestion ?? 0} icon={IconUserPlus} loading={!resumen} />
      <StatCard label="Periódica" value={resumen?.periodica ?? 0} icon={IconRefresh} loading={!resumen} />
      <StatCard label="Fin de gestión" value={resumen?.fin_gestion ?? 0} icon={IconDoorExit} loading={!resumen} />
    </SimpleGrid>
  )
}

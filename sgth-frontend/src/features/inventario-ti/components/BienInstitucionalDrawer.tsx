'use client'

import { useRouter } from 'next/navigation'
import { Button, Stack, Text } from '@mantine/core'
import { IconDevices } from '@tabler/icons-react'
import { DataState, DetailList, SectionHeading, SgthDrawer, SgthTable, type DetailItem } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useAuth } from '@/hooks/useAuth'
import { dineroConMiles } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { DetalleBienInstitucional } from '@/types/api'
import { useBienInstitucional } from '../hooks/useBienesInstitucionales'
import { columnasTraspasosOlympo } from './bienesInstitucionales.columns'
import { CustodioBienOlympo } from './CustodioBienOlympo'

interface Props {
  /** El bien abierto; null con el cajón cerrado. */
  id: number | null
  /** Lo que ya mostró la fila, para el título mientras llega el detalle. */
  titulo?: string
  onClose: () => void
}

/**
 * El detalle de un bien de Olympo (diseño, 5.2): sus datos, su custodio y el
 * historial de traspasos. Si el código está en el inventario TIC, lleva a la
 * ficha del equipo.
 */
export function BienInstitucionalDrawer({ id, titulo, onClose }: Props) {
  const { data, isLoading, error, refetch } = useBienInstitucional(id)

  return (
    <SgthDrawer
      opened={id !== null}
      onClose={onClose}
      title="Bien institucional"
      description={data ? `${data.bien.codigo} · ${data.bien.nombre}` : titulo}
      ancho="lg"
    >
      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudo cargar el bien"
        onRetry={() => refetch()}
        skeletonRows={5}
      >
        {data && <Contenido detalle={data} />}
      </DataState>
    </SgthDrawer>
  )
}

function Contenido({ detalle }: { detalle: DetalleBienInstitucional }) {
  const router = useRouter()
  const { hasPermiso } = useAuth()
  const { bien, traspasos } = detalle
  // La ficha del equipo es del inventario TIC: solo se ofrece a quien lo ve.
  const puedeVerFicha = hasPermiso('ver-inventario-ti') || hasPermiso('gestionar-inventario-ti')

  const datos: DetailItem[] = [
    { label: 'Código', value: bien.codigo },
    { label: 'Código anterior', value: bien.codigo_anterior },
    { label: 'Bien', value: bien.nombre, ancho: true },
    ...(bien.descripcion ? [{ label: 'Descripción', value: bien.descripcion, ancho: true }] : []),
    { label: 'Categoría', value: bien.categoria },
    { label: 'Ubicación', value: bien.ubicacion },
    { label: 'Unidad del bien', value: detalle.unidad_del_bien },
    { label: 'Compra', value: formatFecha(bien.fecha_compra) },
    { label: 'Valor de compra', value: dineroConMiles(bien.valor_compra) },
    { label: 'Custodio', value: <CustodioBienOlympo custodio={bien.custodio} />, ancho: true },
  ]

  return (
    <Stack gap="lg">
      <DetailList items={datos} />

      {detalle.bien_informatico_id !== null && puedeVerFicha && (
        <Button
          variant="light"
          leftSection={<IconDevices size={16} />}
          onClick={() => router.push(ROUTES.TIC.EQUIPO(detalle.bien_informatico_id ?? 0))}
          style={{ alignSelf: 'flex-start' }}
        >
          Ver la ficha del equipo en TIC
        </Button>
      )}

      <div>
        <SectionHeading title="Historial de traspasos" mb="xs" />
        {traspasos.length ? (
          <SgthTable records={traspasos} columns={columnasTraspasosOlympo()} />
        ) : (
          <Text size="sm" c="dimmed">No tiene traspasos aprobados en el sistema financiero.</Text>
        )}
      </div>
    </Stack>
  )
}

'use client'

import { isAxiosError } from 'axios'
import { Button, Group, Skeleton, Text } from '@mantine/core'
import { useMediaQuery } from '@mantine/hooks'
import { IconFileTypePdf, IconReceipt2 } from '@tabler/icons-react'
import {
  DataState, DetailList, EmptyState, PageHeader, PageShell, SectionCard, SgthTable, StatusBadge, type DetailItem,
} from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { dineroConMiles } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { MiRolDePago } from '@/types/api'
import { useDescargarRolPago, useMiRolPago } from '../hooks/useMisRolesPago'
import { mesDelRol } from '../utils/rolesPago'
import { columnasLineasRolPago } from './misRolesPago.columns'

/**
 * Un rol de pago en pantalla: lo mismo que el PDF de Olympo. Los datos del
 * servidor en ese mes —la unidad y el cargo salen del rol, no de la ficha de
 * hoy—, las líneas de ingresos y descuentos y lo que se le paga. «Descargar
 * PDF» baja lo mismo con el estilo de la casa.
 */
export function MiRolPagoView({ id }: { id: number }) {
  const { data: rol, isLoading, error, refetch } = useMiRolPago(id)
  const descargar = useDescargarRolPago()
  // En un teléfono, el espacio de las celdas es lo que no deja caber las dos
  // cifras junto al concepto.
  const angosta = useMediaQuery('(max-width: 36em)')

  if (isLoading) {
    return (
      <PageShell>
        <Skeleton height={60} radius="lg" />
        <Skeleton height={160} radius="lg" />
        <Skeleton height={280} radius="lg" />
      </PageShell>
    )
  }

  if (!rol) {
    // Un rol ajeno, sin cerrar o de provisión responde 404, igual que uno que
    // no existe: no hay nada que reintentar. Lo demás —Olympo que no
    // responde— sí se reintenta.
    const noEncontrado = isAxiosError(error) && error.response?.status === 404

    return (
      <PageShell>
        <PageHeader title="Rol de pago" backHref={ROUTES.PORTAL.MIS_ROLES_PAGO} />
        {noEncontrado
          ? (
            <EmptyState
              icon={IconReceipt2}
              title="Rol de pago no encontrado"
              description="No existe o no es uno de los suyos. Vuelva a «Mis roles de pago» y ábralo desde allí."
            />
          )
          : (
            <DataState
              loading={false}
              error={error}
              errorTitle="No se pudo abrir el rol de pago"
              onRetry={() => refetch()}
            />
          )}
      </PageShell>
    )
  }

  return (
    <PageShell>
      <PageHeader
        title={`Rol de pago de ${mesDelRol(rol.periodo_desde)}`}
        description={`Del ${formatFecha(rol.periodo_desde)} al ${formatFecha(rol.periodo_hasta)}, cerrado por la Dirección Financiera`}
        estado={<StatusBadge>{rol.tipo}</StatusBadge>}
        backHref={ROUTES.PORTAL.MIS_ROLES_PAGO}
        actions={
          <Button
            variant="light"
            leftSection={<IconFileTypePdf size={16} />}
            loading={descargar.isPending}
            onClick={() => descargar.mutate(rol.id)}
          >
            Descargar PDF
          </Button>
        }
      />

      <SectionCard title="Datos del servidor" description={rol.institucion}>
        <DetailList items={datosDelServidor(rol)} />
      </SectionCard>

      <SectionCard title="Ingresos y descuentos">
        <SgthTable
          records={rol.lineas}
          columns={columnasLineasRolPago(rol)}
          idAccessor="concepto"
          horizontalSpacing={angosta ? 'xs' : 'md'}
          noRecordsText="Este rol no tiene ingresos ni descuentos."
          minHeight={120}
        />
        <Group justify="flex-end" gap="sm" mt="md">
          <Text c="dimmed">A pagar</Text>
          <Text size="xl" fw={700}>{dineroConMiles(rol.a_pagar)}</Text>
        </Group>
      </SectionCard>
    </PageShell>
  )
}

function datosDelServidor(rol: MiRolDePago): DetailItem[] {
  return [
    { label: 'Nombre', value: rol.servidor },
    { label: 'Identificación', value: rol.identificacion },
    { label: 'Unidad', value: rol.departamento },
    { label: 'Cargo', value: rol.cargo },
    { label: 'Correo', value: rol.correo },
    { label: 'Fecha de ingreso', value: rol.fecha_ingreso ? formatFecha(rol.fecha_ingreso) : null },
    ...(rol.observacion ? [{ label: 'Observación', value: rol.observacion }] : []),
  ]
}

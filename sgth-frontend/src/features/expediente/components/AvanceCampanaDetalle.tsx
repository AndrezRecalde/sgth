'use client'

import { Alert, SimpleGrid, Stack, Text } from '@mantine/core'
import { IconChecklist, IconCircleCheck, IconUserOff, IconUsers } from '@tabler/icons-react'
import { DetailList, SectionCard, SgthTable, StatCard } from '@/components/ui'
import { plural } from '@/lib/plural'
import type { AvanceCampanaDocumentos } from '@/types/api'
import {
  getAvancePorDocumentoColumns,
  getAvancePorUnidadColumns,
  getRechazosPorMotivoColumns,
} from './avanceCampana.columns'

interface Props {
  avance: AvanceCampanaDocumentos
}

/**
 * Cómo va una campaña (docs/diseno-actualizacion-documentos-identidad.md,
 * 7.2). «Entregaron» quiere decir que el expediente ya tiene el documento
 * desde que abrió la campaña, por el Portal o porque lo subió Talento Humano.
 */
export function AvanceCampanaDetalle({ avance }: Props) {
  const variosDocumentos = avance.por_documento.length > 1
  const sinValidar = avance.papeletas_por_tipo.every((p) => p.cantidad === 0)

  return (
    <Stack gap="lg">
      {/* Cuatro tarjetas con los dos documentos, dos con uno: siempre una
          fila. Con «Sin cuenta en el Portal» como quinta, quedaba sola abajo. */}
      <SimpleGrid cols={{ base: 1, sm: 2, lg: variosDocumentos ? 4 : 2 }} spacing="md">
        <StatCard label="Servidores alcanzados" value={avance.alcanzados} icon={IconUsers}
          hint="Los que estaban el día que abrió" />
        {variosDocumentos && (
          <StatCard label="Entregaron todo" value={avance.completos} icon={IconChecklist} tone="success"
            hint={`de ${avance.alcanzados}`} />
        )}
        {avance.por_documento.map((d) => (
          <StatCard key={d.tipo_documento} label={`${d.etiqueta}: entregaron`} value={d.entregados}
            icon={IconCircleCheck} tone="success"
            hint={d.por_validar ? `${plural(d.por_validar, 'espera', 'esperan')} validación` : `de ${avance.alcanzados}`} />
        ))}
      </SimpleGrid>

      {avance.sin_cuenta > 0 && (
        <Alert variant="light" color="amber" icon={<IconUserOff size={16} />}>
          <Text size="sm">
            {avance.sin_cuenta === 1
              ? 'Uno de los alcanzados no tiene cuenta en el Portal: a esa persona le sube el documento Talento Humano.'
              : `${avance.sin_cuenta} de los alcanzados no tienen cuenta en el Portal: a ellos les sube el documento Talento Humano.`}
          </Text>
        </Alert>
      )}

      <SectionCard title="Por documento">
        <SgthTable records={avance.por_documento} idAccessor="tipo_documento" columns={getAvancePorDocumentoColumns()}
          minHeight={0} />
      </SectionCard>

      <SectionCard title="Por unidad" description="Para repartir el seguimiento: cuántos de cada unidad entregaron y qué les falta.">
        <SgthTable records={avance.por_unidad} idAccessor={(f) => f.unidad_id ?? 0}
          columns={getAvancePorUnidadColumns(avance.por_documento)} minHeight={0} />
      </SectionCard>

      <SectionCard title="Rechazos por motivo"
        description="Si «No se lee» es el más frecuente, conviene ajustar las instrucciones de la campaña.">
        {avance.rechazos_por_motivo.length
          ? (
            <SgthTable records={avance.rechazos_por_motivo} idAccessor={(f) => `${f.tipo_documento}-${f.motivo}`}
              columns={getRechazosPorMotivoColumns()} minHeight={0} />
          )
          : <Text size="sm" c="dimmed">Todavía no se rechazó nada.</Text>}
      </SectionCard>

      {avance.papeletas_por_tipo.length > 0 && (
        <SectionCard title="Papeletas validadas, por tipo">
          {sinValidar
            ? <Text size="sm" c="dimmed">Todavía no se validó ninguna papeleta.</Text>
            : <DetailList columnas={3} items={avance.papeletas_por_tipo.map((p) => ({ label: p.etiqueta, value: p.cantidad }))} />}
        </SectionCard>
      )}
    </Stack>
  )
}

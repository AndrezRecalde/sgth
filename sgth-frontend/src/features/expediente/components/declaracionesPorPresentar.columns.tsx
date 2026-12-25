import { Box, Stack, Text } from '@mantine/core'
import { IconFolder, IconPlus } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import type { SemanticTone } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { DeclaracionPorPresentar, TipoDeclaracion } from '@/types/api'
import { TIPO_DECLARACION_LABELS } from '../constants/declaraciones'

/** De dónde sale cada una: el ingreso, la salida o la declaración anterior. */
const DE_DONDE_SALE: Record<TipoDeclaracion, string> = {
  inicio_gestion: 'Ingreso:',
  fin_gestion:    'Salida:',
  periodica:      'La anterior:',
}

/** Rojo si el plazo ya pasó, ámbar si faltan 7 días o menos, como en el Inicio. */
export function plazoParaPresentar(dias: number): { texto: string; tono: SemanticTone } {
  if (dias < 0) return { texto: `Venció hace ${plural(-dias, 'día', 'días')}`, tono: 'danger' }
  if (dias === 0) return { texto: 'Vence hoy', tono: 'warning' }
  return { texto: `En ${plural(dias, 'día', 'días')}`, tono: dias <= 7 ? 'warning' : 'neutral' }
}

interface Acciones {
  onRegistrar:  (f: DeclaracionPorPresentar) => void
  onExpediente: (f: DeclaracionPorPresentar) => void
}

/** Quién debería tener una declaración y no la tiene (docs/diseno-declaraciones-juramentadas.md, 4.5). */
export function getDeclaracionesPorPresentarColumns(a: Acciones): DataTableColumn<DeclaracionPorPresentar>[] {
  return [
    {
      accessor: 'servidor',
      title: 'Servidor',
      render: ({ servidor }) => (
        <Box miw={180}>
          <Text size="sm" fw={500}>{servidor.nombre}</Text>
          <Text size="xs" c="dimmed">{servidor.cedula}</Text>
        </Box>
      ),
    },
    {
      accessor: 'tipo_declaracion',
      title: 'Declaración',
      width: 190,
      render: (f) => (
        <Stack gap={2}>
          <Text size="sm">{TIPO_DECLARACION_LABELS[f.tipo_declaracion]}</Text>
          <Text size="xs" c="dimmed">{DE_DONDE_SALE[f.tipo_declaracion]} {formatFecha(f.fecha)}</Text>
        </Stack>
      ),
    },
    {
      accessor: 'vinculo',
      title: 'Vínculo y cargo',
      render: (f) => (
        <Box miw={200}>
          <Text size="sm">{f.vinculo}</Text>
          {f.cargo && <Text size="xs" c="dimmed">{f.cargo}</Text>}
        </Box>
      ),
    },
    {
      accessor: 'limite',
      title: 'Hasta',
      width: 170,
      render: (f) => {
        const { texto, tono } = plazoParaPresentar(f.dias_restantes)

        return (
          <Stack gap={2} align="flex-start">
            <Text size="sm">{formatFecha(f.limite)}</Text>
            <StatusBadge size="xs" tone={tono}>{texto}</StatusBadge>
          </Stack>
        )
      },
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (f) => (
        <TableActions actions={[
          { label: 'Registrar declaración', icon: <IconPlus size={14} />, onClick: () => a.onRegistrar(f) },
          { label: 'Abrir expediente', icon: <IconFolder size={14} />, onClick: () => a.onExpediente(f) },
        ]} />
      ),
    },
  ]
}

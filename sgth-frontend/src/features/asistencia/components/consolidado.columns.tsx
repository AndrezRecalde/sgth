'use client'

import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import type { ConsolidadoPermiso, ConsolidadoPermisoResponse } from '@/types/api'
import { CountBadge } from '@/components/ui'

type Totales = ConsolidadoPermisoResponse['totales']

/**
 * Las columnas del consolidado de permisos.
 *
 * Los totales van en el pie de cada columna numérica: antes eran una fila
 * `<tfoot>` escrita a mano en una tabla HTML, con un fondo de color fijo que no
 * se veía en modo oscuro.
 *
 * Los títulos son los del PDF y el Excel (2026-12-04): la pantalla decía
 * «Unidad», «Tiempo» y «TOTALES» donde el archivo dice «Unidad
 * administrativa», «Horas» y «Total», y «Permisos» también en enfermedad,
 * donde entran los reposos médicos y el archivo dice «Ausencias».
 */
export function getConsolidadoColumns(
  totales?: Totales,
  esEnfermedad = false,
): DataTableColumn<ConsolidadoPermiso>[] {
  const pie = (valor: string | number) => <Text size="sm" fw={700} ff="monospace">{valor}</Text>

  return [
    {
      accessor: 'cedula',
      title: 'Cédula',
      width: 120,
      render: ({ cedula }) => <Text size="sm" ff="monospace">{cedula}</Text>,
      footer: totales && <Text size="sm" fw={700}>Total</Text>,
    },
    {
      accessor: 'servidor_nombre',
      title: 'Servidor',
      render: ({ servidor_nombre }) => <Text size="sm" fw={500}>{servidor_nombre}</Text>,
    },
    {
      accessor: 'unidad',
      title: 'Unidad administrativa',
      render: ({ unidad }) => <Text size="sm" c="dimmed">{unidad}</Text>,
    },
    {
      accessor: 'total_permisos',
      title: esEnfermedad ? 'Ausencias' : 'Permisos',
      textAlign: 'center',
      width: 100,
      render: ({ total_permisos }) => (
        <CountBadge>{total_permisos}</CountBadge>
      ),
      footer: totales && pie(totales.total_permisos),
    },
    {
      accessor: 'total_minutos',
      title: 'Minutos',
      textAlign: 'right',
      width: 100,
      render: ({ total_minutos }) => <Text size="sm" ff="monospace">{total_minutos}</Text>,
      footer: totales && pie(totales.total_minutos),
    },
    {
      accessor: 'tiempo_total',
      title: 'Horas',
      textAlign: 'right',
      width: 110,
      render: ({ tiempo_total }) => <Text size="sm" ff="monospace" fw={500}>{tiempo_total}</Text>,
      // Era un guion teniendo los minutos en la columna de al lado, y es la
      // cifra que Talento Humano lee al cerrar el mes.
      footer: totales && pie(totales.tiempo_total),
    },
    {
      accessor: 'total_dias',
      title: 'Días',
      textAlign: 'right',
      width: 90,
      // Un día o más de permisos en el rango se resalta: es lo que Talento
      // Humano mira primero al cerrar el mes. Con el peso y no con el ámbar:
      // ese tono dice «espera algo de alguien» (catálogo, 06), y aquí no
      // falta nada por hacer.
      render: ({ total_dias }) => (
        <Text size="sm" ff="monospace" fw={total_dias >= 1 ? 700 : 400}>
          {total_dias.toFixed(2)}
        </Text>
      ),
      footer: totales && pie(totales.total_dias.toFixed(2)),
    },
  ]
}

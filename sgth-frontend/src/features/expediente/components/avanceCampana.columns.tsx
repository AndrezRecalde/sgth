import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { plural } from '@/lib/plural'
import type { AvanceCampanaDocumentos, ConteoPorDocumento } from '@/types/api'
import { DOCUMENTO_IDENTIDAD_LABELS } from '../constants/documentosIdentidad'

type PorDocumento = AvanceCampanaDocumentos['por_documento'][number]
type PorUnidad = AvanceCampanaDocumentos['por_unidad'][number]
type Rechazo = AvanceCampanaDocumentos['rechazos_por_motivo'][number]

const numero = (n: number) => <Text size="sm" ta="right">{n}</Text>

/** Cuántos entregaron, y debajo lo que falta, en una celda. */
function Conteo({ conteo, total }: { conteo: ConteoPorDocumento | undefined; total: number }) {
  if (!conteo) return <Text size="xs" c="dimmed">—</Text>

  const falta = [
    conteo.por_validar && `${conteo.por_validar} por validar`,
    conteo.rechazados && plural(conteo.rechazados, 'rechazado', 'rechazados'),
    conteo.pendientes && `${conteo.pendientes} sin entregar`,
  ].filter(Boolean)

  return (
    <div>
      <Text size="sm"><b>{conteo.entregados}</b> de {total}</Text>
      {falta.length > 0 && <Text size="xs" c="dimmed">{falta.join(' · ')}</Text>}
    </div>
  )
}

/** Un documento por fila: cuántos en cada estado (diseño, 7.2). */
export function getAvancePorDocumentoColumns(): DataTableColumn<PorDocumento>[] {
  return [
    { accessor: 'etiqueta', title: 'Documento' },
    { accessor: 'entregados', title: 'Entregaron', textAlign: 'right', width: 110, render: (f) => numero(f.entregados) },
    { accessor: 'por_validar', title: 'Por validar', textAlign: 'right', width: 110, render: (f) => numero(f.por_validar) },
    {
      accessor: 'rechazados',
      title: 'Rechazados',
      textAlign: 'right',
      width: 110,
      render: (f) => numero(f.rechazados),
    },
    { accessor: 'pendientes', title: 'Sin entregar', textAlign: 'right', width: 110, render: (f) => numero(f.pendientes) },
  ]
}

/** Una unidad por fila, con una columna por documento pedido. */
export function getAvancePorUnidadColumns(documentos: PorDocumento[]): DataTableColumn<PorUnidad>[] {
  return [
    { accessor: 'unidad', title: 'Unidad', render: (f) => <Text size="sm" miw={180}>{f.unidad}</Text> },
    { accessor: 'alcanzados', title: 'Servidores', textAlign: 'right', width: 110, render: (f) => numero(f.alcanzados) },
    ...documentos.map((d): DataTableColumn<PorUnidad> => ({
      accessor: `doc_${d.tipo_documento}`,
      title: d.etiqueta,
      width: 200,
      render: (f) => (
        <Conteo conteo={f.por_documento.find((c) => c.tipo_documento === d.tipo_documento)} total={f.alcanzados} />
      ),
    })),
  ]
}

/** Por qué se rechazó, para saber si hay que ajustar las instrucciones. */
export function getRechazosPorMotivoColumns(): DataTableColumn<Rechazo>[] {
  return [
    { accessor: 'motivo', title: 'Motivo' },
    {
      accessor: 'tipo_documento',
      title: 'Documento',
      width: 200,
      render: (f) => DOCUMENTO_IDENTIDAD_LABELS[f.tipo_documento],
    },
    { accessor: 'cantidad', title: 'Veces', textAlign: 'right', width: 90, render: (f) => numero(f.cantidad) },
  ]
}

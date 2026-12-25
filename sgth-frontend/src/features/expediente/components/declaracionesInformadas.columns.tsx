import { Box, Group, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconEdit, IconEye, IconFolder, IconTrash } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import type { DeclaracionInformada } from '@/types/api'
import { ESTADO_DECLARACION_LABELS, TIPO_DECLARACION_LABELS, TONO_ESTADO_DECLARACION } from '../constants/declaraciones'
import { estadoDe } from '../utils/envioDeLaDeclaracion'

type Columna = DataTableColumn<DeclaracionInformada>

/** Lo que conviene revisar: el icono en ámbar y el texto en el color normal, que se lee sobre una fila marcada. */
function Aviso({ texto, size = 'xs' }: { texto: string; size?: 'xs' | 'sm' }) {
  return (
    <Group gap={4} wrap="nowrap" align="flex-start">
      <Text c={SEMANTIC_COLOR.warning} lh={1} mt={2}><IconAlertTriangle size={12} /></Text>
      <Text size={size}>{texto}</Text>
    </Group>
  )
}

const SERVIDOR: Columna = {
  accessor: 'servidor',
  title: 'Servidor',
  render: (d) => (
    <Box miw={180}>
      <Text size="sm" fw={500}>{d.servidor.nombre}</Text>
      <Text size="xs" c="dimmed">{d.servidor.cedula}</Text>
      {d.persona_expuesta && <StatusBadge size="xs" variant="outline">Persona expuesta</StatusBadge>}
    </Box>
  ),
}

const DECLARACION: Columna = {
  accessor: 'tipo_declaracion',
  title: 'Declaración',
  width: 150,
  render: (d) => (
    <Stack gap={2}>
      <Text size="sm">{TIPO_DECLARACION_LABELS[d.tipo_declaracion]}</Text>
      <Text size="xs" c="dimmed">{formatFecha(d.fecha_declaracion)}</Text>
    </Stack>
  ),
}

/** Tal como irán en el archivo, en mayúsculas: es lo que se compara con la plataforma. */
const VINCULO: Columna = {
  accessor: 'informa',
  title: 'Vínculo y cargo que se informan',
  render: ({ informa }) => {
    const vinculo = informa.nombramiento || informa.contrato

    return (
      <Box miw={200}>
        {vinculo ? <Text size="sm">{vinculo}</Text> : <Aviso size="sm" texto="Sin vínculo registrado" />}
        {informa.cargo && <Text size="xs" c="dimmed">{informa.cargo}</Text>}
      </Box>
    )
  },
}

const CODIGO: Columna = {
  accessor: 'codigo_barras',
  title: 'Código',
  width: 120,
  render: (d) => <Text size="sm" ff="monospace">{d.codigo_barras}</Text>,
}

/** En qué va frente a la Contraloría, y desde cuándo. */
const ESTADO: Columna = {
  accessor: 'envio',
  title: 'Estado',
  width: 130,
  render: ({ envio }) => {
    const estado = estadoDe(envio)

    return (
      <Stack gap={2} align="flex-start">
        <StatusBadge tone={TONO_ESTADO_DECLARACION[estado]}>{ESTADO_DECLARACION_LABELS[estado]}</StatusBadge>
        {envio && <Text size="xs" c="dimmed">{formatFecha(envio.subido_en ?? envio.generado_en)}</Text>}
      </Stack>
    )
  },
}

const DECLARACION_CON_CODIGO: Columna = {
  ...DECLARACION,
  render: (d) => (
    <Stack gap={2}>
      <Text size="sm">{TIPO_DECLARACION_LABELS[d.tipo_declaracion]}</Text>
      <Text size="xs" c="dimmed">{formatFecha(d.fecha_declaracion)}</Text>
      <Text size="xs" ff="monospace">{d.codigo_barras}</Text>
    </Stack>
  ),
}

interface AccionesDelListado {
  onConstancia: (d: DeclaracionInformada) => void
  onEditar:     (d: DeclaracionInformada) => void
  onExpediente: (d: DeclaracionInformada) => void
  onEliminar:   (d: DeclaracionInformada) => void
}

/** Las de todos los servidores (docs/diseno-declaraciones-juramentadas.md, 4.1). */
export function getDeclaracionesInformadasColumns(a: AccionesDelListado): Columna[] {
  return [
    SERVIDOR, DECLARACION, VINCULO, CODIGO, ESTADO,
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (d) => (
        <TableActions actions={[
          // Solo si se adjuntó el PDF.
          { label: 'Ver constancia', icon: <IconEye size={14} />, hidden: !d.documento_nombre_archivo, onClick: () => a.onConstancia(d) },
          { label: 'Editar', icon: <IconEdit size={14} />, onClick: () => a.onEditar(d) },
          { label: 'Abrir expediente', icon: <IconFolder size={14} />, onClick: () => a.onExpediente(d) },
          { label: 'Eliminar', icon: <IconTrash size={14} />, color: 'red', onClick: () => a.onEliminar(d) },
        ]} />
      ),
    },
  ]
}

interface AccionesDeLaRevision {
  onEditar:     (d: DeclaracionInformada) => void
  onExpediente: (d: DeclaracionInformada) => void
}

/**
 * Las filas del archivo, con lo que conviene revisar de cada una (4.3). El
 * código va bajo la fecha: con su propia columna, los avisos quedaban cortados.
 */
export function getRevisionDelArchivoColumns(a: AccionesDeLaRevision): Columna[] {
  return [
    SERVIDOR, DECLARACION_CON_CODIGO, VINCULO,
    {
      accessor: 'avisos',
      title: 'Conviene revisar',
      width: 260,
      render: ({ avisos = [] }) => avisos.length
        ? (
          <Stack gap={4}>
            {avisos.map(({ codigo, texto }) => <Aviso key={codigo} texto={texto} />)}
          </Stack>
        )
        : <Text size="xs" c="dimmed">Sin observaciones</Text>,
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (d) => (
        <TableActions actions={[
          { label: 'Editar', icon: <IconEdit size={14} />, onClick: () => a.onEditar(d) },
          { label: 'Abrir expediente', icon: <IconFolder size={14} />, onClick: () => a.onExpediente(d) },
        ]} />
      ),
    },
  ]
}

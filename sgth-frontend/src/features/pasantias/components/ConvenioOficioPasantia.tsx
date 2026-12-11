'use client'

import { Alert, Button, CopyButton, Group, List, Stack, Text, Textarea, TextInput } from '@mantine/core'
import { IconAlertTriangle, IconCheck, IconCopy, IconDownload, IconFileText } from '@tabler/icons-react'
import { DataState, SectionHeading } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useConvenioOficio, useDescargarDocumentoGenerado } from '../hooks/useConvenioOficio'
import type { ConvenioYOficio } from '../services/convenioOficioService'

/**
 * El oficio de aceptación y el convenio individual (docs/diseno-pasantias.md,
 * 6.9; anexos A y B, aprobados por la Procuraduría Síndica el 10-12-2026). Van
 * en ese orden porque el convenio cita el número de Quipux del oficio.
 */
export function ConvenioOficioPasantia({ pasantiaId }: { pasantiaId: number }) {
  const { data, isLoading, error, refetch } = useConvenioOficio(pasantiaId)

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!data}>
      {data && (
        <Stack gap="lg">
          <OficioAceptacion pasantiaId={pasantiaId} oficio={data.oficio} />
          <ConvenioIndividual pasantiaId={pasantiaId} faltan={data.convenio.faltan} />
        </Stack>
      )}
    </DataState>
  )
}

function OficioAceptacion({ pasantiaId, oficio }: { pasantiaId: number; oficio: ConvenioYOficio['oficio'] }) {
  const borrador = useDescargarDocumentoGenerado(pasantiaId, 'borradorOficio')
  const { destinatario: para } = oficio

  return (
    <Stack gap="sm">
      <SectionHeading title="Oficio de aceptación" />
      <Text size="sm" c="dimmed">
        Se numera y se firma en Quipux. Allí elija como destinatario a {para.nombre}, {para.cargo} de {para.institucion}, y
        pegue el asunto y el texto: Quipux pone el número, la fecha y la firma.
      </Text>
      <Faltan titulo="En el texto quedan rayas en lugar de" faltan={oficio.faltan} />
      <Group gap="xs" wrap="nowrap" align="flex-end">
        <TextInput
          label="Asunto"
          value={oficio.asunto}
          readOnly
          style={{ flex: 1, minWidth: 0 }}
          onFocus={(e) => e.currentTarget.select()}
        />
        <Copiar valor={oficio.asunto} etiqueta="Copiar" />
      </Group>
      <Textarea label="Texto" value={oficio.texto} readOnly autosize minRows={6} maxRows={16} />
      <Group gap="xs">
        <Copiar valor={oficio.texto} etiqueta="Copiar el texto" />
        <Button
          size="xs"
          variant="default"
          leftSection={<IconFileText size={14} />}
          loading={borrador.isPending}
          onClick={() => borrador.mutate()}
        >
          Borrador en PDF
        </Button>
      </Group>
      <Text size="xs" c="dimmed">
        {oficio.numero_quipux
          ? `Número de Quipux anotado: ${oficio.numero_quipux}.`
          : 'Cuando lo firme, anote el número de Quipux al corregir la práctica: el convenio lo cita.'}
        {' '}El oficio firmado se sube en Documentos.
      </Text>
    </Stack>
  )
}

function ConvenioIndividual({ pasantiaId, faltan }: { pasantiaId: number; faltan: string[] }) {
  const convenio = useDescargarDocumentoGenerado(pasantiaId, 'convenio')

  return (
    <Stack gap="sm">
      <SectionHeading title="Convenio individual" />
      <Text size="sm" c="dimmed">
        Se imprime en dos ejemplares y lo firman quien dirige Talento Humano, el estudiante y, si es menor de edad, su
        representante. El convenio firmado se sube en Documentos.
      </Text>
      <Faltan titulo="En el papel quedan rayas para llenar a mano" faltan={faltan} />
      <Group>
        <Button
          size="xs"
          variant="light"
          leftSection={<IconDownload size={14} />}
          loading={convenio.isPending}
          onClick={() => convenio.mutate()}
        >
          Descargar el convenio
        </Button>
      </Group>
    </Stack>
  )
}

function Faltan({ titulo, faltan }: { titulo: string; faltan: string[] }) {
  if (faltan.length === 0) return null

  return (
    <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title={titulo}>
      <List size="sm">{faltan.map((f) => <List.Item key={f}>{f}</List.Item>)}</List>
    </Alert>
  )
}

function Copiar({ valor, etiqueta }: { valor: string; etiqueta: string }) {
  return (
    <CopyButton value={valor}>
      {({ copied, copy }) => (
        <Button size="xs" variant="light" leftSection={copied ? <IconCheck size={14} /> : <IconCopy size={14} />} onClick={copy}>
          {copied ? 'Copiado' : etiqueta}
        </Button>
      )}
    </CopyButton>
  )
}

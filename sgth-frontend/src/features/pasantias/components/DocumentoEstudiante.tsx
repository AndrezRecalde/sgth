import { Alert, Button, Group, Paper, Stack, Text } from '@mantine/core'
import { IconCertificate, IconDownload } from '@tabler/icons-react'
import { SectionHeading } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { useDescargarDocumentoEstudiante } from '../hooks/useEnlaceEstudiante'
import type { AvanceEstudiante } from '../services/enlaceEstudianteService'

const SIN_CERRAR = ['por_iniciar', 'en_curso', 'por_cerrar']

/**
 * El certificado o la constancia, en el enlace del estudiante: lo que ya se
 * emitió, para descargar, o lo que le toca y falta emitir. Mientras la
 * pasantía sigue, solo avisa que aquí lo encontrará.
 */
export function DocumentoEstudiante({ codigo, avance }: { codigo: string; avance: AvanceEstudiante }) {
  const descargar = useDescargarDocumentoEstudiante(codigo)
  const { documento, documento_por_emitir: porEmitir } = avance

  if (documento) {
    return (
      <Paper withBorder radius="lg" p="lg">
        <Stack gap="sm">
          <SectionHeading title={documento.titulo} icon={<IconCertificate size={16} />} />
          <Group justify="space-between" gap="sm">
            <Text size="sm" c="dimmed">
              {documento.tipo === 'constancia' ? 'Emitida' : 'Emitido'} el {formatFecha(documento.emitido_en)} · Código{' '}
              {/* El código, entero en una línea: partido no se transcribe bien. */}
              <Text span ff="monospace" style={{ whiteSpace: 'nowrap' }}>{documento.codigo}</Text>
            </Text>
            <Button size="xs" variant="light" leftSection={<IconDownload size={14} />} loading={descargar.isPending} onClick={() => descargar.mutate()}>
              Descargar
            </Button>
          </Group>
          <Text size="xs" c="dimmed">
            Quien lo reciba puede comprobar que es auténtico con el código o el QR impreso.
          </Text>
        </Stack>
      </Paper>
    )
  }

  if (porEmitir) {
    return (
      <Alert variant="light" color={SEMANTIC_COLOR.info} icon={<IconCertificate size={18} />} title="Su documento está por emitirse">
        Le corresponde el documento «{porEmitir}». Cuando Talento Humano lo emita, podrá descargarlo aquí.
      </Alert>
    )
  }

  return SIN_CERRAR.includes(avance.situacion) ? (
    <Text size="sm" c="dimmed">
      Al terminar la pasantía, aquí podrá descargar su certificado de culminación o su constancia de horas.
    </Text>
  ) : null
}

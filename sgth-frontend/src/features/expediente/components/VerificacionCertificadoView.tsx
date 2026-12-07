'use client'

import { Alert, Center, Container, Paper, Skeleton, Stack, Text, Title } from '@mantine/core'
import { IconAlertTriangle, IconCircleCheck, IconClockExclamation, IconFileOff } from '@tabler/icons-react'
import { isAxiosError } from 'axios'
import { DetailList, SectionHeading, StatusBadge } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { useVerificacionCertificado } from '../hooks/useVerificacionCertificado'
import type { CertificadoVerificado } from '../services/verificacionCertificadoService'

interface Props {
  codigo: string
}

/**
 * Un estudiante extranjero se identifica con pasaporte: la página lo nombra
 * igual que el papel, que dice «con pasaporte N.º».
 */
function conPasaporte(certificado: CertificadoVerificado): boolean {
  return certificado.tipo === 'pasantia' && certificado.tipo_documento === 'pasaporte'
}

/** Lo que se coteja: del laboral, el puesto y el tiempo; de la pasantía, el período y las horas. */
function datosDe(certificado: CertificadoVerificado) {
  const propios = certificado.tipo === 'laboral'
    ? [
        { label: 'Puesto', value: certificado.puesto, ancho: true },
        { label: 'Unidad administrativa', value: certificado.unidad, ancho: true },
        {
          label: 'Tiempo de servicio',
          value: certificado.anios_servicio != null
            ? `${certificado.anios_servicio} ${certificado.anios_servicio === 1 ? 'año' : 'años'}`
            : null,
        },
        { label: 'Fecha de emisión', value: formatFecha(certificado.emitido_en) },
        { label: 'Válido hasta', value: formatFecha(certificado.vence_en) },
      ]
    : [
        { label: 'Modalidad', value: certificado.modalidad, ancho: true },
        { label: 'Unidad administrativa', value: certificado.unidad, ancho: true },
        { label: 'Período', value: `Del ${formatFecha(certificado.desde)} al ${formatFecha(certificado.hasta)}`, ancho: true },
        { label: 'Horas cumplidas', value: certificado.horas != null ? String(certificado.horas) : null },
        { label: 'Fecha de emisión', value: formatFecha(certificado.emitido_en) },
      ]

  return [
    { label: 'Nombre', value: certificado.nombre_completo, ancho: true },
    { label: conPasaporte(certificado) ? 'Pasaporte' : 'Cédula', value: certificado.cedula },
    { label: 'Código de verificación', value: certificado.codigo },
    ...propios,
    { label: 'Firmado por', value: certificado.firmante, ancho: true },
    { label: 'Cargo del firmante', value: certificado.firmante_cargo, ancho: true },
  ]
}

/**
 * Comprobación pública de un certificado laboral o del certificado de una
 * pasantía. Aquí llega quien recibió el papel —un banco, el IESS, la
 * institución educativa— siguiendo la dirección impresa en el pie.
 *
 * Enseña lo justo para cotejar contra el documento que tiene delante. La
 * cédula viene enmascarada del backend y la remuneración no viaja nunca, ni
 * cuando el certificado se emitió con ella. El de pasantía no vence.
 */
export function VerificacionCertificadoView({ codigo }: Props) {
  const { data: certificado, isLoading, error } = useVerificacionCertificado(codigo)

  // Solo un 404 dice que el certificado no salió de aquí. Un 429 —la ruta va
  // limitada a 10 consultas por minuto por IP— o un fallo de red no dicen nada
  // del documento, y presentarlos como «no encontrado» acusaría de falso a uno
  // auténtico.
  const estado = isAxiosError(error) ? error.response?.status : undefined
  const vencido = certificado?.tipo === 'laboral' && !certificado.vigente

  return (
    <Container size="sm" py="xl">
      <Stack gap="lg">
        <div>
          <Title order={1} size="h2">Verificación de certificado</Title>
          <Text size="sm" c="dimmed">
            GAD Provincial de Esmeraldas · Unidad de Administración del Talento Humano
          </Text>
        </div>

        {isLoading && <Skeleton height={280} radius="lg" />}

        {error && estado !== 404 && (
          <Alert
            variant="light"
            color="amber"
            icon={<IconAlertTriangle size={18} />}
            title="No se pudo comprobar ahora"
          >
            {estado === 429
              ? 'Se hicieron demasiadas consultas desde esta red. Espere un minuto y vuelva a cargar la página.'
              : 'El sistema no respondió. Intente de nuevo en unos minutos.'}
          </Alert>
        )}

        {estado === 404 && (
          <Alert
            variant="light"
            color="red"
            icon={<IconFileOff size={18} />}
            title="No se encontró este certificado"
          >
            Ningún certificado emitido por esta institución corresponde al código
            <Text span fw={600} ff="monospace"> {codigo}</Text>. Compruebe que lo
            transcribió completo; si el documento lo dice tal cual, no salió de aquí.
          </Alert>
        )}

        {certificado && (
          <Paper withBorder radius="lg" p="lg">
            <Stack gap="md">
              <Center>
                {!vencido ? (
                  <StatusBadge tone="success" size="lg">
                    <IconCircleCheck size={14} style={{ verticalAlign: 'middle' }} />
                    {certificado.tipo === 'laboral' ? ' Certificado auténtico y vigente' : ' Documento auténtico'}
                  </StatusBadge>
                ) : (
                  <StatusBadge tone="warning" size="lg">
                    <IconClockExclamation size={14} style={{ verticalAlign: 'middle' }} />
                    {' '}Auténtico, pero vencido
                  </StatusBadge>
                )}
              </Center>

              {certificado.tipo === 'laboral' && !certificado.vigente && (
                <Alert variant="light" color="amber">
                  Este certificado lo emitió esta institución, pero su vigencia
                  terminó el {formatFecha(certificado.vence_en)}. Solicite uno
                  nuevo si necesita información al día.
                </Alert>
              )}

              <SectionHeading title={certificado.documento} />

              <DetailList items={datosDe(certificado)} />

              <Text size="xs" c="dimmed">
                Los datos corresponden {certificado.tipo === 'laboral' ? 'al expediente' : 'a la pasantía'} en la fecha de emisión.{' '}
                {conPasaporte(certificado)
                  ? 'El pasaporte se muestra parcialmente: coteje los cuatro últimos caracteres'
                  : 'La cédula se muestra parcialmente: coteje los cuatro últimos dígitos'}{' '}
                con el documento en papel.
              </Text>
            </Stack>
          </Paper>
        )}
      </Stack>
    </Container>
  )
}

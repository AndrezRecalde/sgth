'use client'

import Link from 'next/link'
import { Alert, Anchor, List, Stack, Text } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { DetailList, SectionHeading } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { formatFecha } from '@/lib/fecha'
import type { EntregaDocumento } from '@/types/api'
import { QUE_SE_REVISA } from '../constants/documentosIdentidad'
import { avisosDeLaEntrega, nombreDelServidor } from './documentosPorValidar.columns'

interface Props {
  entrega: EntregaDocumento
}

/**
 * Al lado del documento, lo de la ficha con que se compara y lo que escribió
 * el servidor (diseño, 7.3). Si algo no coincide, la ficha se corrige antes
 * de validar (D4).
 */
export function DatosDeLaEntrega({ entrega }: Props) {
  const esCedula = entrega.tipo_documento === 'cedula_identidad'
  const avisos = avisosDeLaEntrega(entrega)

  return (
    <Stack gap="md">
      <div>
        <SectionHeading title="En la ficha" />
        <DetailList columnas={1} items={[
          { label: 'Nombres', value: nombreDelServidor(entrega) },
          { label: 'Cédula', value: entrega.servidor?.cedula ?? '—' },
          ...(esCedula
            ? [{ label: 'Estado civil', value: entrega.ficha?.estado_civil ?? '—' }]
            : [{ label: 'Papeleta actual', value: entrega.ficha?.numero_papeleta_votacion ?? '—' }]),
        ]} />
        {entrega.servidor && (
          <Anchor component={Link} href={ROUTES.SGTH.EXPEDIENTE_SERVIDOR(entrega.servidor.id)} target="_blank" size="xs">
            Abrir la ficha para corregirla
          </Anchor>
        )}
      </div>

      <div>
        <SectionHeading title="Lo que escribió" />
        <DetailList columnas={1} items={esCedula
          ? [{ label: 'Fecha de caducidad', value: formatFecha(entrega.fecha_vencimiento) }]
          : [
            { label: 'Presenta', value: entrega.tipo_certificado_etiqueta || '—' },
            { label: 'Número', value: entrega.numero_documento ?? 'No lo escribió' },
          ]} />
        <Text size="xs" c="dimmed" mt={4}>
          {entrega.campana ? `Campaña «${entrega.campana.nombre}»` : 'Fuera de campaña'} · llegó el {formatFecha(entrega.created_at)}
        </Text>
      </div>

      {avisos.map((aviso) => (
        <Alert key={aviso} variant="light" color="amber" p="xs" icon={<IconAlertTriangle size={16} />}>
          <Text size="xs">{aviso}</Text>
        </Alert>
      ))}

      <div>
        <SectionHeading title="Qué revisar" />
        <List size="sm" spacing={4}>
          {QUE_SE_REVISA[entrega.tipo_documento].map((p) => <List.Item key={p}>{p}</List.Item>)}
        </List>
      </div>
    </Stack>
  )
}

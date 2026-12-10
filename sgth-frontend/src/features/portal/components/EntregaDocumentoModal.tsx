'use client'

import { Alert, Checkbox, Radio, Stack, Text, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconInfoCircle } from '@tabler/icons-react'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { formatFecha, fromDateValue, hoyIso, toDateValue } from '@/lib/fecha'
import { OPCIONES_CERTIFICADO } from '../constants/misDocumentosIdentidad'
import { useMisDocumentosIdentidadMutations } from '../hooks/useMisDocumentosIdentidad'
import { entregaDocumentoSchema, type EntregaDocumentoFormData } from '../schemas/entregaDocumento.schema'
import type { PedidoDocumento } from '../services/misDocumentosIdentidadService'
import { CapturaDocumento } from './CapturaDocumento'
import { EjemplosDeFoto } from './EjemplosDeFoto'

interface Props {
  pedido: PedidoDocumento | null
  onClose: () => void
}

const CAMPOS = ['archivo', 'reverso', 'fecha_vencimiento', 'tipo_certificado', 'numero_documento'] as const

/**
 * Entregar la cédula o la papeleta que pide Talento Humano
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.3). Cada foto pasa por
 * la guía de captura; un PDF entra tal cual. Antes de enviar, el servidor
 * confirma que se lee.
 */
export function EntregaDocumentoModal({ pedido, onClose }: Props) {
  return pedido ? <Formulario key={`${pedido.tipo_documento}-${pedido.campana?.id ?? 'sin-campana'}`} pedido={pedido} onClose={onClose} /> : null
}

function Formulario({ pedido, onClose }: { pedido: PedidoDocumento; onClose: () => void }) {
  const contained = useContainedInput()
  const { entregar } = useMisDocumentosIdentidadMutations()
  const esCedula = pedido.tipo_documento === 'cedula_identidad'

  const { control, register, handleSubmit, setError, getValues, formState: { errors } } = useForm<EntregaDocumentoFormData>({
    resolver: zodResolver(entregaDocumentoSchema),
    defaultValues: {
      tipo_documento: pedido.tipo_documento, archivo: null, reverso: null,
      fecha_vencimiento: '', tipo_certificado: 'votacion', numero_documento: '', confirmo: false,
    },
  })
  const archivo = useWatch({ control, name: 'archivo' })

  // Las vistas previas son URL locales: se liberan al cerrar.
  const cerrar = () => {
    const { archivo: a, reverso: r } = getValues()
    for (const foto of [a, r]) if (foto?.url) URL.revokeObjectURL(foto.url)
    onClose()
  }

  const enviar = async (v: EntregaDocumentoFormData) => {
    if (!v.archivo) return
    const conReverso = esCedula && !v.archivo.esPdf
    try {
      await entregar.mutateAsync({
        tipo_documento:    v.tipo_documento,
        archivo:           v.archivo.archivo,
        reverso:           conReverso ? v.reverso?.archivo : null,
        fecha_vencimiento: esCedula ? v.fecha_vencimiento : undefined,
        tipo_certificado:  esCedula ? undefined : v.tipo_certificado,
        numero_documento:  esCedula ? null : v.numero_documento || null,
        medidas:           { archivo: v.archivo.medida, reverso: conReverso ? v.reverso?.medida : null },
      })
      cerrar()
    } catch (error) {
      const campos = erroresDeCampo(error)
      for (const c of CAMPOS) {
        if (campos?.[c]) setError(c, { type: 'server', message: campos[c] })
      }
    }
  }

  const rechazoPorFoto = /no se lee/i.test(pedido.entrega?.motivo_rechazo ?? '')

  return (
    <FormModal opened onClose={cerrar} title={`Subir su ${esCedula ? 'cédula' : 'papeleta de votación'}`}
      onSubmit={handleSubmit(enviar)} submitLabel="Enviar a Talento Humano" submitting={entregar.isPending}
      closeOnClickOutside={false}>
      <Stack gap="md">
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          {pedido.campana
            ? <>
              {pedido.campana.instrucciones || `Talento Humano la pide en «${pedido.campana.nombre}».`}{' '}
              Puede subirla hasta el {formatFecha(pedido.campana.cierra_el)}.
            </>
            : `${pedido.fuera_de_campana?.mensaje ?? ''} Súbala aquí y Talento Humano la revisará.`}
        </Alert>

        <EjemplosDeFoto abierto={rechazoPorFoto} />

        <Controller name="archivo" control={control} render={({ field }) => (
          <CapturaDocumento etiqueta={esCedula ? 'Frente de la cédula' : 'Papeleta'} documento={pedido.tipo_documento}
            admitePdf nombre={esCedula ? 'cedula-frente' : 'papeleta'} valor={field.value} onChange={field.onChange}
            error={errors.archivo?.message} />
        )} />

        {esCedula && (archivo?.esPdf
          ? <Text size="sm" c="dimmed">El PDF debe traer las dos caras de la cédula.</Text>
          : (
            <Controller name="reverso" control={control} render={({ field }) => (
              <CapturaDocumento etiqueta="Reverso de la cédula" documento="cedula_identidad" admitePdf={false}
                nombre="cedula-reverso" valor={field.value} onChange={field.onChange} error={errors.reverso?.message} />
            )} />
          ))}

        {esCedula ? (
          <Controller name="fecha_vencimiento" control={control} render={({ field }) => (
            <DatePickerInput label="Fecha de caducidad" description="La que trae su cédula." withAsterisk
              valueFormat="DD/MM/YYYY" minDate={toDateValue(hoyIso()) ?? undefined} error={errors.fecha_vencimiento?.message}
              {...contained} value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValue(d))} />
          )} />
        ) : (
          <>
            <Controller name="tipo_certificado" control={control} render={({ field }) => (
              <Radio.Group label="¿Qué presenta?" withAsterisk value={field.value} onChange={field.onChange}
                error={errors.tipo_certificado?.message}>
                <Stack gap="xs" mt="xs">
                  {OPCIONES_CERTIFICADO.map((o) => <Radio key={o.value} value={o.value} label={o.label} />)}
                </Stack>
              </Radio.Group>
            )} />
            <TextInput label="Número del documento (opcional)" error={errors.numero_documento?.message}
              {...contained} {...register('numero_documento')} />
          </>
        )}

        <Controller name="confirmo" control={control} render={({ field }) => (
          <Checkbox checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)}
            label={archivo?.esPdf ? 'Revisé el archivo: se leen bien el número y los nombres.' : 'Revisé las fotos: se leen bien el número y los nombres.'}
            error={errors.confirmo?.message} />
        )} />
      </Stack>
    </FormModal>
  )
}

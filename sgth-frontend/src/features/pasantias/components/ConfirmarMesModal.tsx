'use client'

import { useState } from 'react'
import { FileInput, Stack, Text, Textarea } from '@mantine/core'
import { FormModal, notificar } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { useConfirmarMes } from '../hooks/useSeguimiento'
import type { Excepcion, MesAsistencia } from '../services/tiposPasantia'
import { diaMes, excepcionesDe, textoFaltas, totalesDelMes } from '../utils/asistenciaMes'
import { CalendarioMes } from './CalendarioMes'

interface Props {
  pasantiaId: number
  mes: MesAsistencia
  horasDiarias: number
  onClose: () => void
}

/**
 * Confirma un mes con la hoja de firmas (docs/diseno-pasantias.md, 6.5;
 * decisión del 2026-12-04). Los días del horario cuentan como asistidos: se
 * anota solo lo distinto, y la hoja escaneada queda como respaldo.
 */
export function ConfirmarMesModal({ pasantiaId, mes, horasDiarias, onClose }: Props) {
  const contained = useContainedInput()
  const confirmar = useConfirmarMes(pasantiaId)
  const [excepciones, setExcepciones] = useState<Record<string, Excepcion>>(() => excepcionesDe(mes))
  const [actividades, setActividades] = useState(mes.actividades ?? '')
  const [archivo, setArchivo] = useState<File | null>(null)
  const [errores, setErrores] = useState<{ dias: Record<string, string>; archivo?: string }>({ dias: {} })
  const t = totalesDelMes(mes.dias, excepciones, horasDiarias)

  const cambiar = (fecha: string, excepcion: Excepcion | null) => {
    setExcepciones(({ [fecha]: _anterior, ...resto }) => (excepcion ? { ...resto, [fecha]: excepcion } : resto))
    setErrores(({ dias: { [fecha]: _error, ...dias }, archivo: a }) => ({ dias, archivo: a }))
  }

  const enviar = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    if (!archivo && !mes.hoja) return setErrores((x) => ({ ...x, archivo: 'Suba la hoja de control firmada del mes, escaneada' }))

    confirmar
      .mutateAsync({ mes: mes.mes, datos: { excepciones, actividades: actividades.trim() || null, archivo } })
      .then(onClose)
      .catch((error) => {
        const campos = erroresDeCampo(error) ?? {}
        const dias: Record<string, string> = {}
        const sueltos: string[] = []
        for (const [campo, mensaje] of Object.entries(campos)) {
          if (campo.startsWith('excepciones.')) dias[campo.slice('excepciones.'.length)] = mensaje
          else if (campo !== 'archivo') sueltos.push(mensaje)
        }
        setErrores({ dias, archivo: campos.archivo })
        if (sueltos.length) notificar.error('No se pudo confirmar el mes', sueltos.join(' '))
      })
  }

  const faltas = t.justificadas + t.injustificadas

  return (
    <FormModal
      opened
      onClose={onClose}
      title={`${mes.confirmado ? 'Corregir' : 'Confirmar'} ${mes.etiqueta}`}
      onSubmit={enviar}
      submitLabel={mes.confirmado ? 'Guardar cambios' : 'Confirmar el mes'}
      submitting={confirmar.isPending}
      size="lg"
    >
      <Stack gap="sm">
        <Text size="sm" c="dimmed">
          Del {diaMes(mes.desde)} al {diaMes(mes.hasta)}. Los días del horario cuentan como asistidos con {horasDiarias} horas:
          toque un día para anotar una falta u otras horas, como dice la hoja firmada.
        </Text>

        <CalendarioMes
          dias={mes.dias}
          excepciones={excepciones}
          horasDiarias={horasDiarias}
          editable
          errores={errores.dias}
          onCambiar={cambiar}
        />

        <Text size="sm" fw={500} c={t.porcentaje !== null && t.porcentaje < 80 ? SEMANTIC_COLOR.danger : undefined}>
          {t.asistidos} de {t.programados} días · {t.horas} horas
          {faltas > 0 && ` · ${textoFaltas(t.justificadas, t.injustificadas)}`}
          {t.porcentaje !== null && ` · ${t.porcentaje} %`}
        </Text>

        <FileInput
          label="Hoja de control firmada, escaneada"
          placeholder={mes.hoja ? `Ya está: ${mes.hoja.nombre}. Elija otra para reemplazarla` : 'PDF o imagen, hasta 10 MB'}
          accept="application/pdf,image/jpeg,image/png"
          clearable
          withAsterisk={!mes.hoja}
          error={errores.archivo}
          {...contained}
          value={archivo}
          onChange={(f) => { setArchivo(f); setErrores((x) => ({ ...x, archivo: undefined })) }}
        />
        <Textarea
          label="Actividades del mes"
          placeholder="Opcional: lo principal que hizo"
          autosize
          minRows={2}
          maxLength={2000}
          {...contained}
          value={actividades}
          onChange={(e) => setActividades(e.currentTarget.value)}
        />
      </Stack>
    </FormModal>
  )
}

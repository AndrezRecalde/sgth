'use client'

import { useState } from 'react'
import { Button, Group, Stack, Text } from '@mantine/core'
import { IconCash, IconCheck, IconReceiptRefund } from '@tabler/icons-react'
import { confirmar } from '@/components/ui'
import { usePagosDeLaSalida } from '../hooks/useDesvinculaciones'
import type { PasoDeLaDesvinculacion } from '../services/desvinculacionService'
import { IndemnizacionModal } from './IndemnizacionModal'
import { DevolucionIndemnizacionModal } from './DevolucionIndemnizacionModal'

/**
 * Lo que trae la salida, en su paso de la desvinculación (fase 7.4b): los días
 * de vacaciones no gozadas y su confirmación, el registro de la indemnización
 * que pagó Financiero y la devolución que levanta la prohibición de reingreso.
 * Sin montos calculados (2026-10-20): los valores los calcula Financiero.
 */
export function PagoDeLaSalida({
  desvinculacionId, paso, esDirector, abierta, bienesPendientes,
}: {
  desvinculacionId: number
  paso: PasoDeLaDesvinculacion
  esDirector: boolean
  abierta: boolean
  /** Lo que dice el paso de los bienes si sigue pendiente: se avisa al confirmar la liquidación (D9). */
  bienesPendientes?: string | null
}) {
  if (paso.paso === 'vacaciones' && paso.liquidacion) {
    return <Vacaciones desvinculacionId={desvinculacionId} paso={paso} puede={esDirector && abierta} bienesPendientes={bienesPendientes} />
  }
  if (paso.paso === 'indemnizacion' && paso.indemnizacion && paso.estado === 'pendiente') {
    return <Indemnizacion desvinculacionId={desvinculacionId} paso={paso} puede={esDirector && abierta} />
  }
  if (paso.paso === 'reingreso' && paso.reingreso?.prohibido) {
    return <Devolucion desvinculacionId={desvinculacionId} />
  }

  return null
}

function numero(v: number): string {
  return v.toLocaleString('es-EC', { maximumFractionDigits: 2 })
}

function Vacaciones({ desvinculacionId, paso, puede, bienesPendientes }: {
  desvinculacionId: number
  paso: PasoDeLaDesvinculacion
  puede: boolean
  bienesPendientes?: string | null
}) {
  const { confirmar: confirmarLiquidacion } = usePagosDeLaSalida(desvinculacionId)
  const l = paso.liquidacion!
  const p = l.proporcional

  return (
    <Stack gap={2}>
      {l.periodos.map((x) => (
        <Text key={x.anio} size="xs">Saldo de {x.anio}: {numero(x.dias)} días</Text>
      ))}
      <Text size="xs">
        De {p.anio}: {numero(p.generados)} días × {p.trabajados}/{p.dias_del_anio} trabajados = {numero(p.ganados)} ganados,
        menos {numero(p.utilizados)} gozados: {numero(p.dias)} días
      </Text>
      <Text size="xs">
        Total {numero(l.total)} días{l.tope !== null && l.total > l.tope ? `, con el tope de ${numero(l.tope)}` : ''}:
        {' '}<b>{numero(l.dias)} días</b>. Su valor lo calcula Financiero.
      </Text>
      {!paso.confirmada && paso.estado === 'pendiente' && (
        <Group mt={4}>
          <Button
            size="compact-xs"
            variant="light"
            leftSection={<IconCheck size={14} />}
            disabled={!puede}
            title={puede ? undefined : 'La confirma el Director de Talento Humano'}
            loading={confirmarLiquidacion.isPending}
            onClick={() => confirmar({
              title: 'Confirmar los días',
              // En línea: `confirmar` pinta el mensaje dentro de un párrafo.
              message: (
                <>
                  Se confirman {numero(l.dias)} días: quedan congelados y llegan a Financiero en las novedades del mes de la salida.
                  {/* La liquidación no espera la devolución, pero el Director
                      lo sabe antes de confirmar (D9, TH y Financiero, 2026-12-02). */}
                  {bienesPendientes && (
                    <>
                      <br /><br />
                      <Text span size="sm" c="amber">
                        Quedan bienes sin devolver: {bienesPendientes} La liquidación no los espera; se siguen
                        recibiendo en su paso.
                      </Text>
                    </>
                  )}
                </>
              ),
              confirmLabel: 'Confirmar',
              onConfirm: () => confirmarLiquidacion.mutate(),
            })}
          >
            Confirmar los días
          </Button>
        </Group>
      )}
    </Stack>
  )
}

/**
 * El registro de la indemnización, en su modal con esquema (regla 07). Iba en
 * línea dentro del paso: tres campos de 30 px sin asterisco y el botón gris
 * hasta escribir tres caracteres en la resolución, sin decir por qué.
 */
function Indemnizacion({ desvinculacionId, paso, puede }: { desvinculacionId: number; paso: PasoDeLaDesvinculacion; puede: boolean }) {
  const [abierto, setAbierto] = useState(false)

  if (!puede) {
    return <Text size="xs" c="dimmed">La registra el Director de Talento Humano.</Text>
  }

  return (
    <>
      <Group mt={4}>
        <Button size="compact-xs" variant="light" leftSection={<IconCash size={14} />} onClick={() => setAbierto(true)}>
          Registrar la indemnización
        </Button>
      </Group>
      <IndemnizacionModal
        opened={abierto}
        onClose={() => setAbierto(false)}
        desvinculacionId={desvinculacionId}
        conceptos={paso.indemnizacion!.conceptos}
      />
    </>
  )
}

function Devolucion({ desvinculacionId }: { desvinculacionId: number }) {
  const [abierto, setAbierto] = useState(false)

  return (
    <>
      <Group mt={4}>
        <Button size="compact-xs" variant="light" leftSection={<IconReceiptRefund size={14} />} onClick={() => setAbierto(true)}>
          Registrar la devolución de la indemnización
        </Button>
      </Group>
      <DevolucionIndemnizacionModal opened={abierto} onClose={() => setAbierto(false)} desvinculacionId={desvinculacionId} />
    </>
  )
}

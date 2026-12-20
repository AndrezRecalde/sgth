import { useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { escalarProveedorSchema, type EscalarProveedorFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'
import { useContratosParaEscalar } from './useProveedorTicket'

const INICIALES: EscalarProveedorFormData = { contrato_vigencia_id: null, diagnostico: '', con_equipo: true, bien_informatico_id: null }

/**
 * El formulario de escalar al proveedor, con sus contratos. El del equipo
 * viene elegido (§4.2) en cuanto llega la lista: `values` lo carga sin un
 * efecto, y `keepDirtyValues` no le borra a quien ya eligió otro contrato o
 * escribió el diagnóstico. No se propone si venció o si su administrador no
 * recibiría el aviso: lo dice el bloque «Contrato del equipo».
 *
 * Si el ticket no tiene equipo, el que se elige en el formulario
 * (`elegirEquipo`, en el manejador del campo) pide otra vez la lista, con su
 * contrato (observación del 2026-12-20). El contrato del equipo anterior se
 * vacía con `resetField`, y llega el del nuevo. Para eso `keepDefaultValues`:
 * sin él, `values` pasaba a ser el valor inicial y `resetField` volvía al
 * contrato del equipo anterior.
 *
 * Hay `values` con cada lista que llega, también sin contrato que proponer
 * (vacío), y con el equipo: RHF no vuelve a cargar unos iguales a los
 * últimos, y de 002105 a 002104 y de vuelta a 002105 no se proponía otra vez.
 */
export function useEscalarAlProveedor(ticket: Ticket, activo: boolean) {
  const conEquipo = ticket.bien !== null && ticket.bien !== undefined
  const [equipoElegido, setEquipoElegido] = useState<number | null>(null)
  const consulta = useContratosParaEscalar(ticket.id, conEquipo ? null : equipoElegido, activo)
  const contratos = useMemo(() => consulta.data ?? [], [consulta.data])
  const delEquipo = contratos.find((c) => c.cubre_el_equipo) ?? null
  const sugerido = delEquipo && delEquipo.vigente && !delEquipo.aviso_administrador ? delEquipo.id : undefined

  const bienElegido = conEquipo ? null : equipoElegido
  const cargada = consulta.data !== undefined
  const valores = useMemo<EscalarProveedorFormData | undefined>(
    () => (cargada ? { ...INICIALES, contrato_vigencia_id: sugerido ?? null, con_equipo: conEquipo, bien_informatico_id: bienElegido } : undefined),
    [cargada, sugerido, conEquipo, bienElegido],
  )
  const form = useForm<EscalarProveedorFormData>({
    resolver: zodResolver(escalarProveedorSchema),
    // El contrato, vacío: lo elige quien escala, o llega el del equipo.
    defaultValues: { ...INICIALES, con_equipo: conEquipo },
    values: valores,
    resetOptions: { keepDirtyValues: true, keepDefaultValues: true },
  })

  const elegirEquipo = (id: number | null) => {
    setEquipoElegido(id)
    form.resetField('contrato_vigencia_id')
  }

  return {
    form,
    contratos,
    delEquipo,
    // Con un equipo a la vista: el del ticket, o el que se eligió.
    hayEquipo: conEquipo || equipoElegido !== null,
    cargando: consulta.isLoading,
    elegirEquipo,
  }
}

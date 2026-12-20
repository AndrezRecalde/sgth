import { useMemo } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { escalarProveedorSchema, type EscalarProveedorFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'
import { useContratosParaEscalar } from './useProveedorTicket'

/**
 * El formulario de escalar al proveedor, con sus contratos. El del equipo
 * viene elegido (§4.2) en cuanto llega la lista: `values` lo carga sin un
 * efecto, y `keepDirtyValues` no le borra a quien ya escribió el diagnóstico.
 * Uno cuyo administrador no recibiría el aviso no se propone.
 */
export function useEscalarAlProveedor(ticket: Ticket, activo: boolean) {
  const consulta = useContratosParaEscalar(ticket.id, activo)
  const contratos = useMemo(() => consulta.data ?? [], [consulta.data])
  const sugerido = contratos.find((c) => c.cubre_el_equipo && !c.aviso_administrador)?.id
  const conEquipo = ticket.bien !== null && ticket.bien !== undefined

  const valores = useMemo<EscalarProveedorFormData | undefined>(
    () => (sugerido ? { contrato_vigencia_id: sugerido, diagnostico: '', con_equipo: conEquipo, bien_informatico_id: null } : undefined),
    [sugerido, conEquipo],
  )
  const form = useForm<EscalarProveedorFormData>({
    resolver: zodResolver(escalarProveedorSchema),
    // `contrato_vigencia_id` se omite: lo elige quien escala, o llega el del equipo.
    defaultValues: { diagnostico: '', con_equipo: conEquipo, bien_informatico_id: null },
    values: valores,
    resetOptions: { keepDirtyValues: true },
  })

  return { form, contratos, cargando: consulta.isLoading }
}

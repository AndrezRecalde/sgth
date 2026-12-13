import type { Campania } from '../services/campaniasService'

/** Dónde: el lugar (y la unidad); la del proveedor sin lugar recorre todo su contrato. */
export function lugarDeCampania(c: Campania): string {
  const lugar = c.ubicacion ?? (c.realizado_por === 'proveedor' ? 'Todas las ubicaciones del contrato' : '—')
  return c.unidad ? `${lugar} · ${c.unidad}` : lugar
}

/** Los nombres de los técnicos asignados, en el orden en que se eligieron. */
export function tecnicosDeCampania(c: Campania): string {
  return c.tecnicos.map((t) => t.nombre).join(', ')
}

/** Quién la hace: los técnicos de TIC o la empresa del contrato (con los técnicos que acompañan, si los hay). */
export function quienHaceCampania(c: Campania): { principal: string; detalle: string | null } {
  const tecnicos = tecnicosDeCampania(c)
  if (c.realizado_por !== 'proveedor') return { principal: tecnicos || '—', detalle: null }

  return {
    principal: c.proveedor ?? 'Proveedor de la vigencia',
    detalle: `Contrato ${c.contrato ?? ''}${tecnicos ? ` · ${c.tecnicos.length === 1 ? 'acompaña' : 'acompañan'} ${tecnicos}` : ''}`,
  }
}

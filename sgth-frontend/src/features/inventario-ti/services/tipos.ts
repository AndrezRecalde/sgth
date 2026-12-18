/**
 * Los tipos del inventario de TIC, escritos a partir de los recursos del
 * backend (`app/Http/Resources/InventarioTi`). Scramble no infiere bien las
 * llaves ni los booleanos (ver `types/api.ts`), así que se declaran aquí.
 * Los de la baja van en `tiposBaja.ts`.
 */

import type { BajaBien, BajaVigente } from './tiposBaja'

export type EstadoBien =
  | 'en_uso' | 'disponible' | 'en_mantenimiento' | 'en_garantia' | 'dado_de_baja' | 'extraviado'

export type CondicionFisica = 'bueno' | 'regular' | 'malo'

type Ref = { id: number; nombre: string }

/** `BienInformaticoResource`. */
export type BienInformatico = {
  id: number
  codigo_institucional: string
  codigo_anterior: string | null
  codigo_qr: string | null
  numero_serie: string | null
  modelo: string | null
  tipo_bien_id: number
  subtipo_bien_id: number | null
  marca_id: number
  origen_bien_id: number | null
  ubicacion_id: number | null
  unidad_administrativa_id: number | null
  contrato_vigencia_id: number | null
  bien_padre_id: number | null
  estado_operativo: EstadoBien
  estado_etiqueta: string
  condicion_fisica: CondicionFisica
  fecha_compra: string | null
  fecha_fin_vida_util: string | null
  vida_util_cumplida: boolean
  nombre_red: string | null
  usuario_dominio: string | null
  direccion_ip: string | null
  prestable: boolean
  caracteristicas_tecnicas: Record<string, string> | null
  observaciones: string | null
  componentes_count: number
  tipo?: Ref & { ficha?: FichaTipo }
  subtipo?: Ref | null
  marca?: Ref
  ubicacion?: { id: number; sede: string; piso: string | null; nombre: string } | null
  contrato_vigencia?: { id: number; proceso: string; fecha_fin: string | null } | null
  origen?: { id: number; tipo_origen: string; entidad_origen: string; identificador_documento: string | null } | null
  custodio: { asignacion_id: number; desde: string | null; servidor_id: number; cedula: string; nombre: string } | null
  unidad: { id: number; nombre: string; acronimo: string | null } | null
  padre?: { id: number; codigo_institucional: string; modelo: string | null; tipo: string | null } | null
  componentes?: { id: number; codigo_institucional: string; modelo: string | null; tipo: string | null; estado_operativo: EstadoBien }[]
  /** La baja propuesta o aprobada (fase 1.6); solo en la ficha. */
  baja?: BajaVigente | null
}

/** Lo que se envía al registrar o corregir un equipo. */
export type GuardarBienData = {
  /** Solo al registrar desde una constatación: la marca como «Registrado en sitio» (D5). */
  constatacion_alta_id?: number
  codigo_institucional: string
  codigo_anterior: string | null
  numero_serie: string | null
  tipo_bien_id: number
  subtipo_bien_id: number | null
  marca_id: number
  modelo: string | null
  fecha_compra: string | null
  ubicacion_id: number | null
  unidad_administrativa_id: number | null
  nombre_red: string | null
  usuario_dominio: string | null
  direccion_ip: string | null
  bien_padre_id: number | null
  contrato_vigencia_id: number | null
  prestable: boolean
  condicion_fisica: CondicionFisica
  estado_operativo?: EstadoBien
  caracteristicas_tecnicas: Record<string, string> | null
  observaciones: string | null
  /** Solo al registrar: la entrega en custodia en la misma operación (2026-12-17). */
  custodia?: {
    servidor_id: number
    usuario_servidor_id: number | null
    fecha_asignacion: string
    memorando_numero: string | null
    observaciones: string | null
  }
}

export type FiltrosBienes = {
  search?: string
  tipo_bien_id?: number
  marca_id?: number
  ubicacion_id?: number
  unidad_administrativa_id?: number
  contrato_vigencia_id?: number
  estado_operativo?: EstadoBien
  condicion_fisica?: CondicionFisica
  prestable?: boolean
  sin_custodio?: boolean
  solo_principales?: boolean
}

export type Opcion<T extends string = string> = { valor: T; etiqueta: string }

/** `GET /inventario/catalogos`: lo que necesita el formulario de un equipo. */
export type CatalogosInventario = {
  tipos: { id: number; nombre: string; anios_vida_util: number; ficha: FichaTipo; subtipos: { id: number; tipo_bien_id: number; nombre: string }[] }[]
  marcas: Ref[]
  ubicaciones: { id: number; sede: string; piso: string | null }[]
  contratos: { id: number; proceso: string; fecha_inicio: string | null; fecha_fin: string | null }[]
  estados: Opcion<EstadoBien>[]
  condiciones: Opcion<CondicionFisica>[]
}

// ── Configuración ──────────────────────────────────────────────

/** Qué características pide un tipo en su ficha (`FichaTipoBien`, 5.3). */
export type FichaTipo = 'computador' | 'impresora' | 'monitor' | 'escaner' | 'general'

export type TipoBien = {
  id: number
  nombre: string
  anios_vida_util: number
  ficha: FichaTipo
  bienes_count: number | null
  subtipos?: { id: number; tipo_bien_id: number; nombre: string }[]
}

export type Marca = { id: number; nombre: string; bienes_count: number | null }

export type Ubicacion = {
  id: number
  sede: string
  piso: string | null
  nombre: string
  descripcion: string | null
  bienes_count: number | null
}

export type VentanaCronograma = { id?: number; fecha_desde: string; fecha_hasta: string; descripcion: string | null }

/** `App\Enums\TipoContrato`: el procedimiento de contratación (2026-12-18). */
export type TipoContrato = 'subasta_inversa_electronica' | 'infima_cuantia' | 'regimen_especial'

export type ContratoVigencia = {
  id: number
  proceso: string
  /** Nulo en los contratos de antes del 2026-12-18, hasta que los editen. */
  tipo_contrato: TipoContrato | null
  tipo_contrato_etiqueta: string | null
  proveedor: string | null
  objeto: string | null
  administrador_id: number | null
  fecha_inicio: string | null
  fecha_fin: string | null
  vigente: boolean
  observaciones: string | null
  bienes_count: number | null
  /** El PDF del contrato, si se subió; se abre por su ruta. */
  archivo: { nombre: string; subido_en: string | null } | null
  administrador?: { id: number; cedula: string; nombre: string } | null
  cronograma?: VentanaCronograma[]
}

type Persona = { id: number; cedula: string; nombre: string }

/** `AsignacionBienResource`: una custodia. */
export type Asignacion = {
  id: number
  bien_informatico_id: number
  servidor_id: number
  usuario_servidor_id: number | null
  fecha_asignacion: string | null
  fecha_devolucion: string | null
  vigente: boolean
  motivo: 'entrega' | 'traspaso'
  observaciones: string | null
  memorando_numero: string | null
  tiene_memorando_pdf: boolean
  memorando_nombre: string | null
  soporte_anterior: string | null
  custodio?: Persona | null
  unidad?: { id: number; nombre: string; acronimo: string | null } | null
  usuario?: Persona | null
  custodio_anterior?: Persona | null
  registrada_por?: string | null
  bien?: {
    id: number
    codigo_institucional: string
    tipo: string | null
    subtipo: string | null
    marca: string | null
    modelo: string | null
    ubicacion: string | null
  } | null
}

/** Entregar o traspasar: los mismos datos (el equipo, solo al entregar). */
export type EntregaData = {
  bien_informatico_id?: number
  servidor_id: number
  usuario_servidor_id: number | null
  fecha_asignacion: string
  memorando_numero: string | null
  observaciones: string | null
  /** Dónde queda el equipo; sin cambio, sigue donde estaba. */
  ubicacion_id?: number | null
}

export type DevolucionData = {
  fecha_devolucion: string
  observaciones: string | null
}

/** `GET /inventario/bienes/{id}/historial`. */
export type HistorialBien = {
  asignaciones: Asignacion[]
  mantenimientos: Mantenimiento[]
  bajas: BajaBien[]
  /** Cada cambio de ubicación, el último primero. */
  ubicaciones: MovimientoUbicacion[]
}

export type MovimientoUbicacion = {
  id: number
  fecha: string
  anterior: string | null
  nueva: string | null
  motivo: string
  detalle: string | null
  registrado_por: string | null
}

export type TipoMantenimiento = 'preventivo' | 'correctivo' | 'repotenciacion'

/** `MantenimientoBienResource`. Los del Excel de TIC no tienen fecha. */
export type Mantenimiento = {
  id: number
  bien_informatico_id: number
  ticket_id: number | null
  tipo_mantenimiento: TipoMantenimiento
  tipo_etiqueta: string
  realizado_por: 'tic' | 'proveedor'
  fecha_mantenimiento: string | null
  descripcion: string
  costo: number
  /** El número de soporte del sistema antiguo (D1). */
  soporte_anterior: string | null
  anulado: boolean
  anulado_en: string | null
  motivo_anulacion: string | null
  /** Salió de una campaña de preventivo (2026-12-14). */
  de_campania: boolean
  /** Quien lo ve lo puede anular: el jefe y el coordinador, cualquiera; el técnico, el suelto que registró él. */
  puede_anular: boolean
  tecnico?: { id: number; nombre: string } | null
  contrato_vigencia?: { id: number; proceso: string; proveedor: string | null } | null
  registrado_por?: string | null
  anulado_por?: string | null
  bien?: { id: number; codigo_institucional: string; tipo: string | null; marca: string | null; modelo: string | null } | null
}

export type RegistrarMantenimientoData = {
  bien_informatico_id: number
  tipo_mantenimiento: TipoMantenimiento
  realizado_por: 'tic' | 'proveedor'
  contrato_vigencia_id: number | null
  fecha_mantenimiento: string
  tecnico_id: number | null
  descripcion: string
  costo: number
  /** En qué estado queda el equipo; «disponible» es «vuelve al servicio». */
  estado_equipo: EstadoBien | null
  /** «Es del ticket…» (2026-12-15): el del equipo que se resolvió sin mantenimiento. */
  ticket_id: number | null
}

/**
 * El ticket del equipo resuelto o cerrado en los últimos 7 días (2026-12-15),
 * para el aviso de «Registrar mantenimiento». `mantenimiento` es el tipo del
 * que ya dejó, o null si se resolvió sin él.
 */
export type TicketRecienteEquipo = {
  id: number
  folio: string
  resuelto_en: string
  /** El código del equipo, para nombrarlo en el aviso. */
  equipo: string | null
  mantenimiento: string | null
  /** Quien lo ve puede abrir ese ticket: el técnico, solo los que tiene asignados. */
  puede_ver: boolean
}

export type FiltrosMantenimientos = {
  search?: string
  tipo_mantenimiento?: TipoMantenimiento
  realizado_por?: 'tic' | 'proveedor'
  incluir_anulados?: boolean
}

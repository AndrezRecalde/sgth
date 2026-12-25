// ============================================
// TIPOS DEL API — SGTH GAD Esmeraldas
// ============================================
// Generado automáticamente desde openapi.yaml
// NO editar manualmente los tipos marcados con ←AUTO
//
// Para regenerar ejecutar:
// cd sgth-backend
// php artisan scramble:export --path=storage/app/openapi.yaml
// copy storage\app\openapi.yaml ..\sgth-frontend\openapi.yaml
// cd ..\sgth-frontend
// npm run types:generate
// ============================================

import type { components, operations } from './api.generated'
import type { RegimenServidor } from '@/lib/regimen'
import type { UsuarioAuth } from '@/store/auth.store'

export type { components, paths, operations } from './api.generated'

// ── Respuesta estándar del API ───────────────
export type ApiResponse<T = unknown, M = unknown> = {
  exito: boolean
  mensaje: string
  datos: T
  /** Datos que acompañan a la respuesta sin formar parte del recurso —por
   *  ejemplo los totales por estado de un listado paginado. Casi siempre null. */
  meta?: M | null
  errores?: Record<string, string[]>
}

// ── Paginación ───────────────────────────────
export type PaginatedResponse<T> = {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number
  to: number
}

// ── Auth ─────────────────────────────────────
export type LoginRequest = {
  usuario: string
  contrasena: string
}

// El login devuelve el mismo usuario que `auth/perfil`: es lo que se guarda en
// el store tal cual.
export type LoginResponse = {
  primer_login: boolean
  usuario: UsuarioAuth
}
export type CambiarContrasenaRequest = components['schemas']['CambiarContrasenaRequest']

// ── Geografía ────────────────────────────────
// Provincia no tiene schema en OpenAPI — definido manualmente
export type Provincia = {
  id: number
  nombre: string
  codigo: string
  cantones?: Canton[]
}
export type Canton = components['schemas']['Canton']

// ── Estructura ───────────────────────────────
export type UnidadAdministrativa = Omit<
  components['schemas']['UnidadAdministrativaResource'],
  'id' | 'codigo' | 'nombre' | 'acronimo' | 'descripcion' | 'nivel' | 'estado' | 'unidad_padre_id' | 'puestos_count'
> & {
  id: number
  codigo?: string
  nombre?: string
  acronimo?: string
  descripcion?: string
  nivel?: number
  estado?: boolean
  unidad_padre_id?: number | null
  puestos_count?: number
}
export type Puesto               = components['schemas']['PuestoResource']
export type TipoUnidad           = components['schemas']['TipoUnidad']
export type ExtensionTelefonica  = components['schemas']['ExtensionTelefonicaResource']

// El perfil del puesto que pide la evaluación del desempeño (FOR-02).
export type PuestoActividad      = components['schemas']['PuestoActividad']
export type FrecuenciaActividad  = components['schemas']['FrecuenciaActividad']
export type Competencia          = components['schemas']['CompetenciaResource']
export type TipoCompetencia      = components['schemas']['TipoCompetencia']
export type NivelCompetencia     = components['schemas']['NivelCompetencia']
export type PuestoCompetencia    = components['schemas']['PuestoCompetenciaResource']

// ── Expediente ───────────────────────────────
export type Servidor                       = components['schemas']['ServidorResource']
/**
 * El que devuelve el buscador de los formularios: lo justo para elegir a una
 * persona. Lo del vínculo (`contrato_vigente`, `puesto`, `pendiente_vinculacion`,
 * `ultimo_nombramiento`) solo llega a Talento Humano.
 */
export type ServidorBusqueda               = components['schemas']['ServidorBusquedaResource']
export type ContratoServidor               = components['schemas']['ContratoServidor']
export type DiscapacidadServidor           = components['schemas']['DiscapacidadServidor']
export type EnfermedadCatastroficaServidor = components['schemas']['EnfermedadCatastroficaServidor']
export type CuentaBancariaServidor         = components['schemas']['CuentaBancariaServidor']
export type EntidadFinanciera = {
  id:         number
  nombre:     string
  tipo?:      string
  codigo_bce?: string | null
  estado?:    boolean
}

// ── Viáticos ──────────────────────────────
export type Viatico = components['schemas']['Viatico']
export type LiquidacionViatico =
  components['schemas']['LiquidacionViatico']
export type FacturaViatico =
  components['schemas']['FacturaViatico']
export type AutorizacionVuelo =
  components['schemas']['AutorizacionVueloResource']

// Nuevos tipos del rediseño
export type TramoViatico = {
  id:                    number
  viatico_id:            number
  orden:                 number
  tipo_tramo?:           'ida' | 'destino' | 'escala' | 'regreso' | null
  origen_tipo:           'nacional' | 'internacional'
  origen_provincia_id?:  number | null
  origen_canton_id?:     number | null
  origen_pais?:          string | null
  origen_ciudad:         string
  destino_tipo:          'nacional' | 'internacional'
  destino_provincia_id?: number | null
  destino_canton_id?:    number | null
  destino_pais?:         string | null
  destino_ciudad:        string
  catalogo_transporte_id: number
  /** El tipo de transporte: lo tiene todo tramo, tenga o no empresa. */
  catalogo?: {
    id:                     number
    nombre:                 string
    tipo_vehiculo:          string
    requiere_autorizacion:  boolean
  } | null
  /** Opcional: un vehículo institucional o un taxi no tienen empresa. */
  empresa_transporte_id: number | null
  empresa?: {
    id:      number
    nombre:  string
    codigo:  string
    catalogo?: {
      id:                     number
      nombre:                 string
      tipo_vehiculo:          string
      requiere_autorizacion:  boolean
    }
  }
  origen_provincia?:  { id: number; nombre: string } | null
  origen_canton?:     { id: number; nombre: string } | null
  destino_provincia?: { id: number; nombre: string } | null
  destino_canton?:    { id: number; nombre: string } | null
  datetime_salida:    string
  datetime_llegada:   string
  autorizacion_vuelo?: {
    id:     number
    estado: 'pendiente' | 'aprobada' | 'rechazada'
  } | null
}

export type CatalogoTransporte = {
  id:                    number
  nombre:                string
  codigo:                string
  tipo_vehiculo:         'terrestre' | 'aereo' | 'maritimo' | 'otro'
  requiere_autorizacion: boolean
  activo:                boolean
  orden:                 number
  /** Si tiene empresas activas: sin ellas, el tramo no pide empresa. */
  con_empresas?:         boolean
}

export type EmpresaTransporte = {
  id:                     number
  catalogo_transporte_id: number
  nombre:                 string
  codigo:                 string
  activo:                 boolean
  orden:                  number
}

export type CategoriaFactura = {
  id:          number
  nombre:      string
  codigo:      string
  descripcion?: string | null
  activo:      boolean
  orden:       number
  grupo?: 'viatico' | 'movilizacion' | null
}

/**
 * Un cambio de estado del viático. `ViaticoController::show` carga
 * `historial.usuario` con su `servidor`, de donde sale `nombre_completo`.
 */
export type ViaticoHistorialEstado = {
  id:              number
  estado_anterior: string | null
  estado_nuevo:    string
  motivo:          string | null
  created_at:      string
  usuario?: { id: number; nombre_completo?: string } | null
}

/** Un aviso automático sobre un comprobante (`ComprobantesViaticoService`). */
export type AlertaComprobante = {
  codigo:  'ruc' | 'fecha' | 'duplicado'
  mensaje: string
}

export type EstadoRevisionComprobante = 'pendiente' | 'aceptada' | 'observada'

/**
 * Un comprobante con la revisión de Financiero. Scramble no incluye estas
 * columnas en el esquema de `FacturaViatico`; `alertas` se calcula al leer.
 */
export type ComprobanteRevisado = FacturaViatico & {
  estado_revision?:      EstadoRevisionComprobante
  observacion_revision?: string | null
  revisado_en?:          string | null
  alertas?:              AlertaComprobante[]
  categoria?:            { id?: number; nombre?: string } | null
}

/**
 * La cuenta del viático, resuelta por el backend (`CalculoViaticoService`).
 * Viaja con el detalle y con la liquidación: es la única fórmula, y el
 * frontend solo la muestra.
 */
export type CalculoViatico = {
  noches:                     number
  /** Tarifa base por noche, del catálogo. */
  tarifa_diaria:              number | null
  /** Lo que le corresponde por las noches de pernocte. */
  derecho:                    number
  /** El 70 % que hay que justificar con comprobantes. */
  tope_justificable:          number
  /** El 30 % que se reconoce sin factura. */
  reconocido_sin_comprobante: number
  total_comprobantes:         number
  justificado:                number
  /** Lo presentado por encima del tope: corre por cuenta del servidor. */
  excedente:                  number
  reconocido:                 number
  anticipo:                   number
  /** Positivo, se le paga; negativo, devuelve. */
  saldo:                      number
}

/** Quién firmó un documento del viático, sellado al emitirlo. */
export type ViaticoFirmante = {
  id:          number
  documento:   'solicitud' | 'informe' | 'comprobante'
  rol:         'maxima_autoridad' | 'jefe_unidad' | 'director_financiero'
  servidor_id: number | null
  nombre:      string | null
  cedula:      string | null
  cargo:       string
  subrogado:   boolean
  /** Lo que no cuadraba al sellar: vacaciones aprobadas sin subrogación. */
  aviso:       string | null
  sellado_en:  string
}

export type ViaticoConRelaciones = Viatico & {
  coeficiente_exterior?: number | string | null;
  /** Lo que le falta al itinerario para aprobar; vacío si está completo. */
  itinerario_problemas?: string[];
  /**
   * Si al servidor le falta la cuenta principal de viáticos, que es a donde
   * Gestión Financiera transfiere. Viaja el sí o el no, nunca el número.
   */
  sin_cuenta_bancaria?: boolean;
  /** El día en que Financiero entregó el anticipo; vacío si todavía no salió. */
  fecha_anticipo?: string | null;
  /** La imputación del gasto, del catálogo de Estructura. */
  partida_presupuestaria?: { id: number; codigo?: string; descripcion?: string } | null;
  calculo?: CalculoViatico
  servidor?: {
    id:              number
    cedula?:         string
    nombre?:         string
    segundo_nombre?: string | null
    apellido?:       string
    segundo_apellido?: string | null
    puesto?: {
      id?:   number
      // El controlador serializa el modelo Puesto completo con
      // `servidor.puesto.cargo`, y `rol_puesto` decide la tarifa del
      // exterior (dignatario vs. servidor).
      rol_puesto?: components['schemas']['RolPuesto'] | null
      cargo?: { nombre?: string } | null
      unidad_administrativa?: { nombre?: string } | null
    } | null
  }
  tramos?:   TramoViatico[]
  liquidacion?: LiquidacionViatico & {
    actividades?:     ActividadLiquidacion[]
    detalles_factura?: ComprobanteRevisado[]
    calculo?:         CalculoViatico
  }
  autorizaciones_vuelo?: AutorizacionVuelo[]
  motivo_rechazo?: string | null
  historial?: ViaticoHistorialEstado[]
  firmantes?: ViaticoFirmante[]
}

// Actualiza EstadoViatico
export type EstadoViatico =
  | 'solicitado'
  | 'aprobado'
  | 'con_anticipo'
  | 'en_comision'
  | 'pendiente_liquidacion'
  | 'liquidado'
  | 'contabilizado'
  | 'cancelado'
  | 'rechazado'

export type ViaticoParams = {
  page?:        number
  per_page?:    number
  estado?:      EstadoViatico
  zona?:        string
  servidor_id?: number
  search?:      string
  /** «Mis viáticos»: solo los propios, aunque quien pide vea los de todos. */
  propios?:     1
}

// ── Bandeja de Financiero (BandejaViaticoController) ──
export type EtapaBandeja =
  | 'por_aprobar' | 'por_anticipo' | 'por_iniciar' | 'en_comision'
  | 'por_liquidar' | 'por_revisar' | 'cerrados'

export type FiltrosBandeja = {
  unidad_id?: number | null
  desde?:     string | null
  hasta?:     string | null
  search?:    string | null
}

export type BandejaResumen = {
  conteos:  Record<EtapaBandeja | 'vuelos', number>
  vencidas: number
  montos: {
    comprometido:         number
    anticipos_entregados: number
    por_contabilizar:     number
  }
  unidades: { id: number; nombre: string }[]
}

/** Una fila de la bandeja (`ViaticoBandejaResource`). */
export type ViaticoBandeja = {
  id:                 number
  codigo_viatico:     string | null
  estado:             EstadoViatico
  zona:               string
  modalidad_anticipo: string
  datetime_salida:    string
  datetime_llegada:   string
  noches:             number
  monto_calculado:    number | string
  monto_anticipo:     number | string
  servidor_id:        number
  servidor?: {
    id:       number
    nombre:   string
    segundo_nombre:   string | null
    apellido: string
    segundo_apellido: string | null
    cedula:   string
    unidad:   string | null
  }
  /** Solo en «por liquidar». */
  plazo: {
    fecha_limite:           string
    dias_habiles_restantes: number
    vencida:                boolean
  } | null
}

export type ActividadLiquidacion = {
  id:                     number
  liquidacion_viatico_id: number
  fecha:                  string
  hora_inicio:            string
  hora_fin:               string
  descripcion:            string
  lugar:                  string
  orden:                  number
}

// ── Dispensario ──────────────────────────────
export type HistoriaClinica    = components['schemas']['HistoriaClinica']
export type AgendaMedica       = components['schemas']['AgendaMedica']
export type ConsultaMedica     = components['schemas']['ConsultaMedica']
export type Triaje             = components['schemas']['Triaje']
export type RecetaMedica       = components['schemas']['RecetaMedica']
export type DiagnosticoCie10   = components['schemas']['DiagnosticoCie10']
export type AlergiaPaciente    = components['schemas']['AlergiaPaciente']
export type AntecedentePaciente = components['schemas']['AntecedentePaciente']
export type InventarioMedicina = components['schemas']['InventarioMedicina']

// ── Asistencia ───────────────────────────────
// export type Permiso  = components['schemas']['PermisoServidor']
// export type Vacacion = components['schemas']['Vacacion']

// ── Enums de conveniencia ────────────────────

export type TipoNombramiento =
  | 'nombramiento_permanente'
  | 'nombramiento_provisional'
  | 'servicios_ocasionales'
  | 'libre_nombramiento_remocion'
  | 'codigo_trabajo'
  | 'servicios_profesionales'
  | 'eleccion_popular'

export type EstadoContrato =
  | 'vigente'
  | 'terminado'
  | 'cancelado'

export type ConceptoFactura =
  | 'alimentacion'
  | 'hospedaje'
  | 'transporte_terrestre'
  | 'pasaje_aereo'
  | 'combustible'
  | 'peaje'
  | 'materiales'
  | 'otro'

// ── Tipos de parámetros de búsqueda ──────────
export type ServidorParams = {
  page?: number
  per_page?: number
  search?: string
  unidad_administrativa_id?: number
  /** Estado propio del servidor (activo/inactivo). */
  estado?: boolean
  /** Estado del contrato (vigente/terminado/cancelado). */
  contrato_estado?: EstadoContrato
  /** Atajo: activo y con contrato vigente. */
  en_funciones?: boolean
  /** Fichas creadas a las que aún no se les registró el vínculo laboral. */
  pendiente_vinculacion?: boolean
  tipo_nombramiento?: TipoNombramiento
  anio_ingreso?: number
  /** Solo quienes ocupan un puesto de jefatura. */
  es_jefe?: boolean
  /** Con un vínculo vigente que termina en los próximos N días. */
  contrato_vence_en_dias?: number
}

export type AgendaParams = {
  page?: number
  per_page?: number
  fecha?: string
  medico_id?: number
}

export type UnidadAdministrativaParams = {
  page?: number
  per_page?: number
  search?: string
  tipo_unidad_id?: number
  nivel?: number
  con_puestos?: boolean
}

export type PuestoParams = {
  page?: number
  per_page?: number
  search?: string
  unidad_administrativa_id?: number
  /** Sin él, activos e inactivos: el puesto con historia se desactiva en vez de borrarse. */
  activo?: boolean
  /** De plantilla o de contrato (P9). Sin él, los dos. */
  tipo?: 'plantilla' | 'contrato'
}

export type ExtensionTelefonicaParams = {
  page?: number
  per_page?: number
  search?: string
  unidad_administrativa_id?: number
  /** Solo lo atiende el backend para quien tiene `gestionar-directorio`. */
  incluir_inactivas?: boolean
}

// Tipos extendidos con relaciones (no generados por OpenAPI)

export type UnidadConRelaciones = Omit<UnidadAdministrativa, 'id' | 'codigo' | 'nombre' | 'acronimo' | 'descripcion' | 'nivel' | 'estado' | 'unidad_padre_id' | 'tipo_unidad' | 'puestos_count' | 'puestos' | 'hijos'> & {
  id: number
  codigo?: string
  nombre?: string
  acronimo?: string
  descripcion?: string
  nivel?: number
  estado?: boolean
  unidad_padre_id?: number | null
  tipo_unidad?: {
    id: string
    acronimo?: string
    descripcion?: string
  }
  /** Los puestos no viajan con la unidad: el cajón del organigrama los pide al listado. */
  puestos_count?: number
  hijos?: UnidadConRelaciones[]
  // Anclajes de los firmantes de las Acciones de Personal: el jefe de la
  // unidad marcada es quien firma. Solo una unidad lleva cada bandera.
  es_unidad_talento_humano?: boolean
  es_maxima_autoridad?: boolean
  es_unidad_financiera?: boolean
  /** Quién ejerce hoy por subrogación o encargo en esta unidad. El organigrama
   *  muestra al titular del puesto; esto dice cuándo no es quien despacha. */
  subrogaciones_vigentes?: {
    id: number
    tipo?: TipoSubrogacion | null
    subrogante?: string | null
    puesto?: string | null
    fecha_inicio?: string | null
    fecha_fin?: string | null
  }[]
}

export type ExtensionConRelaciones = {
  id: number
  numero_extension?: string
  responsable?: string

  estado?: boolean
  unidad_administrativa_id?: number
  unidad_administrativa?: {
    id: number
    nombre?: string
  }
}

export type ContratoParams = {
  page?: number
  per_page?: number
  servidor_id?: number
  estado?: EstadoContrato
}

// 'MovimientoPersonalParams' se retiró el 2026-09-27: ningún servicio ni hook
// lo usaba. Los filtros de la bandeja los declara movimientoService.listarBandeja
// junto a la petición que los manda, que es donde se ven.

export type ServidorConRelaciones = Servidor & {
  id: number
  nombre?: string
  segundo_nombre?: string
  apellido?: string
  segundo_apellido?: string
  nombres?: string        // campo calculado para compatibilidad
  apellidos?: string      // campo calculado para compatibilidad
  cedula?: string
  fecha_nacimiento?: string
  // Con `null`: el generado lo dice y así llega de una ficha incompleta.
  // Declarados solo `string`, la intersección con el generado borraba el
  // `null` y el formulario lo rellenaba sin que el compilador avisara.
  genero?: string | null
  estado_civil?: string | null
  tipo_sangre?: string | null
  es_extranjero?: boolean
  provincia_nacimiento_id?: number | null
  canton_nacimiento_id?: number | null
  telefono_celular?: string
  telefono_convencional?: string
  telefono_personal?: string
  telefono_institucional?: string

  correo_personal?: string
  /** Registro profesional ante el ACESS. Solo el personal de salud lo tiene. */
  codigo_medico?: string | null
  direccion?: string
  direccion_domicilio?: string
  contacto_emergencia_nombre?: string | null
  contacto_emergencia_parentesco?: string | null
  contacto_emergencia_telefono?: string | null
  /** La foto vigente, para la cabecera (Comunicación Social, 1.1). */
  fotografia?: { id: number; activada_en: string | null } | null
  tiene_discapacidad?: boolean
  tiene_enfermedad_catastrofica?: boolean
  contrato_vigente?: ContratoConRelaciones
  pendiente_vinculacion?: boolean | null
  /**
   * El nombramiento de su último vínculo, vigente o no: a quien no tiene uno,
   * la restitución del obrero es su reintegro por despido ineficaz (fase 4.5b).
   */
  ultimo_nombramiento?: TipoNombramiento | null
  estado?: boolean
  fecha_ingreso_institucion?:    string | null
  fecha_ingreso_sector_publico?: string | null
  fecha_nombramiento?:           string | null
  numero_contrato?:              string | null
  anios_servicio?:               number | null
  puesto?: {
    id:     number
    es_jefe?: boolean
    /** Accesor: la R.M.U. de la escala del grupo ocupacional del puesto.
     *  `ServidorResource` lo agrega a mano — no es una columna. */
    rmu?: number | null
    cargo?: {
      id:     number
      nombre?: string
      denominacion_generica?: string
    } | null
    // `obtenerExpedienteCompleto` carga `puesto.partidaPresupuestaria` para
    // el bloque "situación actual" de la Acción de Personal.
    partida_presupuestaria?: {
      id: number
      codigo?: string | null
      descripcion?: string | null
    } | null
  } | null
  unidad_administrativa?: { id: number; nombre?: string }
  // Tres, no dos: `servicios_profesionales` se sumó al enum del backend el
  // 2026-08-29 y este tipo se quedó atrás. Ojo, el régimen de un PUESTO sí
  // tiene solo dos —una plaza es LOSEP o Código del Trabajo—; este es el de
  // la persona. Ver `lib/regimen.ts`.
  regimen_laboral?: RegimenServidor
  numero_papeleta_votacion?: string | null
  nacionalidad?: string | null
  pais_origen?: string | null
  pasaporte_numero?: string | null
  provincia_domicilio?: string | null
  ciudad_domicilio?: string | null
  puede_marcar?: boolean | null
}

/** El cargo de un puesto, como lo leen las cabeceras. */
type CargoDelPuesto = { cargo?: { nombre?: string } | null } | null

/**
 * Lo que lee la cabecera del expediente (`ServidorEncabezado`): el nombre, el
 * cargo, la unidad, el régimen, el nombramiento, los años de servicio y la
 * foto. Lo da la ficha del expediente y, sin la remuneración ni la RMU,
 * `datos-personales` para Trabajo Social. Por eso es estructural: las dos
 * formas encajan.
 */
export type EncabezadoServidor = {
  nombre?: string | null
  segundo_nombre?: string | null
  apellido?: string | null
  segundo_apellido?: string | null
  regimen_laboral?: RegimenServidor | null
  anios_servicio?: number | null
  unidad_administrativa?: { nombre?: string } | null
  puesto?: CargoDelPuesto
  contrato_vigente?: {
    tipo_nombramiento?: string | null
    unidad_administrativa?: { nombre?: string } | null
    puesto?: CargoDelPuesto
  } | null
  fotografia?: { id: number } | null
}

/**
 * La identificación y el contacto de un servidor: lo que pintan las tarjetas
 * de la pestaña Personal (`DatosPersonalesTab`). Lo da entero la ficha del
 * expediente y, sin el resto, `expediente/servidores/{id}/datos-personales`
 * (`DatosPersonalesServidorResource`), que es lo que ve Trabajo Social en
 * «Familia y condición». Las marcas de condición solo vienen en la ficha.
 */
export type DatosPersonalesServidor = Pick<ServidorConRelaciones,
  | 'id' | 'cedula' | 'nombre' | 'segundo_nombre' | 'apellido' | 'segundo_apellido'
  | 'fecha_nacimiento' | 'genero' | 'estado_civil' | 'tipo_sangre' | 'es_extranjero'
  | 'nacionalidad' | 'pais_origen' | 'provincia_nacimiento' | 'canton_nacimiento'
  | 'numero_papeleta_votacion' | 'pasaporte_numero' | 'pasaporte_vencimiento' | 'codigo_medico'
  | 'telefono_celular' | 'telefono_convencional' | 'correo_personal' | 'direccion_domicilio'
  | 'contacto_emergencia_nombre' | 'contacto_emergencia_parentesco' | 'contacto_emergencia_telefono'
  | 'tiene_discapacidad' | 'tiene_enfermedad_catastrofica'
>

/**
 * Lo que devuelve `datos-personales`: las dos tarjetas de Personal y lo que
 * pinta la cabecera del expediente, con la foto vigente, sin la remuneración
 * ni la RMU.
 */
export type DatosPersonalesConEncabezado = DatosPersonalesServidor & EncabezadoServidor

export type ContratoConRelaciones = ContratoServidor & {
  unidad_administrativa?: {
    id:     number
    nombre?: string
    codigo?: string
  } | null
  puesto?: {
    id:              number
    es_jefe?:        boolean
    rol_puesto?:     string
    regimen_laboral?: string
    cargo?: {
      id:                    number
      nombre?:               string
      denominacion_generica?: string
    } | null
    // La partida del puesto es solo la sugerencia al registrar el vínculo, y
    // el respaldo de los anteriores a `contratos_servidor.partida_presupuestaria_id`.
    // La que paga es la del contrato: ver `partidaDelVinculo`.
    partida_presupuestaria?: {
      id: number
      codigo?: string | null
      descripcion?: string | null
    } | null
  } | null
  /** La partida que paga este vínculo; depende de la modalidad, no del puesto. */
  partida_presupuestaria?: {
    id: number
    codigo?: string | null
  } | null
  estado?:         string
  motivo_fin?:     string | null
  fecha_inicio?:   string
  fecha_fin?:      string | null
  numero_contrato?: string | null
  resolucion_numero?: string | null
  puede_marcar?: boolean | null
  documento_ruta?: string | null
  remuneracion?: string | number | null
  /** R.A.U. — Remuneración Anual Unificada (remuneracion * 12, calculada en backend). */
  rau?: string | number | null
}

/**
 * Los dos niveles de la taxonomía, aliasados al generado. ←AUTO
 *
 * Escritos a mano se habían separado del backend: la unión tenía 'ascenso',
 * retirado del enum el 2026-07-23 por no existir en la operación real del GAD, y
 * le faltaban los cuatro que nacieron con la taxonomía de dos niveles —traspaso,
 * destitucion, cesacion_funciones y regimen_disciplinario—. Una cesación, que es
 * de lo más común que registra Talento Humano, no era representable con este
 * tipo, y comparar `tipo_movimiento === 'cesacion_funciones'` no compilaba.
 *
 * `api.generated.ts` ya trae los dos enums completos desde que el recurso
 * enumera sus columnas y Scramble puede inferirlo, así que aquí solo se
 * aliasan: es la única forma de que no vuelvan a separarse.
 */
export type TipoMovimientoPersonal = components['schemas']['TipoMovimientoPersonal']
export type SubtipoMovimientoPersonal = components['schemas']['SubtipoMovimientoPersonal']

/**
 * La clase legal de una acción —traslado, cesación, encargo…— y la familia en
 * que se agrupa en pantalla. Es como se piden y se muestran las acciones desde
 * la fase 1.1 del rediseño; el par tipo/subtipo queda para lo que el backend
 * todavía opera con él. ←AUTO
 */
export type ClaseAccionPersonal = components['schemas']['ClaseAccionPersonal']
export type FamiliaAccionPersonal = components['schemas']['FamiliaAccionPersonal']

/**
 * El catálogo de acciones de personal, servido por el backend. Sustituye a la
 * copia a mano que vivía en `taxonomiaAccionPersonal.ts`. ←AUTO
 */
export type ClaseDelCatalogo = components['schemas']['ClaseAccionPersonalResource']
export type CausalDelCatalogo = components['schemas']['CausalAccionPersonalResource']
export type FamiliaDelCatalogo = components['schemas']['FamiliaAccionPersonalResource']
/** Con qué documento se formaliza un acto (fase 2.7). */
export type InstrumentoActo = components['schemas']['InstrumentoActo']
export type InstrumentoDelCatalogo = components['schemas']['InstrumentoActoResource']
/** Para qué se da un provisional (LOSEP 17 b; fase 3.2). */
export type SupuestoProvisional = components['schemas']['SupuestoProvisional']
export type SupuestoDelCatalogo = components['schemas']['SupuestoProvisionalResource']
export type CatalogoAccionesPersonal = {
  familias: FamiliaDelCatalogo[]
  clases: ClaseDelCatalogo[]
  instrumentos: InstrumentoDelCatalogo[]
  supuestos_provisional: SupuestoDelCatalogo[]
}

export type EstadoAccionPersonal =
  | 'borrador'
  | 'suscrita'
  | 'registrada'
  | 'notificada'
  | 'anulada'

export type CategoriaEventoVinculo =
  | 'accion_de_personal'
  | 'adenda_contractual'
  | 'movimiento_codigo_trabajo'

/**
 * Lo que se le anota a una acción de personal después de emitida, en vez de
 * reescribirla (fase 1.4). `registrado_por` es null si la anotó el sistema.
 */
export type AnotacionAccion = Omit<
  components['schemas']['AnotacionAccionPersonalResource'], 'registrado_por'
> & { registrado_por?: string | null }

/**
 * Lo que corresponde a la terminación de un obrero (fase 4.5), sin montos: la
 * liquidación la calcula Financiero (2026-10-20). Espeja
 * `TerminacionObreroService::loQueCorresponde()`.
 */
export type LoQueCorresponde = {
  /** La de la terminación (fase 4.5) o la del reintegro por despido ineficaz (fase 4.5b). */
  tipo: 'terminacion' | 'reintegro'
  remuneracion: number | null
  /** En la terminación, desde cuándo sirve; en el reintegro, el primer día fuera. */
  desde: string | null
  /** En el reintegro, el último día fuera. */
  hasta: string | null
  anios_servicio: number | null
  dias_fuera: number | null
  rubros: { concepto: string; base_legal: string; detalle: string }[]
  nota: string
}

export type MovimientoPersonal = {
  id: number
  servidor_id: number
  tipo_movimiento: TipoMovimientoPersonal
  subtipo_movimiento?: SubtipoMovimientoPersonal | null
  /** Null en la bitácora del expediente, que no es un acto. */
  clase?: ClaseAccionPersonal | null
  familia?: FamiliaAccionPersonal | null
  /** El nombre que se muestra: el de la clase, o el del tipo en la bitácora. */
  etiqueta: string
  /** Hoy solo en la cesación: renuncia, destitución, jubilación… */
  causal?: SubtipoMovimientoPersonal | null
  causal_etiqueta?: string | null
  // Lo que la pantalla decide con cada acción. Lo calcula el backend; antes se
  // copiaba a mano en el frontend.
  toca_el_vinculo: boolean
  es_ausencia_temporal: boolean
  propone_situacion: boolean
  tiene_efecto_economico: boolean
  tiene_documento_imprimible: boolean
  editable_en_formulario: boolean
  /**
   * Los pasos que puede dar quien mira (fase 1.3): los que el grafo permite,
   * para los que tiene permiso, y ninguno si la acción es suya. La pantalla no
   * decide por rol.
   */
  transiciones_permitidas: EstadoAccionPersonal[]
  /** Si quien mira puede corregir el borrador con el formulario. */
  puede_editar: boolean
  /** Si quien mira puede anotar en ella: no en borrador ni en las propias. */
  puede_anotar: boolean
  /** La vista previa con la marca BORRADOR: borrador o suscrita, con documento,
   *  para quien prepara acciones y no sobre sí mismo (fase 6.2). */
  puede_previsualizar: boolean
  /**
   * Registrada pero sin efecto todavía, porque rige más tarde (fase 1.6): el
   * vínculo no cambia hasta `fecha_efectiva`.
   */
  pendiente_de_vigencia: boolean
  /** A qué entidad del Estado va, en comisiones e intercambio (fase 2.3). */
  institucion_destino?: string | null
  /** Comisión con remuneración para estudios o eventos: debe volver a servir. */
  para_estudios_o_eventos?: boolean
  /** La base legal de la causal, cuando la acción la tiene (fase 2.1). */
  causal_base_legal?: string | null
  /**
   * La terminación de una ocasional protegida por embarazo o lactancia,
   * mientras todavía se puede detener (fase 2.1). Sin detalle clínico.
   */
  aviso_proteccion?: string | null
  efecto_aplicado_en?: string | null
  /** Lo que se le anotó después de emitida (fase 1.4). Solo en el detalle. */
  anotaciones?: AnotacionAccion[]
  categoria?: CategoriaEventoVinculo | null
  estado?: EstadoAccionPersonal
  // Datos del vínculo que Talento Humano fija mientras está en borrador y que
  // se materializan en el ContratoServidor al registrar la acción.
  tipo_nombramiento_propuesto?: string | null
  remuneracion_propuesta?: string | number | null
  // Situación actual congelada al crear la acción: no se deriva del puesto de
  // origen, que puede haber cambiado de escala o de partida desde entonces.
  remuneracion_origen?: string | number | null
  partida_origen_id?: number | null
  /** Ausencia temporal que este ingreso viene a cubrir. Solo en reemplazos. */
  cubre_movimiento_id?: number | null
  /**
   * El acto con que se enlaza (fase 2.4): la ausencia que cierra un reintegro,
   * o el reintegro del que salió la cesación de un reemplazo.
   */
  /** El ingreso de un ocasional es el registro de su contrato, sin acción (fase 2.7). */
  instrumento?: InstrumentoActo | null
  instrumento_etiqueta?: string | null
  movimiento_relacionado_id?: number | null
  relacionado?: {
    id: number
    clase: ClaseAccionPersonal | null
    codigo_registro: string | null
    etiqueta: string | null
    fecha_efectiva: string | null
    fecha_inicio: string | null
    fecha_fin: string | null
  } | null
  /**
   * La restitución que deja sin efecto esta cesación por sentencia (fase 2.6);
   * en el obrero, su reintegro por despido ineficaz (fase 4.5b).
   */
  restituida_por?: {
    id: number
    codigo_registro: string | null
    estado: EstadoAccionPersonal
    etiqueta: string
  } | null
  /** El informe técnico de la UATH que pide el traslado (fase 3.1). */
  informe_uath_numero?: string | null
  /** Para qué se da el provisional, y el acta del de prueba (fase 3.2). */
  supuesto_provisional_propuesto?: SupuestoProvisional | null
  supuesto_provisional_etiqueta?: string | null
  acta_concurso_numero?: string | null
  acta_concurso_fecha?: string | null
  // El inicio del período de una autoridad electa (fase 4.1).
  credencial_cne_numero?: string | null
  credencial_cne_fecha?: string | null
  acta_posesion_numero?: string | null
  // La licencia del Consejo: con o sin remuneración, y su prórroga (fase 4.1b).
  con_remuneracion?: boolean | null
  prorroga_causa?: 'enfermedad_catastrofica' | 'calamidad_domestica' | null
  prorroga_causa_etiqueta?: string | null
  // La sentencia de una restitución (fase 2.6).
  causa_judicial_numero?: string | null
  unidad_judicial?: string | null
  fecha_sentencia?: string | null
  fecha_ejecutoria?: string | null
  /** O la providencia que ordena el reintegro del obrero, como medida cautelar (fase 4.5b). */
  fecha_providencia?: string | null
  /** El lote del que nació: el incremento de los obreros (fase 4.6). */
  lote_id?: number | null
  remuneraciones_dejadas_de_percibir?: string | number | null
  numero_contrato?: string | null
  partida_presupuestaria_id?: number | null
  puede_marcar?: boolean | null
  requiere_dictamen_medico?: boolean | null
  movimiento_previo_id?: number | null
  fecha_fin_propuesta?: string | null
  // El plazo que tenía el contrato civil antes de la adenda (fase 4.2).
  fecha_fin_origen?: string | null
  // Firmantes sellados al suscribir: se copian dentro de la acción para que
  // una reimpresión no atribuya la firma a quien ocupe hoy el cargo.
  fecha_suscripcion?: string | null
  firmante_autoridad_nombre?: string | null
  firmante_autoridad_cargo?: string | null
  firmante_th_nombre?: string | null
  firmante_th_cargo?: string | null
  codigo?: string | null
  codigo_registro?: string | null
  fecha_registro?: string | null
  dictamen_presupuestario_ref?: string | null
  descripcion: string
  fecha_efectiva: string
  fecha_inicio?: string | null
  fecha_fin?: string | null
  unidad_origen_id?: number | null
  unidad_destino_id?: number | null
  puesto_origen_id?: number | null
  puesto_destino_id?: number | null
  resolucion_numero?: string | null
  /** La solicitud del portal que atiende (fase 6.3b). */
  solicitud_folio?: string | null
  /** La base legal que imprime el documento, congelada al suscribir (fase 6.1). */
  base_legal?: string | null
  /** La que pone su clase, para proponerla y para las acciones de antes de la 6.1. */
  base_legal_de_la_clase?: string | null
  /** La casilla que marca en la rejilla del formulario del Ministerio. */
  casilla?: string | null
  /** El decreto, acuerdo o resolución que la origina (fase 6.1). */
  acto_origen_tipo?: 'decreto' | 'acuerdo' | 'resolucion' | null
  acto_origen_numero?: string | null
  acto_origen_fecha?: string | null
  documento_respaldo?: string | null
  autorizado_por?: number | null
  notificado_por?: number | null
  fecha_notificacion?: string | null
  /** Cómo se notificó (fase 6.3a): por el portal y el correo, o en persona. */
  notificacion_medio?: 'portal' | 'personal' | null
  notificacion_resultado?: 'recibida' | 'negada' | null
  notificacion_razon?: string | null
  notificacion_testigo_nombre?: string | null
  notificacion_testigo_cedula?: string | null
  /** El acuse del servidor; en persona, el «Recibí». */
  acuse_en?: string | null
  correo_enviado_en?: string | null
  /** A dónde salió el correo, o por qué no salió. */
  correo_destino?: 'institucional' | 'personal' | 'sin_direccion' | 'fallo' | null
  /**
   * La posesión y el plazo para presentarse (Reglamento a la LOSEP, Art. 20;
   * fase 6.4). El término lo fija el borrador del ingreso por acción de
   * personal: 3 días hábiles, o hasta 5 con la razón. Hasta cuándo puede
   * presentarse se calcula al registrar; lo anterior a la fase no lo tiene.
   */
  dias_para_presentarse?: number | null
  razon_dias_adicionales?: string | null
  presentacion_vence_el?: string | null
  /** Venció sin posesión: el nombramiento queda insubsistente y se anula. */
  presentacion_vencida?: boolean
  fecha_posesion?: string | null
  lugar_posesion?: string | null
  posesion_registrada_por?: number | null
  posesion_fuera_de_plazo?: boolean
  /** Si el acto lleva posesión: ingreso, ascenso, definitivo, encargo; o el «se presentó» del ocasional. */
  admite_posesion?: boolean
  /** Si quien mira puede registrarla: vigente, sin registrar y no sobre sí mismo. */
  puede_registrar_posesion?: boolean
  /** Por qué se anuló. Null en lo anulado antes del 2026-09-27, que no lo pedía. */
  motivo_anulacion?: string | null
  observacion?: string | null
  lugar_trabajo?: string | null
  // El lugar de antes del cambio y el consentimiento escrito del cambio de
  // ocupación de un obrero (fase 4.3).
  lugar_trabajo_origen?: string | null
  fecha_consentimiento?: string | null
  // La terminación de un obrero (fase 4.5): cuándo presentó la renuncia, si el
  // desahucio rige antes de los 15 días de aviso, y lo que le corresponde.
  fecha_presentacion_renuncia?: string | null
  desahucio_sin_el_aviso?: boolean
  lo_que_corresponde?: LoQueCorresponde | null
  caucionado?: boolean | null
  caucion_numero?: string | null
  caucion_fecha?: string | null
  created_at?: string
  // Relaciones. `MovimientoPersonalResource` las expone en snake_case y cada
  // endpoint carga las suyas: la bandeja trae servidor, unidad y puesto de
  // destino; el detalle (`show`) las trae todas.
  servidor?: {
    id: number
    nombre?: string | null
    segundo_nombre?: string | null
    apellido?: string | null
    segundo_apellido?: string | null
    cedula?: string | null
    /** Solo en el detalle: la bandeja no la selecciona. */
    numero_papeleta_votacion?: string | null
    /**
     * Solo en el detalle, que carga 'servidor.contratoVigente'. De su
     * `tipo_nombramiento` depende el régimen —y con él si la R.M.U. se hereda
     * del puesto o se pacta—, así que el formulario de edición lo necesita.
     */
    contrato_vigente?: { id: number; tipo_nombramiento?: string | null } | null
  } | null
  unidad_origen?: { id: number; nombre?: string } | null
  unidad_destino?: { id: number; nombre?: string } | null
  puesto_origen?: { id: number; cargo?: { nombre?: string } | null } | null
  puesto_destino?: {
    id: number
    /** Accesor: la R.M.U. de la escala del grupo ocupacional del puesto.
     *  `MovimientoPersonalResource` lo agrega a mano — no es una columna. */
    rmu?: number | null
    cargo?: { nombre?: string } | null
    partida_presupuestaria?: { id: number; codigo?: string | null; descripcion?: string | null } | null
  } | null
  partida_origen?: { id: number; codigo?: string | null; descripcion?: string | null } | null
  partida_presupuestaria?: { id: number; codigo?: string | null; descripcion?: string | null } | null
  solicitud_certificacion?: {
    id: number
    estado?: string | null
    dictamen?: string | null
    fecha_limite?: string | null
  } | null
  movimiento_previo?: {
    id: number
    tipo_movimiento?: TipoMovimientoPersonal
    subtipo_movimiento?: string | null
    codigo_registro?: string | null
    fecha_efectiva?: string | null
  } | null
  /** La ausencia que este ingreso cubre, con el titular ausente. */
  cubre_movimiento?: {
    id: number
    servidor_id?: number
    tipo_movimiento?: TipoMovimientoPersonal
    subtipo_movimiento?: string | null
    codigo_registro?: string | null
    fecha_inicio?: string | null
    fecha_fin?: string | null
    servidor?: {
      id: number
      nombre?: string | null
      apellido?: string | null
      cedula?: string | null
    } | null
  } | null
  autorizado_por_usuario?: { id: number; nombre_completo?: string } | null
}

export type TipoSubrogacion = 'subrogacion' | 'encargo'
export type MotivoSubrogacion =
  | 'vacaciones'
  | 'comision_servicios'
  | 'enfermedad'
  | 'licencia'
  | 'encargo_vacante'
  | 'otro'
/** `pendiente`: registrada, pero su Acción de Personal aún no se registra —
 *  todavía no surte efecto ni traslada la facultad de firmar. */
export type EstadoSubrogacion = 'pendiente' | 'activa' | 'finalizada' | 'cancelada'

/** La ausencia del titular que motiva una subrogación (fase 5.2). «Otra» es la
 *  que no está en el SGTH, y se respalda con el número de la resolución. */
export type TipoAusenciaTitular = 'vacacion' | 'licencia' | 'reposo' | 'accion_personal' | 'otra'

/** Una ausencia del titular registrada en el SGTH, para elegirla en el
 *  formulario: la subrogación cabe entre `desde` y `hasta`. */
export type AusenciaDelTitular = {
  tipo: Exclude<TipoAusenciaTitular, 'otra'>
  id: number
  etiqueta: string
  desde: string
  /** Una comisión o licencia por acción de personal puede no tener fin. */
  hasta: string | null
  motivo: MotivoSubrogacion
}

export type Subrogacion = {
  id: number
  tipo: TipoSubrogacion
  servidor_subrogante_id: number
  servidor_subrogado_id?: number | null
  unidad_administrativa_id: number
  puesto_subrogado_id: number
  fecha_inicio: string
  /** Null en un encargo que dura hasta la designación del titular. */
  fecha_fin: string | null
  motivo: MotivoSubrogacion
  /** La ausencia del titular que la motiva; null en el encargo. */
  ausencia_tipo?: TipoAusenciaTitular | null
  ausencia_id?: number | null
  resolucion_numero?: string | null
  estado: EstadoSubrogacion
  observacion?: string | null
  registrado_por?: number | null
  movimiento_personal_id?: number | null
  created_at?: string
  subrogante?: { id: number; nombre?: string; apellido?: string; cedula?: string } | null
  subrogado?: { id: number; nombre?: string; apellido?: string; cedula?: string } | null
  unidad_administrativa?: { id: number; nombre?: string } | null
  puesto_subrogado?: { id: number; cargo?: { nombre?: string } | null } | null
  /** La Acción de Personal que la respalda: mientras no se registre, la
   *  subrogación queda pendiente. */
  movimiento_personal?: {
    id: number
    estado?: string | null
    codigo_registro?: string | null
  } | null
  /** Quién la registró. Se guardaba desde el principio y no salía en ningún
   *  listado: no había forma de saberlo sin abrir la base de datos. */
  registrado_por_usuario?: {
    id: number
    nombre_completo?: string | null
  } | null
}

export type SubrogacionParams = {
  unidad_administrativa_id?: number
  tipo?: TipoSubrogacion
  /** Solo las activas que terminan en los próximos N días. */
  vence_en_dias?: number
  page?: number
  per_page?: number
}

export type DocumentoServidorConRelaciones = {
  id: number
  servidor_id: number
  tipo_documento?: string
  numero_documento?: string
  archivo_ruta?: string
  fecha_emision?: string | null
  fecha_vencimiento?: string | null
  created_at?: string
}

export type CuentaBancariaConRelaciones = CuentaBancariaServidor & {
  entidad_financiera?: EntidadFinanciera | null
  numero_cuenta?:      string
  tipo_cuenta?:        'ahorros' | 'corriente'
  proposito?:          'sueldo' | 'viaticos' | 'ambos'
  es_principal_sueldo?:  boolean
  es_principal_viatico?: boolean
  es_principal?:         boolean
  estado?:               boolean
}

// 'MovimientoPersonalConRelaciones' se retiró el 2026-09-27: nadie lo importaba,
// y encima mentía —declaraba un `fecha_movimiento` que el recurso nunca devolvió;
// la columna es `fecha_efectiva`—. Las relaciones de un movimiento viven en
// `MovimientoPersonal`, que las declara todas.

// ── Historial Académico ───────────────────────
export type TipoEstudio = 'estudio' | 'capacitacion'
export type NivelEstudio =
  | 'primaria' | 'secundaria' | 'tecnico_superior' | 'tecnologico_superior' | 'tercer_nivel' | 'cuarto_nivel'
export type NacionalidadEstudio = 'nacional' | 'internacional'

export type HistorialAcademicoServidor = {
  id: number
  servidor_id: number
  tipo_estudio: TipoEstudio
  nivel_estudio: NivelEstudio | null
  nacionalidad_estudio: NacionalidadEstudio
  institucion: string
  fecha_inicio: string
  fecha_fin: string | null
  titulo_capacitacion: string
  codigo_senescyt: string | null
  /**
   * Lo que registra el servidor desde el portal llega por validar, con su PDF;
   * lo que registra Talento Humano, validado (2026-10-17).
   */
  estado: EstadoFormacion
  tiene_documento: boolean
  registrado_por?: number | null
  validado_por?: number | null
  validado_en?: string | null
  motivo_rechazo?: string | null
  created_at?: string
}

export type EstadoFormacion = 'validado' | 'por_validar' | 'rechazado'

/** Un título o curso por validar, con de quién es (`formacion-por-validar`). */
export type FormacionPorValidar = HistorialAcademicoServidor & {
  servidor: {
    id: number
    cedula: string
    nombre: string
    segundo_nombre?: string | null
    apellido: string
    segundo_apellido?: string | null
    unidad_administrativa?: { id: number; nombre: string } | null
  }
}

export type HistorialAcademicoParams = {
  servidor_id?: number
}

// ── Cargas Familiares ─────────────────────────
export type TipoParentesco = 'conyugue' | 'hijo'

// Las que el servidor pide desde «Mi perfil» (docs/diseno-cargas-familiares-portal.md).
// Salen del generado: los recursos se devuelven sin `resolve()` para que
// Scramble los lea.
export type MiCargaFamiliar        = components['schemas']['MiCargaFamiliarResource']
export type SolicitudCargaFamiliar = components['schemas']['SolicitudCargaFamiliarResource']
export type TipoSolicitudCarga     = components['schemas']['TipoSolicitudCarga']
export type EstadoSolicitudCarga   = components['schemas']['EstadoSolicitudCarga']

// ── Documentos de identidad ──────────────────
// La cédula y la papeleta que Talento Humano pide con una campaña y que el
// servidor entrega desde el Portal (docs/diseno-actualizacion-documentos-identidad.md).
export type CampanaDocumentos       = components['schemas']['CampanaDocumentosResource']
export type EntregaDocumento        = components['schemas']['EntregaDocumentoResource']
export type DocumentoDeIdentidad    = components['schemas']['DocumentoDeIdentidad']
export type EstadoCampanaDocumentos = components['schemas']['EstadoCampanaDocumentos']
export type EstadoPedidoDocumento   = components['schemas']['EstadoPedidoDocumento']
export type TipoCertificadoVotacion = components['schemas']['TipoCertificadoVotacion']

/**
 * A mano: Scramble no lee los arreglos anidados de `AvanceCampana::detalle()`
 * (los deja en `unknown[]`). Espeja el `@return` de ese método.
 */
export type ConteoPorDocumento = {
  tipo_documento: DocumentoDeIdentidad
  entregados:     number
  por_validar:    number
  rechazados:     number
  pendientes:     number
}

export type AvanceCampanaDocumentos = {
  alcanzados: number
  /** Entregaron todo lo pedido. */
  completos:  number
  sin_cuenta: number
  por_documento: (ConteoPorDocumento & { etiqueta: string })[]
  por_unidad: {
    unidad_id:     number | null
    unidad:        string
    alcanzados:    number
    por_documento: ConteoPorDocumento[]
  }[]
  rechazos_por_motivo: { tipo_documento: DocumentoDeIdentidad; motivo: string; cantidad: number }[]
  papeletas_por_tipo:  { tipo_certificado: TipoCertificadoVotacion; etiqueta: string; cantidad: number }[]
}

/** A mano por lo mismo: los conteos salen como texto en el generado. */
export type VistaPreviaCampana = {
  alcanzaria: number
  sin_cuenta: number
  cruces:     { id: number; nombre: string }[]
}

export type CargaFamiliar = {
  id:          number
  servidor_id: number
  cedula:      string
  apellidos:   string
  nombres:     string
  parentesco:  TipoParentesco
  fecha_nacimiento: string
  /** Nulo en los registrados antes de existir el campo. */
  genero:      'masculino' | 'femenino' | null
  persona_con_discapacidad:      boolean
  posee_enfermedad_catastrofica: boolean
  observaciones: string | null
  estado:        boolean
  discapacidades?:              DiscapacidadCargaFamiliar[]
  enfermedades_catastroficas?:  EnfermedadCatastroficaCargaFamiliar[]
  created_at?: string
}

export type DiscapacidadCargaFamiliar = {
  id:                    number
  carga_familiar_id:     number
  tipo_discapacidad:     string
  porcentaje:            number
  numero_carnet_conadis?: string | null
  carnet_vencimiento?:   string | null
  created_at?:           string
}

export type EnfermedadCatastroficaCargaFamiliar = {
  id:                   number
  carga_familiar_id:    number
  tipo_enfermedad:      string
  codigo_cie10?:        string | null
  fecha_diagnostico?:   string | null
  created_at?:          string
}

// ── Declaraciones Juramentadas ────────────────
export type TipoDeclaracion =
  | 'inicio_gestion'
  | 'periodica'
  | 'fin_gestion'

/** El archivo para la Contraloría que lleva una declaración. Sin `subido_en`, todavía no se sube. */
export type EnvioDeLaDeclaracion = {
  id: number
  generado_en: string
  subido_en: string | null
}

export type EstadoDeclaracion = 'por_informar' | 'en_archivo' | 'informada'

export type DeclaracionJuramentada = {
  id: number
  servidor_id: number
  fecha_declaracion: string
  codigo_barras: string
  tipo_declaracion: TipoDeclaracion
  /** El vínculo que eligió Talento Humano; `null` si va el que propone el sistema. */
  contrato_id: number | null
  /** Lo que dice la constancia; `null` si aún no se verificó. */
  persona_expuesta: boolean | null
  documento_nombre_archivo: string | null
  /** `null` si sigue por informar. */
  envio: EnvioDeLaDeclaracion | null
  created_at?: string
}

/** Un archivo generado para la Contraloría (`EnvioDeclaracionesResource`). */
export type EnvioDeclaraciones = {
  id: number
  desde: string
  hasta: string
  filas: number
  nombre_archivo: string
  generado_en: string
  generado_por: string | null
  subido_en: string | null
  subido_por: string | null
  nota: string | null
}

/** Lo que conviene revisar de una fila antes de subir el archivo. */
export type AvisoDeDeclaracion = {
  codigo: 'cedula' | 'codigo' | 'repetido' | 'vinculo' | 'duplicado'
  texto: string
}

/** Una declaración en la pantalla de todos los servidores (`DeclaracionInformadaResource`). */
export type DeclaracionInformada = DeclaracionJuramentada & {
  servidor: { id: number; nombre: string; cedula: string }
  /** Con qué irá en el archivo: uno de los dos primeros va vacío. */
  informa: { nombramiento: string; contrato: string; cargo: string }
  /** Solo en la revisión previa al archivo. */
  avisos?: AvisoDeDeclaracion[]
}

export type ResumenDeDeclaraciones = Record<TipoDeclaracion | 'total', number>

/** Quién debería tener una declaración y no la tiene (`DeclaracionPorPresentarResource`). */
export type DeclaracionPorPresentar = {
  /** Su tipo y su vínculo: todavía no existe. */
  id: string
  servidor: { id: number; nombre: string; cedula: string }
  tipo_declaracion: TipoDeclaracion
  contrato_id: number
  vinculo: string
  cargo: string | null
  /** El ingreso, la salida o la última declaración. */
  fecha: string
  /** Hasta cuándo la presenta. */
  limite: string
  /** Negativo si el plazo ya pasó. */
  dias_restantes: number
}

export type VinculoParaDeclarar = {
  id: number
  etiqueta: string
  cargo: string | null
  desde: string | null
  hasta: string | null
  nivel_jerarquico_superior: boolean
}

/** Los vínculos de un servidor y el que propone el sistema para esa declaración. */
export type VinculosDeDeclaracion = {
  propuesto_id: number | null
  vinculos: VinculoParaDeclarar[]
}

export type DeclaracionExportParams = {
  fecha_inicio: string
  fecha_fin: string
  formato: 'txt' | 'pdf'
}

// ── Usuario del sistema ───────────────────────
export type Usuario = {
  id: number
  nombre_completo?: string
  email: string
  usuario_ti?: string
  activo?: boolean
  primer_login?: boolean
  servidor_id?: number | null
  roles?: string[]
  servidor?: {
    id: number
    cedula?: string
    nombre?: string
    /** Unidad administrativa a la que pertenece el servidor. */
    unidad?: string | null
  } | null
  created_at?: string
}

export type UsuarioParams = {
  page?: number
  per_page?: number
  search?: string
  rol?: string
  activo?: boolean
  sin_servidor?: boolean
  /** Unidad administrativa del servidor vinculado. */
  unidad_id?: number
}

export type UsuarioFormData = {
  email:       string
  roles:       string[]
  servidor_id?: number | null
  cedula?:     string | null
  usuario_ti?: string | null
}

export type UsuarioUpdateData = {
  email?:      string
  roles?:      string[]
  usuario_ti?: string | null
}

export type PuestoConRelaciones = {
  id: number
  cargo_id?: number | null
  unidad_administrativa_id?: number
  grupo_ocupacional_id?: number | null
  partida_presupuestaria_id?: number | null
  /** De plantilla o de contrato (P9): el de contrato no tiene plazas ni es jefatura. */
  tipo?: 'plantilla' | 'contrato'
  tipo_label?: string
  /** Nulas en un puesto de contrato. */
  plazas?: number | null
  /** Las que llenan sus contratos vigentes y la reserva de un ascendido en prueba. */
  plazas_ocupadas?: number
  rol_puesto?: components['schemas']['RolPuesto'] | null
  nivel_complejidad?: 'bajo' | 'medio' | 'alto' | null
  regimen_laboral?: 'losep' | 'codigo_trabajo'
  es_jefe?: boolean
  activo?: boolean
  rmu?: number | null
  cargo?: {
    id: number
    nombre?: string
    denominacion_generica?: string | null
  } | null
  unidad_administrativa?: { id: number; nombre?: string }
  grupo_ocupacional?: {
    id: number
    grado_codigo?: string
    grupo?: string
    denominacion_generica?: string | null
    rmu?: number
    regimen?: string
    /**
     * Una dignidad se reconoce por el rol del puesto o, si no lo tiene, por el
     * de su grado: NJS-10 (Prefecto/a) y NJS-7 (Viceprefecto/a) lo llevan, y
     * es ahí donde el dato existe seguro (N3).
     */
    rol_puesto?: components['schemas']['RolPuesto'] | null
    /** El nivel en que se propone una competencia nueva, según el grado (D5). */
    nivel_competencia_sugerido?: NivelCompetencia | null
  } | null
  partida_presupuestaria?: {
    id: number
    codigo?: string | null
    descripcion?: string | null
    disponible?: boolean
  } | null
  /** Quién ocupa el puesto hoy. Lista vacía = vacante, y entonces la figura
   *  que corresponde es el encargo, no la subrogación. */
  ocupantes?: {
    id: number
    nombre?: string | null
    cedula?: string | null
    tipo_nombramiento?: string
    /** «Servicios profesionales», «Nombramiento permanente»… */
    modalidad?: string | null
    /** No la llenan el ocasional, el profesional, la autoridad electa ni el reemplazo. */
    ocupa_plaza?: boolean
    /** Cubre la ausencia del titular, en su mismo puesto (D13). */
    es_reemplazo?: boolean
  }[]
  /**
   * Ocupado —un contrato vigente, la reserva de un ascendido o una acción que
   * espera su fecha—: la unidad cambia con el traspaso, el régimen no cambia y
   * no se desactiva (fase 7.1a).
   */
  ocupado?: boolean
  /** Ni ocupado ni con historia: se puede borrar. Si no, se desactiva. */
  puede_eliminar?: boolean
  /** Ni la autoridad electa, ni la jefatura, ni el de obreros se traspasan. */
  admite_traspaso?: boolean
  /** Ni la autoridad electa ni el de obreros se revisan (fase 7.1b). */
  admite_revision?: boolean
}

// ── Plantilla ────────────────────────────────────
/**
 * Estado de la plantilla: plazas del distributivo y personal por modalidad.
 *
 * La ocupación sale de los contratos vigentes que consumen plaza — ni los
 * servicios profesionales u ocasionales, ni los reemplazos de una ausencia,
 * que la plaza la sigue teniendo el titular.
 */
export type ResumenPlantilla = {
  plazas: {
    total:     number
    ocupadas:  number
    vacantes:  number
    /** Porcentaje de plazas ocupadas, ya redondeado por el backend. */
    ocupacion: number
  }
  por_regimen: {
    regimen:  string
    plazas:   number
    ocupadas: number
    vacantes: number
  }[]
  por_modalidad: {
    tipo_nombramiento: string
    etiqueta:          string
    total:             number
    ocupa_plaza:       boolean
  }[]
  por_unidad: {
    unidad:   string
    plazas:   number
    ocupadas: number
    vacantes: number
  }[]
  sin_plaza: {
    servicios_ocasionales:   number
    servicios_profesionales: number
    total_vigentes:          number
    porcentaje_ocasionales:  number
  }
}

// ── Mis roles de pago ────────────────────────────
/**
 * Los roles de pago que Financiero cerró en Olympo, el sistema financiero
 * (docs/analisis-rol-de-pago-olympo.md). Los montos llegan como texto con dos
 * decimales («1212.00»).
 */
export type MiRolDePagoResumen = components['schemas']['MiRolDePagoResumenResource']
export type MiRolDePago        = components['schemas']['MiRolDePagoResource']
export type MiRolDePagoLinea   = components['schemas']['MiRolDePagoLineaResource']
/** Los meses con roles («AAAA-MM»), el mes que se muestra y sus roles. */
export type MisRolesDePago =
  operations['misRolesDePago.index']['responses'][200]['content']['application/json']['datos']

// ── Mis bienes ───────────────────────────────────
/**
 * Los bienes que Olympo tiene a nombre del servidor y los equipos de TIC que
 * usa (docs/diseno-bienes-olympo.md, 5.1). El valor es el de compra, como texto
 * con dos decimales («1578.00»), no el actual.
 */
export type MiBien      = components['schemas']['MiBienResource']
export type MiEquipoTic = components['schemas']['MiEquipoTicResource']
/** `a_su_cargo` llega en null si Olympo no respondió: no es lo mismo que no tener bienes. */
export type MisBienes =
  operations['misBienes.index']['responses'][200]['content']['application/json']['datos']

// ── Cumpleaños de hoy (Portal) ───────────────────
/** Quien cumple años hoy, como lo ve cualquier servidor: nombre y unidad; ni cargo, ni fecha, ni edad. */
export type Cumpleanero = components['schemas']['CumpleaneroResource']
/** El día de Ecuador, si el de la sesión es su cumpleaños y quiénes cumplen en la institución. */
export type CumpleanosDeHoy =
  operations['cumpleanos.index']['responses'][200]['content']['application/json']['datos']

// ── Bienes institucionales (TIC) ─────────────────
/**
 * Todos los bienes de Olympo, con su custodio y sus traspasos, para quien
 * tiene `ver-bienes-institucionales` (docs/diseno-bienes-olympo.md, 5.2).
 */
export type BienInstitucional = components['schemas']['BienInstitucionalResource']
export type TraspasoOlympo    = components['schemas']['TraspasoOlympoResource']
/** Categorías y ubicaciones por id; las unidades de los custodios, por nombre. */
export type OpcionesBienesInstitucionales =
  operations['bienesInstitucionales.filtros']['responses'][200]['content']['application/json']['datos']
/** El bien, la unidad a la que Olympo lo asigna, sus traspasos y su ficha en el inventario TIC si la tiene. */
export type DetalleBienInstitucional =
  operations['bienesInstitucionales.show']['responses'][200]['content']['application/json']['datos']
/**
 * Cuánto tiene a su cargo quien va a salir, para el aviso al preparar una
 * cesación (D8). `olympo` en null si Olympo no respondió.
 */
export type BienesACargo =
  operations['bienesACargo.show']['responses'][200]['content']['application/json']['datos']

// ── Masa salarial ────────────────────────────────
/**
 * La masa salarial referencial (docs/diseno-masa-salarial.md): la suma de las
 * remuneraciones registradas en los vínculos vigentes a una fecha de corte. No
 * es lo pagado. La respuesta no tiene esquema propio en el generado: sale de
 * la operación.
 */
type OperacionMasaSalarial = operations['estructura.masa-salarial']

export type MasaSalarial = OperacionMasaSalarial['responses'][200]['content']['application/json']['datos']
export type MasaSalarialParams = NonNullable<OperacionMasaSalarial['parameters']['query']>
/** Personas, mensual, anual (× 12), porcentaje del total general y promedio. */
export type BloqueMasaSalarial = MasaSalarial['totales']['general']
/** Una fila de la vista por tipo de nombramiento o por régimen. */
export type FilaMasaSalarial = MasaSalarial['vistas']['tipo_nombramiento'][number]
/**
 * Una unidad con su subtotal. El árbol llega en una lista, en su orden: lo que
 * cuelga de una unidad son las filas que la siguen con más profundidad.
 */
export type UnidadMasaSalarial = MasaSalarial['vistas']['unidad'][number]
export type VinculoMasaSalarial = MasaSalarial['detalle'][number]
export type SubrogacionMasaSalarial = MasaSalarial['aparte']['subrogaciones']['detalle'][number]
export type ServidorSinVinculo = NonNullable<MasaSalarial['por_completar']['servidores_sin_vinculo']>[number]

// ── Cargos ───────────────────────────────────────
export type Cargo = {
  id: number
  nombre: string
  denominacion_generica?: string | null
  /** Código CIUO-08. Lo heredan las fichas médicas ocupacionales del puesto. */
  codigo_ciuo?: string | null
  mision?: string | null
  activo: boolean
  /**
   * Alguno de sus puestos está ocupado: renombrarlo cambia la denominación de
   * sus ocupantes, y pide el motivo de la corrección (fase 7.1b).
   */
  con_puestos_ocupados?: boolean
  /** Cuántos puestos lo usan: con alguno no se elimina. */
  puestos_count?: number
}

export type CargoParams = {
  search?: string
}

/** Un grado de la escala, con su RMU. Lo usan el puesto, la revisión y la escala nueva. */
export type GrupoOcupacional = {
  id: number
  grado_codigo: string
  grado_numerico: number | null
  grupo: string
  denominacion_generica: string | null
  rmu: number
  regimen: 'losep' | 'codigo_trabajo'
  nivel_complejidad: string | null
  rol_puesto: string | null
  activo: boolean
  /** Si sube con la nueva escala: la LOSEP, sin autoridades electas ni obreros (fase 7.3b). */
  admite_escala: boolean
}

// ── Partidas presupuestarias ─────────────────────
// Catálogo puro: sin monto asignado ni saldo por año fiscal. 'disponible'
// es el hint de disponibilidad que el área presupuestaria mantiene a mano
// y del que depende el guard del Art. 105 LOSEP en el backend.
export type PartidaPresupuestaria = {
  id: number
  codigo: string
  descripcion: string
  grupo_gasto: string
  activo: boolean
  disponible: boolean
  puestos_count?: number
}

export type PartidaPresupuestariaFormData = {
  codigo: string
  descripcion: string
  grupo_gasto?: string
  activo?: boolean
  disponible?: boolean
}

export type PartidaPresupuestariaParams = {
  search?: string
  grupo_gasto?: string
  activo?: boolean
  disponible?: boolean
  all?: boolean
}

// ── Firmantes de acciones de personal ────────────
export type RolFirmaAccionPersonal =
  | 'autoridad_nominadora'
  | 'responsable_talento_humano'

/**
 * Firmante derivado del organigrama: el jefe de la unidad anclada para ese
 * rol. No existe designación manual — se cambia cambiando el organigrama.
 */
export type FirmanteVigente = {
  rol_firma: RolFirmaAccionPersonal
  etiqueta: string
  unidad?: { id: number; nombre: string } | null
  servidor?: ServidorResumen | null
  cargo: string
  /** Firma por subrogación o encargo vigente sobre el puesto. */
  subrogado: boolean
  resuelto: boolean
  motivo_sin_resolver?: string | null
}

// ── Régimen disciplinario ────────────────────────
// Procedimientos distintos según el régimen del servidor: sumario
// administrativo (LOSEP); y, para los obreros bajo Código del Trabajo, el
// procedimiento del reglamento interno (fase 4.4) y el visto bueno ante el
// Inspector del Trabajo.
export type ProcedimientoDisciplinario = 'sumario_administrativo' | 'reglamento_interno'

/** Una falta del catálogo del reglamento interno de los obreros (fase 4.4). */
export type FaltaReglamentoInterno = components['schemas']['FaltaReglamentoInterno']

export type EstadoSumario =
  | 'abierto' | 'en_instruccion' | 'en_prueba'
  | 'con_informe' | 'resuelto' | 'apelado' | 'cerrado'

export type TipoFalta = 'leve' | 'grave'

export type TipoSancion =
  | 'amonestacion_verbal' | 'amonestacion_escrita'
  | 'multa' | 'suspension' | 'destitucion'

export type EstadoVistoBueno =
  | 'solicitado' | 'notificado' | 'en_investigacion'
  | 'concedido' | 'negado' | 'desistido' | 'impugnado'

export type CausalVistoBueno =
  | 'faltas_puntualidad_asistencia'
  | 'indisciplina_desobediencia'
  | 'falta_probidad'
  | 'injurias_graves'
  | 'ineptitud_manifiesta'
  | 'denuncia_injustificada_iess'
  | 'incumplimiento_seguridad'

export type ServidorResumen = {
  id: number
  nombre?: string | null
  segundo_nombre?: string | null
  apellido?: string | null
  segundo_apellido?: string | null
  cedula?: string | null
  /** El listado de sumarios lo trae para saber si es obrero (2026-10-04). */
  contrato_vigente?: { tipo_nombramiento: string } | null
}

/**
 * La sanción tal como la devuelve el listado, que carga la relación entera.
 * El tipo declaraba tres campos de los ocho, así que el resto llegaba al
 * navegador y la pantalla no tenía forma de enseñarlo.
 */
export type SancionDisciplinaria = {
  id: number
  /** La gravedad de la LOSEP; vacía en la sanción del reglamento interno. */
  tipo_falta: TipoFalta | null
  /** La falta del reglamento interno, en la sanción de un obrero (fase 4.4). */
  falta_reglamento_id?: number | null
  falta_reglamento?: FaltaReglamentoInterno | null
  tipo_sancion: TipoSancion
  porcentaje_multa?: string | number | null
  dias_suspension?: number | null
  fecha_efectiva?: string | null
  observaciones?: string | null
  /** La acción de personal que nació de la sanción (multa, suspensión o destitución). */
  movimiento_personal_id?: number | null
  movimiento_personal?: {
    id: number
    codigo_registro: string | null
    estado: EstadoAccionPersonal
    remuneracion_origen?: string | number | null
  } | null
  /** Lo que la sanción le quita a la remuneración —el porcentaje o los días—; null si no la toca. El valor lo calcula Financiero. */
  descuento_referencial?: DescuentoReferencial | null
  /** Sin efecto: se anuló su acción de personal (fase 2.5). */
  anulada_en?: string | null
  motivo_anulacion?: string | null
}

/** Espeja `SancionDisciplinaria::descuentoReferencial()`. */
export type DescuentoReferencial = {
  sancion: string
  detalle: string
  desde: string | null
  hasta: string | null
  /** La remuneración que la acción congeló, sobre la que se aplica. */
  base: number | null
}

export type Sumario = {
  id: number
  servidor_id: number
  servidor?: ServidorResumen | null
  /** El sumario de la LOSEP o el del reglamento interno de un obrero (fase 4.4). */
  procedimiento: ProcedimientoDisciplinario
  /** La falta del reglamento interno que se imputa al obrero. */
  falta_reglamento_id?: number | null
  falta_reglamento?: FaltaReglamentoInterno | null
  motivo: string
  estado: EstadoSumario
  fecha_apertura?: string | null
  notificado_sn?: boolean
  fecha_notificacion?: string | null
  fecha_termino_prueba?: string | null
  fecha_informe?: string | null
  fecha_resolucion?: string | null
  /** La vigente. La que quedó sin efecto va en `sanciones_sin_efecto`. */
  sancion?: SancionDisciplinaria | null
  sanciones_sin_efecto?: SancionDisciplinaria[]
}

export type VistoBueno = {
  id: number
  servidor_id: number
  servidor?: ServidorResumen | null
  causal: CausalVistoBueno
  estado: EstadoVistoBueno
  numero_tramite_mdt?: string | null
  inspectoria?: string | null
  inspector_nombre?: string | null
  fecha_solicitud: string
  fecha_notificacion?: string | null
  fecha_resolucion?: string | null
  hechos: string
  resolucion_detalle?: string | null
  /** Si la resolución del Inspector está adjunta en PDF; la ruta no sale del API. */
  tiene_documento?: boolean
  documento_nombre?: string | null
  /** Juicio o causa de la impugnación, y su fecha (2026-10-04). */
  impugnacion_referencia?: string | null
  fecha_impugnacion?: string | null
  movimiento_personal_id?: number | null
  movimiento_personal?: { id: number; codigo_registro?: string | null; estado?: EstadoAccionPersonal | null } | null
}

export type SumarioFormData = {
  servidor_id: number
  motivo: string
  fecha_apertura?: string | null
  /** La falta que se imputa a un obrero (fase 4.4). */
  falta_reglamento_id?: number | null
}

export type VistoBuenoFormData = {
  servidor_id: number
  causal: CausalVistoBueno
  hechos: string
  fecha_solicitud: string
  numero_tramite_mdt?: string | null
  inspectoria?: string | null
  inspector_nombre?: string | null
}

// ── Permisos ─────────────────────────────────────
export type PermisoItem = {
  id:     number
  nombre: string
  modulo: string
  roles:  string[]
}

export type PermisoGrupo = {
  modulo:   string
  permisos: PermisoItem[]
}

/** Rol del sistema tal como lo expone /admin/usuarios-roles. */
export type RolOpcion = {
  valor:    string
  etiqueta: string
}

export type UsuarioCreateData = {
  email:       string
  usuario_ti:  string
  roles:       string[]
  servidor_id?: number | null
  cedula?:     string | null
  permisos?:   string[]
}

// ── Documentos del servidor ──────────────────────
export type DocumentoServidor = {
  id:                number
  servidor_id:       number
  tipo_documento:    string
  nombre_archivo:    string
  tamanio_bytes?:    number
  mime_type?:        string
  fecha_vencimiento?: string | null
  descripcion?:      string | null
  estado?:           boolean
  /** Una cédula o papeleta con otra más nueva en el expediente (se calcula). */
  reemplazado?:      boolean
  subido_por?: {
    id:         number
    usuario_ti?: string
  } | null
  created_at?:    string
}

export type TipoDocumentoServidor =
  | 'cedula'
  | 'papeleta_votacion'
  | 'pasaporte'
  | 'titulo_academico'
  | 'certificado'
  | 'contrato'
  | 'nombramiento'
  | 'resolucion'
  | 'declaracion'
  | 'otro'

// ── Discapacidades ───────────────────────────────
export type DiscapacidadDetalle = {
  id:              number
  servidor_id:     number
  tipo_discapacidad: string
  porcentaje:      number
  numero_carnet?:  string | null
  created_at?:     string
}

// ── Enfermedades catastróficas ───────────────────
export type EnfermedadDetalle = {
  id:                  number
  servidor_id:         number
  nombre_enfermedad:   string
  codigo_cie10?:       string | null
  fecha_diagnostico?:  string | null
  observaciones?:      string | null
  created_at?:         string
}


// ── Asistencia ───────────────────────────────────
// Una fila por día de sp_SGTH_MarcacionesPorCedula (Sirha7). Las horas llegan
// como 'HH:mm:ss'. El driver de SQL Server entrega también los números como
// texto: DiaSemana (1 = lunes … 7 = domingo), minutos y totales son cadenas.
export type MarcacionBiometrica = {
  Fecha:                          string
  DiaSemana:                      string
  Cedula:                         string
  BADGENUMBER:                    string
  Nombre:                         string
  Departamento:                   string | null
  Regimen:                        string | null
  /** USERID del biométrico; más de uno si la persona se registró de nuevo. */
  UserIds:                        string
  Horario:                        string | null
  HoraEntradaProgramada:          string | null
  HoraAlmuerzoSalidaProgramada:   string | null
  HoraAlmuerzoRetornoProgramada:  string | null
  HoraSalidaProgramada:           string | null
  ToleranciaAtraso:               string | null
  Entrada:                        string | null
  AlmuerzoSalida:                 string | null
  AlmuerzoRetorno:                string | null
  Salida:                         string | null
  /** Minutos completos, sin descontar la tolerancia. */
  MinutosAtraso:                  string | null
  MinutosSalidaAnticipada:        string | null
  TotalMarcaciones:               string
  /** Todas las del día: '08:00:23 I, 12:35:17 O, …'. */
  Marcaciones:                    string | null
  /** Marcas con la tecla probablemente equivocada, para que TH las corrija. */
  MarcasPorRevisar:               string | null
  TipoPermiso:                    string | null
  PermisoDesde:                   string | null
  PermisoHasta:                   string | null
}

// `rechazado` y `falta_injustificada` faltaban aunque el backend los declara
// desde la primera migración. El segundo dejó de ser teórico al programar
// VencerPermisosJob: hasta entonces el job existía pero nadie lo corría, así
// que ningún permiso llegaba nunca a ese estado.
export type EstadoPermiso =
  | 'pendiente'
  | 'activo'
  | 'validado_trabajo_social'
  | 'anulado'
  | 'rechazado'
  | 'falta_injustificada'

export type TipoPermiso = 'personal' | 'oficial' | 'enfermedad' | 'calamidad'

/**
 * Un servidor de la propia unidad, como lo devuelve
 * `autoservicio/companeros-de-unidad`: solo lo necesario para elegir al jefe
 * inmediato de un permiso, sin cédula ni otros datos personales.
 */
export type CompaneroDeUnidad = {
  id:      number
  nombre:  string
  cargo:   string | null
  es_jefe: boolean
}

/**
 * La persona de un permiso o una vacación: lo que manda el API, no la ficha.
 * La cédula solo viene en el detalle del permiso.
 */
export type PersonaDeAsistencia = {
  id:       number
  nombre:   string
  apellido: string
  cedula?:  string | null
}

export type PermisoServidor = {
  id:               number
  servidor_id:      number
  jefe_id?:         number | null
  dirigido_a_talento_humano?: boolean
  creado_por?:      number | null
  tipo:             TipoPermiso
  fecha:            string
  hora_inicio:      string
  hora_fin:         string
  observacion?:     string | null
  estado:           EstadoPermiso
  folio?:           string | null
  vence_en?:        string | null
  confirmado_por?:  number | null
  confirmado_en?:   string | null
  validado_ts_por?: number | null
  validado_ts_en?:  string | null
  anulado_por?:     number | null
  anulado_en?:      string | null
  motivo_anulacion?: string | null
  rechazado_en?:    string | null
  motivo_rechazo?:  string | null
  revertido_en?:    string | null
  motivo_reversion?: string | null
  // Aprobación en Sirha7, el biométrico (PermisoSirha7Controller).
  sirha7_leave_id?:      number | null
  sirha7_leave_nombre?:  string | null
  sirha7_userid?:        number | null
  sirha7_aprobado_por?:  number | null
  sirha7_aprobado_en?:   string | null
  sirha7_dias_omitidos?: { dia: string; motivo: string }[] | null
  /** Activo, confirmado desde la fecha de corte y sin aprobar todavía. */
  pendiente_sirha7?:     boolean
  servidor?:        PersonaDeAsistencia
  unidad_administrativa_id?: number | null
  unidad_administrativa?:    { id: number; nombre?: string } | null
}

/** Un tipo de permiso de Sirha7 (dbo.LeaveClass). */
export type TipoPermisoSirha7 = { id: number; nombre: string }

/**
 * Un reposo médico propio, en «Mis permisos» del portal
 * (`GET autoservicio/mis-certificados-medicos`): días y estado, sin diagnóstico.
 */
export type MiCertificadoMedico = {
  id:           number
  folio:        string | null
  fecha_inicio: string
  fecha_fin:    string
  dias_reposo:  number
  emitido_en:   string | null
  estado:       'pendiente' | 'aprobado' | 'anulado'
  registro_sirha7:     'sgth' | 'manual' | null
  sirha7_leave_nombre: string | null
}

/**
 * Un certificado médico como lo ven TH y Trabajo Social al aprobarlo
 * (`GET asistencia/certificados-medicos`). Sin diagnóstico ni observaciones.
 */
export type CertificadoAprobacion = {
  id:           number
  folio:        string | null
  servidor_id:  number
  servidor: {
    id:       number
    nombre:   string
    apellido: string
    cedula:   string | null
    unidad:   string | null
  } | null
  fecha_inicio: string
  fecha_fin:    string
  dias_reposo:  number
  emitido_en:   string | null
  medico:       string | null
  anulado_en:   string | null
  aprobado_en:  string | null
  aprobado_por: string | null
  /** `sgth`: lo escribió el SGTH; `manual`: TH lo cargó a mano en Sirha7. */
  registro_sirha7:      'sgth' | 'manual' | null
  nota_aprobacion:      string | null
  sirha7_leave_nombre:  string | null
  sirha7_dias_omitidos: { dia: string; motivo: string }[] | null
  pendiente:             boolean
  /** Pendiente y emitido desde la fecha de corte: el SGTH lo puede escribir en Sirha7. */
  registrable_en_sirha7: boolean
}

/** Lo que se registrará en Sirha7 al aprobar un permiso (`GET permisos/{id}/sirha7`). */
export type PreviaSirha7 = {
  pendiente:        boolean
  /** Por qué no se puede aprobar, cuando `pendiente` es falso. */
  motivo:           string | null
  /**
   * Solo en la de un certificado: si el SGTH lo puede escribir en Sirha7 y, si
   * no, por qué (antes de la fecha de corte, o sin ella).
   */
  registrable_en_sirha7?: boolean
  motivo_sin_sirha7?:     string | null
  desde:            string
  hasta:            string
  hora_inicio:      string | null
  hora_fin:         string | null
  jornada_completa: boolean
  referencia:       string
  /** Sin diagnóstico ni observaciones: son datos de salud. */
  certificado: {
    folio:        string | null
    fecha_inicio: string | null
    fecha_fin:    string | null
    dias_reposo:  number | null
    medico:       string | null
  } | null
  /** Otros permisos vigentes de la persona en esos días. */
  cruces: {
    id:          number
    folio:       string | null
    tipo:        TipoPermiso
    fecha:       string
    hora_inicio: string
    hora_fin:    string
    estado:      EstadoPermiso
  }[]
}

export type MotivoVacacion =
  | 'vacaciones_anuales'
  | 'permiso_cargo_vacaciones'
  | 'licencia_sin_goce'
  | 'matrimonio'
  | 'capacitacion'
  | 'enfermedad'
  | 'maternidad'
  | 'paternidad'
  | 'estudios_sin_remuneracion'
  | 'calamidad_domestica'
  | 'licencia_con_goce'

/**
 * Los estados de una solicitud de vacaciones (`App\Enums\EstadoVacacion`).
 *
 * `autorizada` es donde nace: el jefe inmediato ya dio el visto bueno y lo
 * confirma firmando el impreso. `registrada` la pone Talento Humano al recibir
 * ese papel en ventanilla, y es cuando salen los días del saldo.
 */
export type EstadoVacacion =
  'autorizada' | 'registrada' | 'gozada' | 'anulada'

export type Vacacion = {
  id:               number
  servidor_id:      number
  jefe_id?:         number | null
  creado_por?:      number | null
  folio?:           string | null
  codigo_qr?:       string | null
  motivo:           MotivoVacacion
  fecha_inicio:     string
  fecha_fin:        string
  fecha_retorno?:   string | null
  fecha_emision?:   string | null
  dias_solicitados: number
  tipo_dias:        'habiles' | 'calendario'
  estado:           EstadoVacacion
  aprobado_por?:    number | null
  servidor?:        PersonaDeAsistencia
  unidad_administrativa_id?: number | null
  unidad_administrativa?:    { id: number; nombre?: string } | null
  persona_reemplaza_id?: number | null
  persona_reemplaza?:    PersonaDeAsistencia | null
  periodo_vacacion?:     PeriodoVacacion | null
  anulado_por?:          number | null
  anulado_en?:           string | null
  motivo_anulacion?:     string | null
  observacion?:          string | null
}

/**
 * «Mis vacaciones» del autoservicio (`AutoservicioService::obtenerMisVacaciones`):
 * las solicitudes del servidor con sesión, sin paginar. El saldo y los
 * períodos se leen aparte, del resumen de períodos, como en Talento Humano.
 */
export type MisVacaciones = {
  saldo_dias_disponibles: number
  historial_solicitudes:  Vacacion[]
}

// ── Períodos de vacaciones ───────────────────────
export type PeriodoVacacion = {
  id:                   number
  servidor_id:          number
  anio:                 number
  fecha_inicio_periodo: string
  fecha_fin_periodo:    string
  // El régimen de la PERSONA, que desde 2026-08-29 admite un tercer valor.
  regimen:              RegimenServidor
  anios_antiguedad:     number
  dias_generados:       number | string
  dias_utilizados:      number | string
  /** Perdidos por pasar el tope de acumulación: no son días gozados. */
  dias_vencidos?:       number | string
  dias_saldo:           number | string
  saldo_acumulado:      number | string
  estado:               'abierto' | 'cerrado' | 'vencido'
  servidor?:            ServidorConRelaciones
  dias_vacaciones_aprobadas?: number | null
  dias_permisos_personales?:  number | null
}

/**
 * Lo que cambiaría al forzar el recálculo de un período cerrado.
 *
 * Se pide antes de abrir la confirmación para poder nombrar el saldo concreto
 * de antes y de después, en vez de avisar de un cambio en abstracto.
 */
export type PrevisualizacionRecalculo = {
  anio:   number
  estado: string
  actual: {
    dias_generados:  number
    dias_utilizados: number
    dias_saldo:      number
  }
  propuesto: {
    dias_generados:  number
    dias_utilizados: number
    dias_saldo:      number
  }
}

export type ResumenPeriodos = {
  periodos:      PeriodoVacacion[]
  saldo_total:   number
  alerta_limite: boolean
  /** Tope de acumulación de su régimen: 60 en LOSEP, tres años en el CT. */
  tope?:         number | null
  excedente?:    number
  total_vacaciones_aprobadas?: number
  total_permisos_personales?:  number
}

/** Un servidor cerca o por encima de su tope de acumulación. */
export type ServidorSobreTope = {
  servidor_id: number
  nombre:      string
  cedula:      string
  unidad:      string | null
  regimen:     RegimenServidor
  saldo:       number
  tope:        number
  excedente:   number
}

/** Lo que dejó vencer el excedente de un servidor. */
export type VencimientoExcedente = {
  dias_vencidos: number
  saldo_antes:   number
  saldo_despues: number
  tope:          number
  tramos:        { anio: number; dias: number }[]
}

export type ConsolidadoPermiso = {
  servidor_id:     number
  servidor_nombre: string
  cedula:          string
  unidad:          string
  total_permisos:  number
  total_minutos:   number
  tiempo_total:    string
  total_dias:      number
}

export type ConsolidadoPermisoResponse = {
  consolidado: ConsolidadoPermiso[]
  totales: {
    total_permisos: number
    total_minutos:  number
    /** El total de horas en `HH:MM`, sin tope de 24. */
    tiempo_total:   string
    total_dias:     number
  }
  /**
   * Con filtro de lugar, cuántos servidores con permisos en el período quedan
   * fuera por no tener uno de los tres lugares en su contrato vigente. Null
   * sin filtro de lugar.
   */
  sin_lugar: number | null
  filtros: {
    fecha_inicio: string
    fecha_fin:    string
    tipo:         string
    servidor_id:  number | null
    unidad_administrativa_id: number | null
    regimen_laboral: string | null
    lugar_trabajo:   string | null
  }
}

/**
 * Lo que se pide al consolidado. Los opcionales no viajan cuando no se filtra
 * (`undefined`, no `null`). El servidor manda: con él, el backend ignora la
 * unidad, el régimen y el lugar.
 */
export type ConsolidadoPermisoParams = {
  fecha_inicio: string
  fecha_fin:    string
  tipo:         string
  /** Sin él, el informe es de toda la institución. */
  servidor_id?: number
  /** La unidad y todo lo que cuelga de ella. */
  unidad_administrativa_id?: number
  /** El régimen de la ficha del servidor, hoy. */
  regimen_laboral?: string
  /** El lugar de trabajo del contrato vigente. */
  lugar_trabajo?: string
}

// -- Error de Axios tipado -------------------------
export type ApiError = {
  response?: {
    data?: {
      mensaje?:  string
      error?:    string
      errores?:  Record<string, string[]>
    }
    status?: number
  }
  message?: string
}

export function getApiErrorMessage(
  error: unknown,
  fallback = 'Operación fallida.'
): string {
  const e = error as ApiError
  const data = e?.response?.data

  // Si hay errores de validación específicos (422),
  // mostramos el primero de ellos en vez del mensaje
  // genérico "Los datos enviados no son válidos."
  if (data?.errores) {
    const primerCampo = Object.values(data.errores)[0]
    if (Array.isArray(primerCampo) && primerCampo.length > 0) {
      return primerCampo[0]
    }
  }

  return (
    data?.mensaje ??
    data?.error ??
    e?.message ??
    fallback
  )
}

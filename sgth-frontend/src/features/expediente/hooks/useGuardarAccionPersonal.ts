import { useMutation, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import type { CatalogoAccionesPersonal } from '@/types/api'
import { movimientoService } from '../services/movimientoService'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import { admiteMarcacion, llevaNumeroDeContrato } from '../utils/nombramiento'
import { llevaPlazo } from '../utils/completarVinculoValores'
import { buscarClase } from '../utils/catalogoAcciones'
import { fijaTerminoParaPresentarse } from '../utils/plazoParaPresentarse'

/**
 * Los campos de contratación solo viajan en la clase que los pide —el ingreso—.
 * Enviarlos en un traslado los grabaría en una acción que nunca creará un
 * contrato, y el documento impreso acabaría con un número que no corresponde a
 * nada.
 */
function soloLoQueAplica(
  data: MovimientoFormData,
  pideContratacion: boolean,
  /** El ascenso trae el acta sin ser ingreso (fase 3.3). */
  pideActa = false,
  /** La adenda trae el plazo nuevo del contrato civil (fase 4.2). */
  pideAdenda = false,
): MovimientoFormData {
  if (pideContratacion) {
    // El supuesto y el acta solo son del provisional (fase 3.2); el backend
    // también los limpia.
    const provisional = data.tipo_nombramiento_propuesto === 'nombramiento_provisional'
    const conSupuesto = {
      ...data,
      // El número y el plazo, solo si el vínculo nace de un contrato (T9): uno
      // escrito antes de cambiar a permanente no viaja.
      numero_contrato: llevaNumeroDeContrato(data.tipo_nombramiento_propuesto) ? data.numero_contrato : null,
      fecha_fin_propuesta: llevaPlazo(data.tipo_nombramiento_propuesto ?? null) ? data.fecha_fin_propuesta : null,
      supuesto_provisional_propuesto: provisional ? data.supuesto_provisional_propuesto : null,
      acta_concurso_numero: provisional ? (data.acta_concurso_numero?.trim() || null) : null,
      acta_concurso_fecha: provisional ? data.acta_concurso_fecha : null,
    }

    // Cinturón, además del `setValue` al cambiar de nombramiento: un borrador
    // que ya venía con la marcación puesta y un nombramiento que no marca se
    // edita sin tocar ese selector, y entonces el `onChange` no corre. La
    // modalidad manda sobre lo que quedó guardado.
    return admiteMarcacion(data.tipo_nombramiento_propuesto)
      ? conSupuesto
      : { ...conSupuesto, puede_marcar: false }
  }

  return {
    ...data,
    numero_contrato: null,
    fecha_fin_propuesta: pideAdenda ? data.fecha_fin_propuesta : null,
    puede_marcar: null,
    tipo_nombramiento_propuesto: null,
    supuesto_provisional_propuesto: null,
    acta_concurso_numero: pideActa ? (data.acta_concurso_numero?.trim() || null) : null,
    acta_concurso_fecha: pideActa ? data.acta_concurso_fecha : null,
    cubre_movimiento_id: null,
  }
}

/**
 * Registra una acción de personal nueva o guarda los cambios de un borrador.
 *
 * Es la misma mutación para los dos casos porque es el mismo formulario: lo
 * único que cambia es el endpoint y lo que se dice al terminar.
 */
export function useGuardarAccionPersonal({
  servidorId,
  movimientoId,
  catalogo,
  onGuardado,
}: {
  servidorId: number
  /** Presente = se edita un borrador; ausente = se registra uno nuevo. */
  movimientoId?: number | null
  /** De aquí sale qué campos aplican a la clase elegida. */
  catalogo: CatalogoAccionesPersonal
  onGuardado: () => void
}) {
  const qc = useQueryClient()
  const edicion = movimientoId != null

  return useMutation({
    mutationFn: (data: MovimientoFormData) => {
      const clase = buscarClase(catalogo, data.clase)
      const limpio = {
        ...soloLoQueAplica(data, !!clase?.pide_contratacion, !!clase?.pide_acta_concurso, !!clase?.pide_adenda),
        // El consentimiento escrito, solo en el cambio de ocupación de un
        // obrero (fase 4.3).
        fecha_consentimiento: clase?.cambio_del_obrero === 'ocupacion' ? data.fecha_consentimiento : null,
        // La renuncia presentada, solo en el desahucio del obrero (fase 4.5).
        fecha_presentacion_renuncia: data.causal === 'desahucio' ? data.fecha_presentacion_renuncia : null,
        // La institución y la marca de estudios solo viajan en las clases que
        // las piden (fase 2.3): en otra acción se grabarían sin significar nada.
        institucion_destino: clase?.pide_institucion_destino ? (data.institucion_destino?.trim() || null) : null,
        para_estudios_o_eventos: clase?.admite_para_estudios_o_eventos ? !!data.para_estudios_o_eventos : false,
        // La credencial, el acta de posesión y lo de la licencia del Consejo
        // se fueron a «Autoridades electas» con sus campos (fase 4.1): este
        // formulario ya no los enseña, así que tampoco los manda.
        // El informe de la UATH, solo en el traslado (fase 3.1).
        informe_uath_numero: clase?.pide_informe_uath_para.length
          ? (data.informe_uath_numero?.trim() || null)
          : null,
        // La sentencia, solo en la restitución (fase 2.6), o la providencia
        // del reintegro del obrero (fase 4.5b): las fechas del camino que no
        // se tomó ya las borró el formulario.
        ...(clase?.pide_datos_judiciales
          ? {
              causa_judicial_numero: data.causa_judicial_numero?.trim() || null,
              unidad_judicial: data.unidad_judicial?.trim() || null,
            }
          : {
              causa_judicial_numero: null,
              unidad_judicial: null,
              fecha_sentencia: null,
              fecha_ejecutoria: null,
              fecha_providencia: null,
              remuneraciones_dejadas_de_percibir: null,
            }),
        // Solo del formulario: el backend lo deduce de las fechas.
        orden_judicial: undefined,
        // El término para presentarse, solo del ingreso por acción de personal
        // (fase 6.4); la razón, solo con más de 3 días.
        ...(fijaTerminoParaPresentarse(clase, data.tipo_nombramiento_propuesto)
          ? {
              dias_para_presentarse: data.dias_para_presentarse ?? 3,
              razon_dias_adicionales: (data.dias_para_presentarse ?? 3) > 3
                ? (data.razon_dias_adicionales?.trim() || null)
                : null,
            }
          : { dias_para_presentarse: null, razon_dias_adicionales: null }),
        // Vacía, el documento imprime la de la clase (fase 6.1).
        base_legal: data.base_legal?.trim() || null,
        acto_origen_tipo: data.acto_origen_tipo || null,
        acto_origen_numero: data.acto_origen_numero?.trim() || null,
        acto_origen_fecha: data.acto_origen_fecha || null,
      }

      if (edicion) {
        // La clase y la causal no se envían: cambiar la naturaleza del acto no
        // es editarlo, sino anularlo y registrar otro.
        const { clase: _clase, causal: _causal, ...editable } = limpio

        return movimientoService.actualizarBorrador(movimientoId, editable)
      }

      return movimientoService.crear(servidorId, limpio)
    },
    onSuccess: (guardado) => {
      // El acto no siempre es una acción de personal: el ingreso del ocasional
      // es el registro del contrato, y el de una autoridad electa, un acto de
      // autoridad. El aviso decía «Acción de personal registrada» para todos
      // (hallazgo T12).
      const instrumento = guardado.instrumento_etiqueta ?? 'Acción de personal'
      notificar.exito(
        edicion ? 'Borrador actualizado' : `${instrumento} en borrador`,
        edicion
          ? 'Los cambios quedaron guardados.'
          : 'Pendiente de revisión y aprobación.',
      )
      qc.invalidateQueries({ queryKey: ['movimientos'] })
      qc.invalidateQueries({ queryKey: ['movimiento'] })
      qc.invalidateQueries({ queryKey: ['bandeja-movimientos'] })
      onGuardado()
    },
    // Un 422 con errores por campo lo pinta el formulario, cada uno bajo su
    // casilla (`MovimientoModal`): en un formulario de unos treinta campos, el
    // aviso rojo no decía cuál estaba mal (regla 07; revisión de diseño,
    // 2026-12-02). Lo demás —un 403, un 500, un 422 sin campos— se notifica.
    onError: notificar.alFallarSalvoCampos(tituloDelFalloAlGuardar(edicion)),
  })
}

/** El título del fallo, el mismo para el aviso y para los errores sin campo. */
export function tituloDelFalloAlGuardar(edicion: boolean): string {
  return edicion ? 'No se pudo guardar el borrador' : 'No se pudo registrar la acción de personal'
}

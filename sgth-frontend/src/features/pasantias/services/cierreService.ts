import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse } from '@/types/api'
import type { DatosEvaluacion, EvaluacionAGuardar, MotivoTerminacion, Pasantia, RevisionCierre } from './tiposPasantia'

/**
 * La evaluación final del tutor, su informe impreso, el cierre y la
 * terminación antes de tiempo (docs/diseno-pasantias.md, 6.6 y 6.7).
 */
export const evaluacionService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<DatosEvaluacion>>(`/pasantias/${pasantiaId}/evaluacion`).then((r) => r.data.datos),

  guardar: (pasantiaId: number, datos: EvaluacionAGuardar) =>
    api.put<ApiResponse<DatosEvaluacion>>(`/pasantias/${pasantiaId}/evaluacion`, datos).then((r) => r.data.datos),

  /** El «Informe final de la práctica», para la firma del tutor y del jefe, con el nombre que le pone el backend. */
  informe: (pasantiaId: number) =>
    api
      .get<Blob>(`/pasantias/${pasantiaId}/evaluacion/informe`, { responseType: 'blob' })
      .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) ?? 'informe-final-practica.pdf' })),
}

/** Solo Talento Humano. */
export const cierreService = {
  revision: (pasantiaId: number) =>
    api.get<ApiResponse<RevisionCierre>>(`/pasantias/${pasantiaId}/cierre`).then((r) => r.data.datos),

  cerrar: (pasantiaId: number) =>
    api.post<ApiResponse<Pasantia>>(`/pasantias/${pasantiaId}/cerrar`).then((r) => r.data.datos),

  terminar: (pasantiaId: number, datos: { fecha_fin_real: string; motivo: MotivoTerminacion; detalle: string }) =>
    api.post<ApiResponse<Pasantia>>(`/pasantias/${pasantiaId}/terminar`, datos).then((r) => r.data.datos),
}

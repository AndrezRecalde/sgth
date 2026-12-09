/**
 * Las pestañas de «Mi perfil». Viven aquí y no en `MiPerfilView`, que es de
 * cliente: la página, que es de servidor, recibiría solo una referencia y no
 * la lista.
 */
export const PESTANAS_MI_PERFIL = ['datos', 'formacion', 'cargas', 'documentos'] as const

export type PestanaMiPerfil = (typeof PESTANAS_MI_PERFIL)[number]

export const esPestanaMiPerfil = (v: string | undefined): v is PestanaMiPerfil =>
  PESTANAS_MI_PERFIL.some((p) => p === v)

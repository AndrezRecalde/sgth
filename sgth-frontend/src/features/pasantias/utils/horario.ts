/** Horas entre dos `HH:MM`; 0 si falta alguna o están al revés. */
export function horasEntre(entrada?: string | null, salida?: string | null): number {
  if (!entrada || !salida) return 0
  const minutos = (h: string) => Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5))

  return Math.max(0, (minutos(salida) - minutos(entrada)) / 60)
}

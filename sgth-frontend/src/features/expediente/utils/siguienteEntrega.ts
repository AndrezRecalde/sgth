/**
 * La que se abre después de resolver una entrega con «y seguir»
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.3): la que le sigue
 * en la bandeja y, al llegar al final, la primera. Nunca la misma; null si no
 * queda otra.
 */
export function siguienteEntrega<T extends { id: number }>(entregas: T[], actualId: number): T | null {
  const i = entregas.findIndex((e) => e.id === actualId)
  if (i === -1) return entregas[0] ?? null

  return [...entregas.slice(i + 1), ...entregas.slice(0, i)][0] ?? null
}

import type { TipoContrato } from '../services/tipos'

/** Los procedimientos de `App\Enums\TipoContrato` (2026-12-18). */
export const TIPOS_CONTRATO: { value: TipoContrato; label: string }[] = [
  { value: 'subasta_inversa_electronica', label: 'Subasta Inversa Electrónica' },
  { value: 'infima_cuantia',              label: 'Ínfima Cuantía' },
  { value: 'regimen_especial',            label: 'Régimen Especial' },
]

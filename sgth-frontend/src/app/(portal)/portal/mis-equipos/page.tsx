import { redirect } from 'next/navigation'
import { ROUTES } from '@/config/routes'

// «Mis equipos» se fundió en «Mis bienes» (docs/diseno-bienes-olympo.md, D1),
// que trae los mismos equipos de TIC y sus acciones. La ruta queda para que no
// se rompa ningún enlace guardado.
export default function MisEquiposPage() {
  redirect(ROUTES.PORTAL.MIS_BIENES)
}

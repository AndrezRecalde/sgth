import { describe, expect, it } from 'vitest'
import permisosPorRol from '@/test/permisos-por-rol.json'
import {
  buildNav,
  findNavTrail,
  flattenNav,
  getSubsistemasDisponibles,
  inicioDelSubsistema,
  JEFATURA,
  puedeAbrirPantalla,
  rolesDelMenu,
  TUTORIA,
} from './nav'
import { ROUTES, type Subsistema } from './routes'

/*
| El menú decide qué ve cada quien, a qué subsistemas entra, por qué pantalla
| y qué pantallas puede abrir (docs/plan-roles-y-accesos.md, PR 9). Los
| permisos de cada rol son los de `RolPermisoSeeder`: el backend vigila que
| `permisos-por-rol.json` no se le desfase (PermisosPorRolDelFrontendTest).
*/

type Rol = keyof typeof permisosPorRol

const ROLES = Object.keys(permisosPorRol) as Rol[]

// Se dan junto con su rol base y no traen los permisos de todo servidor:
// `medico-ocupacional` va siempre con `medico` (2026-10-29).
const COMPLEMENTARIOS: Rol[] = ['medico-ocupacional']

const ROLES_CON_BASE = ROLES.filter((rol) => !COMPLEMENTARIOS.includes(rol))

const SUBSISTEMAS: Subsistema[] = ['sgth', 'salud', 'tic', 'comunicacion', 'portal']

/** Lo que trae la sesión de alguien con estos roles: sus permisos, sumados. */
function sesion(...roles: Rol[]): [string[], string[]] {
  const permisos = new Set(roles.flatMap((rol) => permisosPorRol[rol]))
  return [[...permisos], roles]
}

const pantallas = (subsistema: Subsistema, ...roles: Rol[]) =>
  flattenNav(subsistema, ...sesion(...roles)).map((pantalla) => pantalla.href)

describe('las guardas del menú', () => {
  // Desde el PR 9 una entrada sin guarda no es un descuido menor: el
  // subsistema se ofrece a quien ve una pantalla, así que esa entrada se lo
  // abriría a cualquier usuario.
  it.each(SUBSISTEMAS)('toda pantalla de %s declara la suya', (subsistema) => {
    expect(flattenNav(subsistema, [], [])).toEqual([])
  })
})

describe('buildNav', () => {
  it('filtra los hijos por su propia guarda', () => {
    const medico = pantallas('salud', 'medico')

    expect(medico).toContain(ROUTES.SALUD.FARMACIA)
    expect(medico).toContain(ROUTES.SALUD.FARMACIA_DESPACHO)
    expect(medico).not.toContain(ROUTES.SALUD.FARMACIA_ADQUISICIONES)
  })

  it('quita el padre que se queda sin hijos visibles', () => {
    const grupos = buildNav('sgth', ...sesion('recepcion'))
    const items = grupos.flatMap((grupo) => grupo.items.map((item) => item.label))

    expect(items).not.toContain('Estructura')
    // El Inicio, por `confirmar-recepcion`, y Permisos.
    expect(pantallas('sgth', 'recepcion')).toEqual([ROUTES.SGTH.HOME, ROUTES.SGTH.ASISTENCIA_PERMISOS])
  })

  it('con permisos alternativos, basta con tener uno', () => {
    const conLosDeTodos = flattenNav('sgth', ['ver-asistencia-todos'], []).map((p) => p.href)
    const conLosDeSuUnidad = flattenNav('sgth', ['ver-asistencia-unidad'], []).map((p) => p.href)

    expect(conLosDeTodos).toContain(ROUTES.SGTH.ASISTENCIA)
    expect(conLosDeSuUnidad).toContain(ROUTES.SGTH.ASISTENCIA)
  })

  it('una entrada por rol solo la ve ese rol', () => {
    expect(pantallas('salud', 'medico')).toContain(ROUTES.SALUD.CONSULTAS)
    expect(pantallas('salud', 'odontologo')).not.toContain(ROUTES.SALUD.CONSULTAS)
    expect(pantallas('salud', 'odontologo')).toContain(ROUTES.SALUD.ODONTOLOGIA)
  })

  it('no le da al rol lo que el backend le quitó', () => {
    // admin-ti es solo técnico desde el PR 3, y el Consolidado le respondía
    // 403 a Recepción.
    expect(pantallas('sgth', 'admin-ti')).not.toContain(ROUTES.SGTH.ESTRUCTURA)
    expect(pantallas('sgth', 'recepcion')).not.toContain(ROUTES.SGTH.ASISTENCIA_CONSOLIDADO)
    // Trabajo Social: lo suyo de Asistencia y, desde el 2026-12-16, las cargas
    // familiares, sin el expediente.
    expect(pantallas('sgth', 'trabajo-social')).toEqual([
      ROUTES.SGTH.HOME,
      ROUTES.SGTH.CARGAS_POR_VALIDAR,
      ROUTES.SGTH.FAMILIA_Y_CONDICION,
      ROUTES.SGTH.ASISTENCIA_PERMISOS,
      ROUTES.SGTH.ASISTENCIA_LICENCIAS,
    ])
  })

  it('sinPermiso esconde la entrada a quien tiene ese permiso', () => {
    // «Familia y condición» repetiría el expediente a quien lo abre.
    const soloCargas = flattenNav('sgth', ['gestionar-cargas-familiares'], []).map((p) => p.href)
    const conExpediente = flattenNav('sgth', ['gestionar-cargas-familiares', 'ver-expediente-todos'], []).map((p) => p.href)

    expect(soloCargas).toContain(ROUTES.SGTH.FAMILIA_Y_CONDICION)
    expect(conExpediente).not.toContain(ROUTES.SGTH.FAMILIA_Y_CONDICION)
    expect(conExpediente).toContain(ROUTES.SGTH.CARGAS_POR_VALIDAR)
  })

  it('«Familia y condición» la ve Trabajo Social y no Talento Humano, que tiene el expediente', () => {
    for (const rol of ROLES) {
      const ve = pantallas('sgth', rol).includes(ROUTES.SGTH.FAMILIA_Y_CONDICION)
      expect(ve, rol).toBe(rol === 'trabajo-social')
    }

    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.FAMILIA_Y_CONDICION, ...sesion('trabajo-social'))).toBe(true)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.EXPEDIENTE_SERVIDOR(7), ...sesion('trabajo-social'))).toBe(false)
  })

  it('ofrece Usuarios en Tecnologías, solo a quien gestiona las cuentas', () => {
    // Se mudó del SGTH en el PR 10: allí a admin-ti le quedan los comunicados.
    expect(pantallas('tic', 'admin-ti')).toContain(ROUTES.TIC.USUARIOS)
    expect(pantallas('sgth', 'admin-ti')).toEqual([ROUTES.SGTH.COMUNICADOS])
    expect(pantallas('tic', 'jefe-tic')).not.toContain(ROUTES.TIC.USUARIOS)
    expect(pantallas('tic', 'tecnico-dtic')).not.toContain(ROUTES.TIC.USUARIOS)
  })

  it('Préstamos no lo ve el técnico de TIC: va con su permiso, no con el de inventario', () => {
    // Pedido del 2026-12-12. Consultan el auditor y el coordinador; tramitan el
    // jefe, admin-ti y el técnico al que TI le dé `gestionar-prestamos`.
    const PRESTAMOS = [ROUTES.TIC.PRESTAMOS, ROUTES.TIC.PRESTAMOS_AGENDA, ROUTES.TIC.PRESTAMOS_REPORTE]

    for (const rol of ROLES) {
      const tic = pantallas('tic', rol)
      const loVe = ['jefe-tic', 'admin-ti', 'auditor', 'coordinador-mesa-ayuda'].includes(rol)
      for (const href of PRESTAMOS) {
        expect(tic.includes(href), `${rol} ${href}`).toBe(loVe)
      }
    }

    // El inventario solo ya no basta; el permiso suelto, sí.
    expect(flattenNav('tic', ['ver-inventario-ti', 'gestionar-inventario-ti'], []).map((p) => p.href)).not.toContain(ROUTES.TIC.PRESTAMOS)
    expect(flattenNav('tic', [...permisosPorRol['tecnico-dtic'], 'gestionar-prestamos'], []).map((p) => p.href))
      .toEqual(expect.arrayContaining(PRESTAMOS))
  })

  it('ofrece el directorio a todos en el Portal y su gestión solo al jefe de TIC y a admin-ti', () => {
    // PR 11: salió del SGTH, donde lo editaba también Talento Humano. Desde el
    // 2026-12-12 el técnico tampoco lo trae: TI se lo da desde Usuarios.
    for (const rol of ROLES_CON_BASE) {
      expect(pantallas('portal', rol), rol).toContain(ROUTES.PORTAL.DIRECTORIO)
    }

    for (const rol of ['jefe-tic', 'admin-ti'] as const) {
      expect(pantallas('tic', rol), rol).toContain(ROUTES.TIC.DIRECTORIO)
    }

    for (const rol of ['tecnico-dtic', 'coordinador-mesa-ayuda', 'auditor'] as const) {
      expect(pantallas('tic', rol), rol).not.toContain(ROUTES.TIC.DIRECTORIO)
    }
    expect(flattenNav('tic', ['gestionar-directorio'], []).map((p) => p.href)).toContain(ROUTES.TIC.DIRECTORIO)
    expect(pantallas('sgth', 'admin-uath')).not.toContain('/sgth/estructura/directorio')
  })

  it('Bienes institucionales va en su sección Olympo, aparte de Inventario, y solo con su permiso', () => {
    // Pedido del 2026-12-12. El permiso es individual: ningún rol lo trae.
    const seccion = (permisos: string[], nombre: string) =>
      buildNav('tic', permisos, []).find((grupo) => grupo.label === nombre)?.items.map((item) => item.label)

    const conPermiso = ['ver-bienes-institucionales', 'ver-inventario-ti']
    expect(seccion(conPermiso, 'Olympo')).toEqual(['Bienes institucionales'])
    expect(seccion(conPermiso, 'Inventario')).not.toContain('Bienes institucionales')
    expect(puedeAbrirPantalla('tic', ROUTES.TIC.BIENES_INSTITUCIONALES, conPermiso, [])).toBe(true)

    // Sin el permiso, la sección no aparece, ni vacía.
    for (const rol of ROLES) {
      expect(buildNav('tic', ...sesion(rol)).map((grupo) => grupo.label), rol).not.toContain('Olympo')
    }
  })

  it('al técnico de SSO le ofrece Riesgos laborales y nada más del SGTH', () => {
    // PR 12: el módulo pedía los roles de Talento Humano, y ahora sus permisos.
    const tecnico = pantallas('sgth', 'tecnico-sso')

    expect(tecnico).toContain(ROUTES.SGTH.RIESGOS_LABORALES_ACCIDENTES)
    expect(tecnico).toContain(ROUTES.SGTH.RIESGOS_LABORALES_AUSENTISMO)
    expect(tecnico.filter((href) => !href.startsWith(ROUTES.SGTH.RIESGOS_LABORALES))).toEqual([])
    expect(inicioDelSubsistema('sgth', ...sesion('tecnico-sso'))).toBe(ROUTES.SGTH.RIESGOS_LABORALES)

    for (const rol of ['admin-uath', 'asistente-uath', 'auditor'] as const) {
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.RIESGOS_LABORALES)
    }
  })

  it('la masa salarial la ven admin-uath, el auditor y Financiero, que no ve nada más del SGTH', () => {
    // docs/diseno-masa-salarial.md, D2 (2026-11-17): con su propio permiso.
    expect(pantallas('sgth', 'financiero')).toEqual([ROUTES.SGTH.ESTRUCTURA_MASA_SALARIAL])
    expect(inicioDelSubsistema('sgth', ...sesion('financiero'))).toBe(ROUTES.SGTH.ESTRUCTURA_MASA_SALARIAL)

    for (const rol of ['admin-uath', 'auditor'] as const) {
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.ESTRUCTURA_MASA_SALARIAL)
    }
    expect(pantallas('sgth', 'asistente-uath')).not.toContain(ROUTES.SGTH.ESTRUCTURA_MASA_SALARIAL)
  })

  it('las pantallas de pasantías las ven Talento Humano y el auditor, y nadie más', () => {
    // docs/diseno-pasantias.md, 6.12: `ver-pasantias`. El tutor y el jefe no
    // las necesitan: lo suyo va en el Portal.
    for (const rol of ['admin-uath', 'asistente-uath', 'auditor'] as const) {
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.PASANTIAS)
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.PASANTIAS_CONVENIOS)
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.PASANTIAS_INSTITUCIONES)
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.PASANTIAS_REPORTES)
    }

    for (const rol of ROLES.filter((r) => !['admin-uath', 'asistente-uath', 'auditor'].includes(r))) {
      expect(pantallas('sgth', rol), rol).not.toContain(ROUTES.SGTH.PASANTIAS)
      expect(pantallas('sgth', rol), rol).not.toContain(ROUTES.SGTH.PASANTIAS_CONVENIOS)
      expect(pantallas('sgth', rol), rol).not.toContain(ROUTES.SGTH.PASANTIAS_REPORTES)
    }
  })

  it('al técnico de Asistencia le ofrece Asistencia entera y nada más del SGTH', () => {
    // Decisión del 2026-10-30: el módulo con sus acciones, sin el resto de TH.
    expect(pantallas('sgth', 'tecnico-asistencia')).toEqual([
      ROUTES.SGTH.HOME,
      ROUTES.SGTH.ASISTENCIA,
      ROUTES.SGTH.ASISTENCIA_PERMISOS,
      ROUTES.SGTH.ASISTENCIA_VACACIONES,
      ROUTES.SGTH.ASISTENCIA_LICENCIAS,
      ROUTES.SGTH.ASISTENCIA_PERIODOS,
      ROUTES.SGTH.ASISTENCIA_FERIADOS,
      ROUTES.SGTH.ASISTENCIA_CONSOLIDADO,
    ])
    // Desde el 2026-12-16 entra por el Inicio, con «Ausentes hoy» y sus bandejas.
    expect(inicioDelSubsistema('sgth', ...sesion('tecnico-asistencia'))).toBe(ROUTES.SGTH.HOME)
  })

  it('Feriados sale a quien ve la asistencia de todos, y a quien se le da el permiso', () => {
    for (const rol of ['admin-uath', 'asistente-uath', 'tecnico-asistencia', 'auditor'] as const) {
      expect(pantallas('sgth', rol), rol).toContain(ROUTES.SGTH.ASISTENCIA_FERIADOS)
    }
    expect(pantallas('sgth', 'recepcion')).not.toContain(ROUTES.SGTH.ASISTENCIA_FERIADOS)
    // Gestionarlo va por permiso, no por rol: por rol, solo el administrador.
    expect(permisosPorRol['admin-uath']).toContain('gestionar-feriados')
    expect(permisosPorRol['asistente-uath']).not.toContain('gestionar-feriados')
    expect(flattenNav('sgth', ['gestionar-feriados'], []).map((p) => p.href)).toContain(ROUTES.SGTH.ASISTENCIA_FERIADOS)
  })

  it('el expediente y la asistencia propios del Portal van con sus permisos', () => {
    // PR 16: `ver-expediente-propio` y `ver-asistencia-propia` estaban en
    // todos los roles y no los miraba nadie.
    const soloAutoservicio = flattenNav('portal', ['acceso-autoservicio'], []).map((p) => p.href)
    expect(soloAutoservicio).not.toContain(ROUTES.PORTAL.MI_PERFIL)
    expect(soloAutoservicio).not.toContain(ROUTES.PORTAL.DOCUMENTOS)
    expect(soloAutoservicio).not.toContain(ROUTES.PORTAL.MIS_MARCACIONES)

    for (const rol of ROLES_CON_BASE) {
      const portal = pantallas('portal', rol)
      expect(portal, rol).toContain(ROUTES.PORTAL.MI_PERFIL)
      expect(portal, rol).toContain(ROUTES.PORTAL.DOCUMENTOS)
      expect(portal, rol).toContain(ROUTES.PORTAL.MIS_MARCACIONES)
    }
  })

  it('el expediente va por sus permisos y lo ve solo talento humano', () => {
    // docs/revision-permisos-sin-uso.md, D2 y D4: antes las tres entradas
    // pedían el rol `admin-uath|asistente-uath`.
    const expediente = [
      ROUTES.SGTH.EXPEDIENTE,
      ROUTES.SGTH.FORMACION_POR_VALIDAR,
      ROUTES.SGTH.BRECHAS_PERFIL,
    ]

    for (const rol of ROLES) {
      const sgth = pantallas('sgth', rol)
      const deTalentoHumano = rol === 'admin-uath' || rol === 'asistente-uath'
      for (const href of expediente) {
        expect(sgth.includes(href), `${rol} ${href}`).toBe(deTalentoHumano)
      }
      // «Cargas por validar» la tiene también Trabajo Social (2026-12-16).
      expect(sgth.includes(ROUTES.SGTH.CARGAS_POR_VALIDAR), rol)
        .toBe(deTalentoHumano || rol === 'trabajo-social')
    }

    expect(flattenNav('sgth', ['gestionar-cargas-familiares'], []).map((p) => p.href))
      .toEqual([ROUTES.SGTH.HOME, ROUTES.SGTH.CARGAS_POR_VALIDAR, ROUTES.SGTH.FAMILIA_Y_CONDICION])
  })

  it('régimen disciplinario va por ver-sumarios y lo ve solo admin-uath', () => {
    // docs/revision-permisos-sin-uso.md, D8: antes la entrada pedía el rol.
    for (const rol of ROLES) {
      expect(pantallas('sgth', rol).includes(ROUTES.SGTH.DISCIPLINARIO), rol).toBe(rol === 'admin-uath')
    }
    expect(flattenNav('sgth', ['ver-sumarios'], []).map((p) => p.href)).toEqual([ROUTES.SGTH.HOME, ROUTES.SGTH.DISCIPLINARIO])
  })

  it('la farmacia va por permiso: uno suelto basta, sin el rol', () => {
    // PR 17a: antes las entradas pedían roles del Dispensario.
    expect(flattenNav('salud', ['ver-inventario-med'], []).map((p) => p.href)).toEqual([ROUTES.SALUD.FARMACIA])
    expect(flattenNav('salud', ['ver-recetas'], []).map((p) => p.href)).toEqual([ROUTES.SALUD.FARMACIA_DESPACHO])
    expect(pantallas('salud', 'admin-dispensario')).toContain(ROUTES.SALUD.FARMACIA_ADQUISICIONES)
    expect(pantallas('salud', 'enfermera')).not.toContain(ROUTES.SALUD.FARMACIA_ADQUISICIONES)
  })

  it('Enfermería va por el permiso del triaje (PR 17b)', () => {
    expect(flattenNav('salud', ['registrar-triaje'], []).map((p) => p.href)).toEqual([
      ROUTES.SALUD.ENFERMERIA,
      ROUTES.SALUD.ENFERMERIA_COLA,
      ROUTES.SALUD.ENFERMERIA_SSO,
    ])
    expect(pantallas('salud', 'enfermera')).toContain(ROUTES.SALUD.ENFERMERIA_SSO)
    expect(pantallas('salud', 'medico')).not.toContain(ROUTES.SALUD.ENFERMERIA)
  })

  it('Exámenes va por permiso; Consultas y Odontología siguen por especialidad (PR 17c)', () => {
    expect(flattenNav('salud', ['ver-examenes'], []).map((p) => p.href)).toEqual([ROUTES.SALUD.EXAMENES])
    for (const rol of ['medico', 'odontologo', 'admin-dispensario'] as const) {
      expect(pantallas('salud', rol), rol).toContain(ROUTES.SALUD.EXAMENES)
    }
    expect(pantallas('salud', 'enfermera')).not.toContain(ROUTES.SALUD.EXAMENES)
    // La cola es de la especialidad: el permiso solo no la abre.
    expect(flattenNav('salud', ['crear-consulta'], []).map((p) => p.href)).not.toContain(ROUTES.SALUD.CONSULTAS)
  })

  it('el Dispensario queda por permisos salvo las colas por especialidad (PR 17d)', () => {
    expect(flattenNav('salud', ['ver-tablero-dispensario'], []).map((p) => p.href)).toEqual([ROUTES.SALUD.HOME])
    expect(flattenNav('salud', ['ver-reportes-dispensario'], []).map((p) => p.href)).toEqual([ROUTES.SALUD.REPORTES])
    expect(flattenNav('salud', ['ver-fichas-sso-med'], []).map((p) => p.href)).toContain(ROUTES.SALUD.FEMO)
    expect(pantallas('salud', 'odontologo')).not.toContain(ROUTES.SALUD.FEMO)
    expect(inicioDelSubsistema('salud', ...sesion('admin-dispensario'))).toBe(ROUTES.SALUD.HOME)
  })

  it('la salud ocupacional es del médico ocupacional, no de todo médico (2026-10-29)', () => {
    const general = pantallas('salud', 'medico')
    const ocupacional = pantallas('salud', 'medico', 'medico-ocupacional')

    for (const ruta of [ROUTES.SALUD.SSO, ROUTES.SALUD.FEMO, ROUTES.SALUD.SSO_COBERTURA, ROUTES.SALUD.SSO_TABLERO]) {
      expect(general, ruta).not.toContain(ruta)
      expect(ocupacional, ruta).toContain(ruta)
    }
    // Sigue siendo médico: su cola y su inicio no cambian.
    expect(ocupacional).toContain(ROUTES.SALUD.CONSULTAS)
    expect(inicioDelSubsistema('salud', ...sesion('medico', 'medico-ocupacional'))).toBe(ROUTES.SALUD.CONSULTAS)
  })

  it('al auxiliar de farmacia le ofrece toda la Farmacia y sus reportes, nada clínico', () => {
    // PR 13: el mostrador, sin historias, consultas, agenda ni exámenes. Desde
    // el 2026-10-29, también las adquisiciones y los reportes de Farmacia.
    expect(pantallas('salud', 'auxiliar-farmacia')).toEqual([
      ROUTES.SALUD.FARMACIA,
      ROUTES.SALUD.FARMACIA_ADQUISICIONES,
      ROUTES.SALUD.FARMACIA_DESPACHO,
      ROUTES.SALUD.REPORTES,
    ])
    expect(inicioDelSubsistema('salud', ...sesion('auxiliar-farmacia'))).toBe(ROUTES.SALUD.FARMACIA)
  })
})

describe('getSubsistemasDisponibles', () => {
  const ESPERADOS: Record<Rol, Subsistema[]> = {
    'admin-dispensario':     ['salud', 'portal'],
    'admin-ti':              ['sgth', 'tic', 'comunicacion', 'portal'],
    'admin-uath':            ['sgth', 'comunicacion', 'portal'],
    'asistente-uath':        ['sgth', 'portal'],
    'auditor':               ['sgth', 'tic', 'comunicacion', 'portal'],
    'auxiliar-farmacia':     ['salud', 'portal'],
    'comunicacion-social':   ['comunicacion', 'portal'],
    'coordinador-mesa-ayuda': ['tic', 'portal'],
    'enfermera':             ['salud', 'portal'],
    // Entra al SGTH solo por la masa salarial (2026-11-17).
    'financiero':            ['sgth', 'portal'],
    'jefe-tic':              ['tic', 'portal'],
    'medico':                ['salud', 'portal'],
    // Complementario: solo, sin `medico`, ni siquiera trae el Portal. El
    // backend no deja asignarlo así (RolesComplementariosConSuBase).
    'medico-ocupacional':    ['salud'],
    'odontologo':            ['salud', 'portal'],
    'recepcion':             ['sgth', 'portal'],
    'responsable-identidad': ['comunicacion', 'portal'],
    'servidor':              ['portal'],
    'tecnico-asistencia':    ['sgth', 'portal'],
    'tecnico-dtic':          ['tic', 'portal'],
    'tecnico-sso':           ['sgth', 'portal'],
    'trabajo-social':        ['sgth', 'portal'],
  }

  it('cubre todos los roles del seeder', () => {
    expect(Object.keys(ESPERADOS).sort()).toEqual([...ROLES].sort())
  })

  it.each(ROLES)('ofrece a %s los subsistemas donde ve alguna pantalla', (rol) => {
    expect(getSubsistemasDisponibles(...sesion(rol))).toEqual(ESPERADOS[rol])
  })

  it('suma los de cada rol de quien tiene varios', () => {
    expect(getSubsistemasDisponibles(...sesion('medico', 'admin-uath')))
      .toEqual(['sgth', 'salud', 'comunicacion', 'portal'])
  })

  it('sin permisos ni roles no ofrece ninguno', () => {
    expect(getSubsistemasDisponibles([], [])).toEqual([])
  })
})

describe('inicioDelSubsistema', () => {
  it('lleva a cada profesional del Dispensario a su pantalla de trabajo', () => {
    expect(inicioDelSubsistema('salud', ...sesion('medico'))).toBe(ROUTES.SALUD.CONSULTAS)
    expect(inicioDelSubsistema('salud', ...sesion('odontologo'))).toBe(ROUTES.SALUD.ODONTOLOGIA)
    expect(inicioDelSubsistema('salud', ...sesion('enfermera'))).toBe(ROUTES.SALUD.ENFERMERIA)
  })

  it('deja en el home a quien lo tiene en el menú', () => {
    expect(inicioDelSubsistema('salud', ...sesion('admin-dispensario'))).toBe(ROUTES.SALUD.HOME)
    expect(inicioDelSubsistema('tic', ...sesion('jefe-tic'))).toBe(ROUTES.TIC.HOME)
  })

  it('lleva a la portada del Portal, que no es una entrada del menú', () => {
    for (const rol of ROLES) {
      expect(inicioDelSubsistema('portal', ...sesion(rol))).toBe(ROUTES.PORTAL.HOME)
    }
  })

  it('entra al SGTH por el Inicio quien tiene alguno de sus bloques, y por su primera pantalla quien no', () => {
    // docs/diseno-inicio-talento-humano.md, sección 5.
    const conInicio = ['admin-uath', 'asistente-uath', 'auditor', 'tecnico-asistencia', 'trabajo-social', 'recepcion']
    for (const rol of conInicio) {
      expect(inicioDelSubsistema('sgth', ...sesion(rol as Rol)), rol).toBe(ROUTES.SGTH.HOME)
    }

    // El técnico de SSO entra por Riesgos laborales, Financiero por la masa
    // salarial y admin-ti por los comunicados: ninguno tiene un bloque.
    expect(inicioDelSubsistema('sgth', ...sesion('tecnico-sso'))).toBe(ROUTES.SGTH.RIESGOS_LABORALES)
    expect(inicioDelSubsistema('sgth', ...sesion('financiero'))).toBe(ROUTES.SGTH.ESTRUCTURA_MASA_SALARIAL)
    expect(inicioDelSubsistema('sgth', ...sesion('admin-ti'))).toBe(ROUTES.SGTH.COMUNICADOS)

    // Los del Dispensario no entran al Inicio por las certificaciones.
    expect(pantallas('sgth', 'admin-dispensario')).not.toContain(ROUTES.SGTH.HOME)
    expect(pantallas('sgth', 'medico-ocupacional')).not.toContain(ROUTES.SGTH.HOME)
  })

  it('sin pantallas en el subsistema, devuelve su home', () => {
    expect(inicioDelSubsistema('salud', ...sesion('servidor'))).toBe(ROUTES.SALUD.HOME)
  })
})

describe('findNavTrail', () => {
  it('en una ruta de detalle, devuelve la entrada del listado', () => {
    const miga = findNavTrail('sgth', ...sesion('admin-uath'), ROUTES.SGTH.EXPEDIENTE_SERVIDOR(15))

    expect(miga?.href).toBe(ROUTES.SGTH.EXPEDIENTE)
  })

  it('las declaraciones juramentadas son de quien las registra en el expediente', () => {
    expect(pantallas('sgth', 'admin-uath')).toContain(ROUTES.SGTH.DECLARACIONES_JURAMENTADAS)
    expect(pantallas('sgth', 'asistente-uath')).toContain(ROUTES.SGTH.DECLARACIONES_JURAMENTADAS)
    expect(pantallas('sgth', 'auditor')).not.toContain(ROUTES.SGTH.DECLARACIONES_JURAMENTADAS)
  })

  it('elige la entrada más larga que contiene la ruta', () => {
    const miga = findNavTrail('sgth', ...sesion('admin-uath'), `${ROUTES.SGTH.SUBROGACIONES}/3`)

    expect(miga?.href).toBe(ROUTES.SGTH.SUBROGACIONES)
  })

  it('no da migas de una pantalla que el usuario no tiene', () => {
    expect(findNavTrail('sgth', ...sesion('recepcion'), ROUTES.SGTH.EXPEDIENTE)).toBeNull()
  })
})

describe('puedeAbrirPantalla', () => {
  it('abre las pantallas del menú del usuario y sus detalles', () => {
    expect(puedeAbrirPantalla('salud', ROUTES.SALUD.CONSULTA_TURNO('T-0042'), ...sesion('medico'))).toBe(true)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.ASISTENCIA_PERMISOS, ...sesion('recepcion'))).toBe(true)
  })

  it('no abre la que el menú no le ofrece', () => {
    expect(puedeAbrirPantalla('salud', ROUTES.SALUD.CONSULTAS, ...sesion('enfermera'))).toBe(false)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.ESTRUCTURA, ...sesion('recepcion'))).toBe(false)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.ASISTENCIA_CONSOLIDADO, ...sesion('recepcion'))).toBe(false)
    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.MARCACION_ONLINE, ...sesion('servidor'))).toBe(false)
  })

  it('decide la entrada más específica, no la del listado que la contiene', () => {
    // «Nueva convocatoria» pide además gestionarlas; el listado, solo verlas.
    const soloVer = ['ver-postulantes']

    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.CONVOCATORIA(7), soloVer, [])).toBe(true)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.CONVOCATORIA_NUEVA, soloVer, [])).toBe(false)
  })

  it('no juzga las rutas que no cuelgan de ninguna entrada', () => {
    // El Inicio de un subsistema solo contiene su propia ruta: lo que no
    // cuelga de otra entrada no queda con su guarda.
    expect(puedeAbrirPantalla('sgth', '/sgth/usuarios', [], [])).toBe(true)
    expect(puedeAbrirPantalla('sgth', ROUTES.SGTH.HOME, [], [])).toBe(false)
    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.HOME, [], [])).toBe(true)
  })

  it.each(ROLES)('abre a %s cada pantalla que su menú le ofrece', (rol) => {
    for (const subsistema of SUBSISTEMAS) {
      for (const href of pantallas(subsistema, rol)) {
        expect(puedeAbrirPantalla(subsistema, href, ...sesion(rol)), href).toBe(true)
      }
    }
  })
})

describe('la jefatura en el menú', () => {
  const jefatura = { unidad_id: 7, unidad: 'Dirección A', como: 'titular' as const }

  it('suma JEFATURA a los roles de quien dirige una unidad, y a nadie más', () => {
    expect(rolesDelMenu({ roles: ['servidor'], servidor: { jefaturas: [jefatura] } }))
      .toEqual(['servidor', JEFATURA])
    expect(rolesDelMenu({ roles: ['servidor'], servidor: { jefaturas: [] } })).toEqual(['servidor'])
    expect(rolesDelMenu({ roles: ['servidor'], servidor: null })).toEqual(['servidor'])
    expect(rolesDelMenu(null)).toEqual([])
  })

  it('ofrece «Mi equipo» por la jefatura y no por ningún rol', () => {
    const [permisos, roles] = sesion('servidor')

    for (const rol of ROLES) {
      expect(pantallas('portal', rol), rol).not.toContain(ROUTES.PORTAL.MI_EQUIPO)
    }

    expect(flattenNav('portal', permisos, [...roles, JEFATURA]).map((p) => p.href))
      .toContain(ROUTES.PORTAL.MI_EQUIPO)
    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.MI_EQUIPO, permisos, roles)).toBe(false)
    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.MI_EQUIPO, permisos, [...roles, JEFATURA])).toBe(true)
  })
})

describe('la tutoría de pasantes en el menú', () => {
  it('suma TUTORIA a quien tiene estudiantes a cargo, y a nadie más', () => {
    expect(rolesDelMenu({ roles: ['servidor'], servidor: { tutorias: 2 } })).toEqual(['servidor', TUTORIA])
    expect(rolesDelMenu({ roles: ['servidor'], servidor: { tutorias: 0 } })).toEqual(['servidor'])
    expect(rolesDelMenu({ roles: ['servidor'], servidor: { jefaturas: [{}], tutorias: 1 } })).toEqual(['servidor', JEFATURA, TUTORIA])
  })

  it('ofrece «Mis pasantes» por la designación y no por ningún rol', () => {
    const [permisos, roles] = sesion('servidor')

    for (const rol of ROLES) {
      expect(pantallas('portal', rol), rol).not.toContain(ROUTES.PORTAL.MIS_PASANTES)
    }

    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.MIS_PASANTES, permisos, roles)).toBe(false)
    expect(puedeAbrirPantalla('portal', ROUTES.PORTAL.MI_PASANTE(4), permisos, [...roles, TUTORIA])).toBe(true)
  })
})

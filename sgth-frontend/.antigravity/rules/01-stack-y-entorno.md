# 01 · Stack y entorno

## Versiones instaladas

Están fijadas en `package.json`. No se actualiza una dependencia mayor sin
acordarlo: Mantine v9 y Next 16 traen cambios incompatibles con su
documentación anterior, y buena parte de lo que circula en internet describe
las versiones viejas.

```
Node.js                22 o más    lo exige `@mantine/dropzone` desde la 9.6
Next.js                16.2.6      App Router
React                  19.2.4
TypeScript             5.x         strict: true
@mantine/core          9.9.2       v9, NO v8
@mantine/hooks         9.9.2
@mantine/dates         9.9.2
@mantine/dropzone      9.9.2
@mantine/modals        9.9.2
@mantine/notifications 9.9.2
@mantine/tiptap        9.9.2
mantine-datatable      9.2.2
@tabler/icons-react    3.x
@tanstack/react-query  5.x
react-hook-form        7.x         estándar de formularios
@hookform/resolvers    5.x
zustand                5.x
zod                    4.x         se importa desde 'zod/v4'
axios                  1.x
echarts + echarts-for-react         estándar de gráficas
react-easy-crop        6.2.3       recorte 3:4 de la foto del servidor (versión fija)

Solo para pruebas (versiones fijas):
vitest                 5.0.4       con vite 8.3.4
jsdom                  30.1.2      el DOM de las pruebas de componentes
@testing-library/react 16.3.3      con @testing-library/dom 10.4.2
```

`@mantine/form` sigue instalado pero **ya no se usa en ninguna pantalla**. No
lo reintroduzcas: el estándar es React Hook Form (ver [07](07-formularios.md)).

`@mantine/charts` está instalado y sin usar. Las gráficas son con ECharts.

## Cambios de API que muerden

Vienes de entrenar con versiones anteriores. Estos son los que ya han causado
errores en este repositorio:

| Antes | Ahora (v9 / Next 16) |
|---|---|
| `<Grid gutter="md">` | `<Grid gap="md">` |
| `<Collapse in={abierto}>` | `<Collapse expanded={abierto}>` |
| `<html suppressHydrationWarning>` | `<html {...mantineHtmlProps}>` |
| `NumberInput` siempre entrega número | Entrega texto con «1850.40» o «1850.»: `numeroDe(v)` de `@/lib/numero` ([09](09-prohibiciones.md)) |
| `Dropzone` con `multiple={false}` rechazaba los dos archivos soltados a la vez | Acepta el primero y rechaza el otro, y corren `onDrop` y `onReject`: `soloUnArchivo()` de `@/lib/soloUnArchivo` |

Ante la duda, **lee el tipo instalado** en vez de recordarlo:

```bash
grep -n "gutter\|gap" node_modules/@mantine/core/lib/components/Grid/Grid.d.ts
```

Para Next.js, la documentación de la versión exacta viene dentro del paquete,
en `node_modules/next/dist/docs/`. Es la fuente correcta, no la web.

## Comandos

```bash
npm run dev            # servidor de desarrollo (turbopack)
npm run build          # compilación de producción
npx tsc --noEmit       # verificación de tipos
npm run lint           # eslint src --max-warnings=0
npm test               # pruebas de unidad (vitest run)
```

El servidor de desarrollo se levanta **siempre** con `npm run dev`, nunca con
un comando de shell suelto.

## Tipos del API

Los tipos vienen del backend; no se escriben a mano.

```
sgth-backend/storage/app/openapi.yaml
        ↓ npm run types:sync
sgth-frontend/openapi.yaml
        ↓ npm run types:generate
src/types/api.generated.ts     ← generado, NO editar jamás
        ↓
src/types/api.ts               ← el único que se importa
```

```ts
// SIEMPRE
import type { Servidor, Canton } from '@/types/api'

// NUNCA — desde el generado
import type { components } from '@/types/api.generated'
```

Si un tipo no calza con lo que devuelve el backend, el error está en el
backend o en `api.ts`. Se corrige ahí. Nunca se tapa con una aserción de tipo
(ver [09](09-prohibiciones.md)).

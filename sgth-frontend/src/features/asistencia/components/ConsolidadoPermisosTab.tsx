"use client";

import { useState } from "react";
import { Alert, Button, Stack } from "@mantine/core";
import {
  IconAlertTriangle,
  IconCalendarSearch,
  IconClipboardList,
  IconFileDownload,
  IconFileSpreadsheet,
} from "@tabler/icons-react";
import { DataState, EmptyState, SgthTable } from "@/components/ui";
import { SEMANTIC_COLOR } from "@/config/design.tokens";
import { plural } from "@/lib/plural";
import {
  ConsolidadoFiltros,
  FILTROS_INICIALES_CONSOLIDADO,
  type FiltrosConsolidado,
} from "./ConsolidadoFiltros";
import { getConsolidadoColumns } from "./consolidado.columns";
import {
  useConsolidadoPermisos,
  useExportarConsolidado,
  type ParamsConsolidado,
} from "../hooks/useConsolidadoPermisos";

/**
 * El consolidado de permisos: cuántos tiene cada servidor en un rango.
 *
 * Tenía 332 líneas con la consulta, la exportación, los filtros y una tabla
 * HTML escrita a mano. Ahora la consulta y la exportación viven en
 * `useConsolidadoPermisos`, los filtros en `ConsolidadoFiltros` y las columnas
 * en `consolidado.columns.tsx`; la tabla es `SgthTable`, como en el resto del
 * sistema, y `DataState` agrega el estado de error, que faltaba.
 *
 * Hay DOS estados de filtro y no uno: los que se están eligiendo (`filtros`) y
 * los que se consultaron (`consultados`). Con uno solo, la consulta se lanzaba
 * sola en cuanto cambiaba cualquier campo, y además el botón de exportar podía
 * pedir un período distinto del que estaba en pantalla.
 */
export function ConsolidadoPermisosTab() {
  const [filtros, setFiltros] = useState<FiltrosConsolidado>(
    FILTROS_INICIALES_CONSOLIDADO,
  );
  const [consultados, setConsultados] = useState<ParamsConsolidado | null>(null);

  const { data, isFetching, error, refetch } = useConsolidadoPermisos(consultados);
  const { exportar, exportando } = useExportarConsolidado();

  const consolidado = data?.consolidado ?? [];
  // Cuántos deja fuera el filtro por lugar; null si no se filtró por lugar.
  const sinLugar = data?.sin_lugar ?? null;
  const puedeConsultar = !!filtros.fechaInicio && !!filtros.fechaFin;

  const consultar = () => {
    if (!puedeConsultar) return;

    const pedidos: ParamsConsolidado = {
      fecha_inicio: filtros.fechaInicio ?? "",
      fecha_fin: filtros.fechaFin ?? "",
      tipo: filtros.tipo,
      // `undefined` y no `null`: así el parámetro no viaja cuando no se filtra.
      servidor_id: filtros.servidorId ?? undefined,
      // El servidor manda: con una persona elegida, la unidad, el régimen y
      // el lugar no se envían.
      unidad_administrativa_id:
        !filtros.servidorId && filtros.unidadId ? Number(filtros.unidadId) : undefined,
      regimen_laboral: (!filtros.servidorId && filtros.regimen) || undefined,
      lugar_trabajo: (!filtros.servidorId && filtros.lugar) || undefined,
    };

    // Clave por clave: con seis filtros, una lista escrita a mano es la que
    // se olvida del séptimo.
    const mismosFiltros =
      consultados !== null &&
      (Object.keys(pedidos) as (keyof ParamsConsolidado)[]).every(
        (clave) => consultados[clave] === pedidos[clave],
      );

    setConsultados(pedidos);

    // Si los filtros cambiaron, basta con guardarlos: la clave de la consulta
    // cambia y TanStack la lanza. `refetch()` solo hace falta cuando son los
    // mismos, porque entonces serviría lo cacheado y pulsar «Consultar» tiene
    // que volver a preguntar igualmente.
    //
    // Llamarlo siempre disparaba DOS peticiones, y la primera con la query
    // vacía: `refetch()` corre antes de que el `setConsultados` de arriba haya
    // entrado, así que la consulta todavía valía `null`.
    if (mismosFiltros) void refetch();
  };

  return (
    <Stack gap="md">
      <ConsolidadoFiltros
        filtros={filtros}
        onCambiar={(cambio) => setFiltros((actuales) => ({ ...actuales, ...cambio }))}
        puedeConsultar={puedeConsultar}
        consultando={isFetching}
        onConsultar={consultar}
        /* Se exporta lo consultado, no lo que haya en los filtros: si no,
           cambiar una fecha sin consultar descargaría un período distinto del
           que la pantalla está mostrando. */
        acciones={
          consultados && consolidado.length > 0 ? (
            <>
              <Button
                variant="light"
                leftSection={<IconFileSpreadsheet size={16} />}
                loading={exportando === "excel"}
                onClick={() => exportar("excel", consultados)}
              >
                Exportar Excel
              </Button>
              <Button
                variant="light"
                leftSection={<IconFileDownload size={16} />}
                loading={exportando === "pdf"}
                onClick={() => exportar("pdf", consultados)}
              >
                Exportar PDF
              </Button>
            </>
          ) : null
        }
      />

      {!consultados ? (
        <EmptyState
          icon={IconCalendarSearch}
          title="Ningún período consultado"
          description="Elija un rango de fechas y el tipo de permiso, y pulse Consultar para ver cuántos permisos tiene cada servidor."
        />
      ) : (
        <DataState
          loading={isFetching}
          error={error}
          empty={!consolidado.length}
          emptyProps={{ icon: IconClipboardList, ...textoSinResultados(consultados, sinLugar) }}
        >
          <Stack gap="sm">
            {/* Ámbar: la lista está incompleta hasta que alguien registre
                el lugar de esas personas. Sin el aviso, «San Mateo» se leería
                como todo San Mateo. */}
            {!!sinLugar && (
              <Alert
                color={SEMANTIC_COLOR.warning}
                variant="light"
                icon={<IconAlertTriangle size={16} />}
                title={`${plural(sinLugar, "servidor", "servidores")} sin lugar de trabajo`}
              >
                {avisoSinLugar(sinLugar, consultados.tipo)}
              </Alert>
            )}
            <SgthTable
              idAccessor="servidor_id"
              records={consolidado}
              columns={getConsolidadoColumns(data?.totales, consultados.tipo === "enfermedad")}
            />
          </Stack>
        </DataState>
      )}
    </Stack>
  );
}

/**
 * Cómo se llama lo que se cuenta. En enfermedad entran también los reposos
 * médicos, que no son permisos: por eso la columna dice «Ausencias», y los
 * textos tienen que decir lo mismo.
 */
function queSeCuenta(tipo: string): { cuenta: string; detalle: string } {
  return tipo === "enfermedad"
    ? { cuenta: "ausencias", detalle: "permisos por enfermedad ni reposos médicos" }
    : { cuenta: "permisos", detalle: "permisos de ese tipo" };
}

/**
 * El aviso sobre la tabla cuando el filtro por lugar deja gente fuera: el
 * lugar sale del contrato vigente, y quien no tiene uno de los tres ahí no
 * aparece. Sin el aviso, la lista se leería como completa.
 */
export function avisoSinLugar(sinLugar: number, tipo: string): string {
  const { cuenta } = queSeCuenta(tipo);

  return sinLugar === 1
    ? `Tiene ${cuenta} en el período, pero su contrato vigente no dice uno de los tres lugares de trabajo, así que no está en esta lista.`
    : `Tienen ${cuenta} en el período, pero su contrato vigente no dice uno de los tres lugares de trabajo, así que no están en esta lista.`;
}

/**
 * El estado vacío dice qué filtro dejó el informe sin filas y qué hacer.
 *
 * Con lugar de trabajo dice además a cuántos dejó fuera el filtro
 * (`sinLugar`): un informe vacío por eso no es lo mismo que nadie haya pedido
 * permisos.
 */
export function textoSinResultados(
  consultados: ParamsConsolidado,
  sinLugar: number | null,
): {
  title: string;
  description: string;
} {
  const { cuenta, detalle } = queSeCuenta(consultados.tipo);

  if (consultados.servidor_id) {
    return {
      title: `Este servidor no tiene ${cuenta} en el período`,
      description: `No registró ${detalle} entre las fechas elegidas. Pruebe con otro rango, otro tipo, o quite el servidor para ver a toda la institución.`,
    };
  }

  const recortado =
    !!consultados.unidad_administrativa_id ||
    !!consultados.regimen_laboral ||
    !!consultados.lugar_trabajo;

  if (!recortado) {
    return {
      title: `Sin ${cuenta} en el período`,
      description: `No hay ${detalle} entre las fechas elegidas. Pruebe con otro rango o tipo.`,
    };
  }

  const notaLugar =
    consultados.lugar_trabajo && sinLugar
      ? ` ${plural(sinLugar, "servidor", "servidores")} con ${cuenta} no ${sinLugar === 1 ? "sale" : "salen"} porque su contrato vigente no dice uno de los tres lugares de trabajo.`
      : "";

  return {
    title: `Nadie con esos filtros tiene ${cuenta} en el período`,
    description: `Nadie que cumpla todos los filtros registró ${detalle} entre esas fechas. Pruebe con otro rango o quite algún filtro.${notaLugar}`,
  };
}

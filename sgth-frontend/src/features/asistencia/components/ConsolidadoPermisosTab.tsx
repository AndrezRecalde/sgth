"use client";

import { useState } from "react";
import { Button, Stack } from "@mantine/core";
import {
  IconCalendarSearch,
  IconClipboardList,
  IconFileDownload,
  IconFileSpreadsheet,
} from "@tabler/icons-react";
import { DataState, EmptyState, SgthTable } from "@/components/ui";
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
          emptyProps={{ icon: IconClipboardList, ...textoSinResultados(consultados) }}
        >
          <SgthTable
            idAccessor="servidor_id"
            records={consolidado}
            columns={getConsolidadoColumns(data?.totales, consultados.tipo === "enfermedad")}
          />
        </DataState>
      )}
    </Stack>
  );
}

/**
 * El estado vacío dice qué filtro dejó el informe sin filas y qué hacer.
 *
 * El lugar de trabajo lleva su propia nota: solo lo tiene quien lo tiene
 * registrado en su contrato vigente, y un informe vacío por eso no es lo mismo
 * que nadie haya pedido permisos.
 */
function textoSinResultados(consultados: ParamsConsolidado): {
  title: string;
  description: string;
} {
  if (consultados.servidor_id) {
    return {
      title: "Este servidor no tiene permisos en el período",
      description:
        "No registró permisos de ese tipo entre las fechas elegidas. Pruebe con otro rango, otro tipo, o quite el servidor para ver a toda la institución.",
    };
  }

  const recortado =
    !!consultados.unidad_administrativa_id ||
    !!consultados.regimen_laboral ||
    !!consultados.lugar_trabajo;

  if (!recortado) {
    return {
      title: "Sin permisos en el período",
      description:
        "No hay permisos de ese tipo entre las fechas elegidas. Pruebe con otro rango o tipo.",
    };
  }

  const notaLugar = consultados.lugar_trabajo
    ? " El lugar sale del contrato vigente: quien no lo tiene registrado no aparece."
    : "";

  return {
    title: "Nadie con esos filtros tiene permisos en el período",
    description: `Nadie que cumpla todos los filtros registró permisos de ese tipo entre esas fechas. Pruebe con otro rango o quite algún filtro.${notaLugar}`,
  };
}

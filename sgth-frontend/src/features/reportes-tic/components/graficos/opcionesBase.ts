import type { EChartsColors } from '@/hooks/useEChartsColors'

/*
| Lo que comparten los gráficos ECharts del reporte de la mesa de ayuda
| (2026-12-12): fondo transparente, la letra de la app, accesibilidad y el
| tooltip con los colores del tema, para que sigan al modo oscuro.
*/

export function opcionesBase(c: EChartsColors) {
  return {
    backgroundColor: 'transparent',
    textStyle: { color: c.texto, fontFamily: 'inherit' },
    aria: { enabled: true },
    tooltip: {
      backgroundColor: c.superficie,
      borderColor: c.borde,
      textStyle: { color: c.texto },
    },
  }
}

/** La línea punteada de una meta o un umbral: tinta tenue, nunca un color de serie. */
export function lineaDeMeta(c: EChartsColors, eje: 'xAxis' | 'yAxis', valor: number, texto: string) {
  return {
    silent: true,
    symbol: 'none',
    lineStyle: { type: [6, 4], width: 1.5, color: c.textoTenue },
    label: { formatter: texto, color: c.textoTenue, position: 'insideEndTop', fontSize: 11 },
    data: [{ [eje]: valor }],
  }
}

/** El eje de valores en porcentaje, de 0 a 100: las barras siempre empiezan en cero. */
export function ejePorcentaje(c: EChartsColors) {
  return {
    type: 'value' as const,
    min: 0,
    max: 100,
    interval: 25,
    splitLine: { lineStyle: { color: c.borde, opacity: 0.6 } },
    axisLabel: { color: c.textoTenue, formatter: '{value} %' },
  }
}

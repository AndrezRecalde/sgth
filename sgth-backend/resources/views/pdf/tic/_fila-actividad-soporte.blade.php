{{-- Una actividad del informe de soporte técnico: N.º, tipo con su referencia y lo que se hizo. El detalle largo se recorta: completo va en el Excel. --}}
<tr>
  <td class="num">{{ $n }}</td>
  <td class="tipo">
    {{ $a['tipo_etiqueta'] }}
    @if ($a['referencia'] !== '')
      <span class="ref">{{ $a['referencia'] }}</span>
    @endif
  </td>
  <td>
    {{ $a['descripcion'] }}
    @if ($a['detalle'] !== '')
      <span class="extra">{{ \Illuminate\Support\Str::limit($a['detalle'], 170) }}</span>
    @endif
  </td>
</tr>

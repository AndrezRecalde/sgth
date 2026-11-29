{{-- El sello de la vista previa (fase 6.2; TH 27): una franja de una línea, para
     no empujar las firmas a otra hoja. Recibe `$movimiento`. La marca de agua va
     aparte, al principio del cuerpo (vista-previa-marca).

     Abría con «Borrador» en los dos casos, también sobre una acción suscrita,
     mientras la frase que sigue sí distinguía los estados: la misma línea decía
     «Borrador» y «Está suscrita» (hallazgo N16). --}}
@php($suscrita = $movimiento->estado === \App\Enums\EstadoAccionPersonal::SUSCRITA)
<div class="sello-borrador">
    <strong>{{ $suscrita ? 'Suscrita' : 'Borrador' }} — vista previa sin validez.</strong>
    {{ $suscrita
        ? 'Está suscrita y todavía no se registra: no tiene número y no surte efecto.'
        : 'Todavía no se suscribe: no tiene número ni firmantes sellados, y no surte efecto.' }}
</div>

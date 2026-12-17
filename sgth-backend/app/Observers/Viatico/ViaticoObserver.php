<?php

namespace App\Observers\Viatico;

use App\Models\Viatico\Viatico;
use App\Services\Viatico\CodigoViaticoService;

class ViaticoObserver
{
    public function creating(Viatico $viatico): void
    {
        if (empty($viatico->codigo_viatico)) {
            $service = app(CodigoViaticoService::class);
            $viatico->codigo_viatico = $service->generarCodigoViatico($viatico);
        }
    }
}

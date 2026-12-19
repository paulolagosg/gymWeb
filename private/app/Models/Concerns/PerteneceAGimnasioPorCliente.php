<?php

namespace App\Models\Concerns;

use App\Support\AislamientoGimnasio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Modelos que heredan el gimnasio de su cliente (columna id_cliente). */
trait PerteneceAGimnasioPorCliente
{
    public static function bootPerteneceAGimnasioPorCliente(): void
    {
        static::addGlobalScope('gimnasio', function (Builder $query) {
            $idGimnasio = AislamientoGimnasio::idGimnasio();

            if ($idGimnasio !== null) {
                $query->whereIn(
                    $query->getModel()->qualifyColumn('id_cliente'),
                    DB::table('clientes')->where('id_gimnasio', $idGimnasio)->select('id'),
                );
            }
        });
    }
}

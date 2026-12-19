<?php

namespace App\Models\Concerns;

use App\Support\AislamientoGimnasio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Modelos que heredan el gimnasio de un usuario (ver columnasUsuario()). */
trait PerteneceAGimnasioPorUsuario
{
    public static function bootPerteneceAGimnasioPorUsuario(): void
    {
        static::addGlobalScope('gimnasio', function (Builder $query) {
            $idGimnasio = AislamientoGimnasio::idGimnasio();

            if ($idGimnasio !== null) {
                foreach (static::columnasUsuario() as $columna) {
                    $query->whereIn(
                        $query->getModel()->qualifyColumn($columna),
                        DB::table('users')->where('id_gimnasio', $idGimnasio)->select('id'),
                    );
                }
            }
        });
    }
}

<?php

namespace App\Models\Concerns;

use App\Support\AislamientoGimnasio;
use Illuminate\Database\Eloquent\Builder;

/** Modelos con columna id_gimnasio propia. */
trait PerteneceAGimnasio
{
    public static function bootPerteneceAGimnasio(): void
    {
        static::addGlobalScope('gimnasio', function (Builder $query) {
            $idGimnasio = AislamientoGimnasio::idGimnasio();

            if ($idGimnasio !== null) {
                $query->where($query->getModel()->qualifyColumn('id_gimnasio'), $idGimnasio);
            }
        });

        static::creating(function ($model) {
            $idGimnasio = AislamientoGimnasio::idGimnasio();

            if ($idGimnasio !== null) {
                $model->id_gimnasio = $idGimnasio;
            }
        });
    }
}

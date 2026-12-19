<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

class AislamientoGimnasio
{
    /**
     * Gimnasio al que está limitada la petición actual, o null si no hay límite:
     * super administrador, clientes (tienen sus propios endpoints), consola o invitado.
     *
     * Usa hasUser() a propósito: resolver aquí al usuario volvería a consultar el
     * modelo User y entraría en recursión.
     */
    public static function idGimnasio(): ?int
    {
        if (! Auth::hasUser()) {
            return null;
        }

        $user = Auth::user();

        return in_array((int) $user->id_tipo_usuario, [1, 2, 3], true)
            ? (int) $user->id_gimnasio
            : null;
    }
}

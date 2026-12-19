<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Ejercicios extends Model
{
    protected $fillable = [
        'nombre',
        'id_gimnasio',
        'icono',
        'id_tipo',
        'slug',
        'descripcion',
        'estado',
    ];
    protected $casts = [
        'id_gimnasio' => 'integer',
        'estado' => 'integer',
    ];
    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    /**
     * Gimnasio del usuario actual para efectos de ejercicios: null = sin límite
     * (super administrador, consola). Aquí los clientes también quedan limitados.
     */
    private static function gimnasioDelUsuario(): ?int
    {
        if (! Auth::hasUser() || (int) Auth::user()->id_tipo_usuario === 10) {
            return null;
        }

        return (int) Auth::user()->id_gimnasio;
    }

    /** Deja solo los ejercicios comunes y los del gimnasio del usuario. Sirve también para DB::table. */
    public static function filtrarVisibles($query)
    {
        $idGimnasio = static::gimnasioDelUsuario();

        return $idGimnasio === null ? $query : $query->where(function ($q) use ($idGimnasio) {
            $q->whereNull('ejercicios.id_gimnasio')->orWhere('ejercicios.id_gimnasio', $idGimnasio);
        });
    }

    /** Los comunes solo los modifica el super administrador; los propios, su gimnasio. */
    public static function puedeModificar(?int $idGimnasioEjercicio): bool
    {
        $idGimnasio = static::gimnasioDelUsuario();

        return $idGimnasio === null || $idGimnasioEjercicio === $idGimnasio;
    }

    protected static function booted(): void
    {
        static::addGlobalScope('gimnasio', fn ($query) => static::filtrarVisibles($query));

        static::creating(function (self $ejercicio) {
            $ejercicio->id_gimnasio = static::gimnasioDelUsuario() ?? $ejercicio->id_gimnasio;
        });
    }

    public function tipo()
    {
        return $this->belongsTo(TipoEjercicio::class, 'id_tipo');
    }

    public function grupoMuscular()
    {
        return $this->hasOneThrough(
            GrupoMuscular::class,
            TipoEjercicio::class,
            'id',
            'id',
            'id_tipo',
            'id_grupo'
        );
    }

    public function videos()
    {
        return $this->hasMany(EjerciciosVideos::class, 'id_ejercicio')
            ->orderBy('orden')
            ->orderBy('id');
    }
}

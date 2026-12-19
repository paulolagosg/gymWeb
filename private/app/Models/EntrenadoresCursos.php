<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EntrenadoresCursos extends Model
{
    use \App\Models\Concerns\PerteneceAGimnasioPorUsuario;

    protected static function columnasUsuario(): array
    {
        return ['id_entrenador'];
    }

    protected $table = 'entrenadores_cursos';

    protected $fillable = [
        'id_entrenador',
        'curso',
        'tipo',
        'fecha_inicio',
        'fecha_fin',
        'institucion',
        'modalidad',
        'slug',
    ];

    public function entrenador()
    {
        return $this->belongsTo(User::class, 'id_entrenador');
    }
}

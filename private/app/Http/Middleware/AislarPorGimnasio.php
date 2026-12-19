<?php

namespace App\Http\Middleware;

use App\Models\Clientes;
use App\Models\Ejercicios;
use App\Models\Planes;
use App\Models\User;
use App\Support\AislamientoGimnasio;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Complementa a los global scopes de los modelos en lo que estos no ven: datos que
 * llegan en la petición y rutas de cliente resueltas con consultas directas.
 */
class AislarPorGimnasio
{
    /** Campos de la petición que apuntan a un registro de un gimnasio. */
    private const REFERENCIAS = [
        'id_cliente' => Clientes::class,
        'id_cliente_duo' => Clientes::class,
        'id_usuario' => User::class,
        'id_entrenador' => User::class,
        'entrenador_id' => User::class,
        'para_id' => User::class,
        'id_plan' => Planes::class,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $this->verificarEjercicios($request);

        $idGimnasio = AislamientoGimnasio::idGimnasio();

        if ($idGimnasio === null) {
            return $next($request);
        }

        // El gimnasio nunca lo decide quien está limitado a uno.
        if ($request->has('id_gimnasio')) {
            $request->merge(['id_gimnasio' => $idGimnasio]);
            $request->query->set('id_gimnasio', $idGimnasio);
        }

        foreach (self::REFERENCIAS as $campo => $modelo) {
            $valor = $request->input($campo);

            if (is_scalar($valor) && (int) $valor > 0 && ! $modelo::query()->whereKey((int) $valor)->exists()) {
                throw ValidationException::withMessages([$campo => 'El registro no pertenece a tu gimnasio.']);
            }
        }

        $this->verificarRutaDeCliente($request, $idGimnasio);

        return $next($request);
    }

    /** El campo `ejercicios` llega como lista de ids o de objetos con id_ejercicio. */
    private function verificarEjercicios(Request $request): void
    {
        $lista = $request->isMethodSafe() ? null : $request->input('ejercicios');
        if (! is_array($lista)) {
            return;
        }

        $ids = collect($lista)
            ->map(fn ($item) => is_array($item) ? ($item['id_ejercicio'] ?? null) : $item)
            ->filter(fn ($id) => is_scalar($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique();

        if (Ejercicios::query()->whereKey($ids->all())->count() < $ids->count()) {
            throw ValidationException::withMessages(['ejercicios' => 'Uno de los ejercicios no está disponible en tu gimnasio.']);
        }
    }

    private function verificarRutaDeCliente(Request $request, int $idGimnasio): void
    {
        $route = $request->route();
        $uri = $route->uri();

        if (! preg_match('#^(api/admin/)?clientes/#', $uri)) {
            return;
        }

        $clave = $route->parameter('slug') ?? $route->parameter('id');
        if ($clave === null) {
            return;
        }

        if ($uri === 'clientes/{slug}/pagar') {
            // Pese a su nombre, aquí {slug} es el id de la cuota.
            $cliente = DB::table('clientes')
                ->join('cuentas_corrientes', 'cuentas_corrientes.id_cliente', '=', 'clientes.id')
                ->where('cuentas_corrientes.id', $clave)
                ->first(['clientes.id', 'clientes.id_gimnasio']);
        } else {
            $columna = $route->hasParameter('slug') ? 'slug' : 'id';
            $cliente = DB::table('clientes')->where($columna, $clave)->first(['id', 'id_gimnasio']);

            // Algunas rutas web reciben el id numérico en el parámetro {slug}.
            if (! $cliente && $columna === 'slug' && ctype_digit((string) $clave)) {
                $cliente = DB::table('clientes')->where('id', $clave)->first(['id', 'id_gimnasio']);
            }
        }

        abort_unless($cliente && (int) $cliente->id_gimnasio === $idGimnasio, 404, 'Cliente no encontrado.');

        // La cuota indicada en la URL tiene que ser de ese mismo cliente.
        if (str_contains($uri, '/cuotas/{id}')) {
            $esDelCliente = DB::table('cuentas_corrientes')
                ->where('id', $route->parameter('id'))
                ->where('id_cliente', $cliente->id)
                ->exists();
            abort_unless($esDelCliente, 404, 'Cuota no encontrada.');
        }
    }
}

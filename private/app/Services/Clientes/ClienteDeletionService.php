<?php

namespace App\Services\Clientes;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Elimina definitivamente un cliente, su usuario de acceso y todo lo asociado.
 * No depende de los ON DELETE CASCADE de la base: borra cada tabla explícitamente.
 */
class ClienteDeletionService
{
    /** Usuarios que son la cuenta de un cliente (nunca se borra a un entrenador o admin). */
    private const TIPOS_USUARIO_CLIENTE = [3, 4, 5];

    private const TABLAS_POR_CLIENTE = [
        'cuentas_corrientes', 'pesos', 'imcs', 'aguas', 'grasas', 'pmusculares', 'poseas',
        'perimetros', 'pliegues_grasas', 'parq_respuestas', 'cuestionarios',
        'cuestionarios_historicos', 'puntos_clientes', 'clase_reservas', 'tareas',
    ];

    public function eliminar(int $idCliente): void
    {
        $archivos = DB::transaction(function () use ($idCliente) {
            $userIds = DB::table('users')
                ->where('id_cliente', $idCliente)
                ->whereIn('id_tipo_usuario', self::TIPOS_USUARIO_CLIENTE)
                ->pluck('id')
                ->all();

            $archivos = array_merge(
                $this->valores('clientes', 'foto_path', 'id', [$idCliente]),
                $this->valores('cuentas_corrientes', 'comprobante', 'id_cliente', [$idCliente]),
            );

            // Agenda
            $this->borrarHijos('agendas_ejercicios', 'id_agenda', 'agendas', 'id_cliente', [$idCliente]);
            $this->borrar('agendas', 'id_cliente', [$idCliente]);

            // Evaluación inicial
            $this->borrarHijos('evaluacion_inicial_respuestas', 'evaluacion_inicial_id', 'evaluaciones_iniciales', 'id_cliente', [$idCliente]);
            $this->borrar('evaluaciones_iniciales', 'id_cliente', [$idCliente]);

            // Planes de alimentación
            if (Schema::hasTable('planes_alimentacion')) {
                $planes = DB::table('planes_alimentacion')->where('id_cliente', $idCliente)->pluck('id')->all();
                $this->borrarHijos('planes_alimentacion_comidas', 'id_plan_alimentacion_dia', 'planes_alimentacion_dias', 'id_plan_alimentacion', $planes);
                foreach (['planes_alimentacion_dias', 'planes_alimentacion_versiones', 'planes_alimentacion_registros'] as $tabla) {
                    $this->borrar($tabla, 'id_plan_alimentacion', $planes);
                }
                $this->borrar('planes_alimentacion', 'id', $planes);
            }

            // Open Gym
            $this->borrarHijos('open_gym_entrenamiento_series', 'id_entrenamiento', 'open_gym_entrenamientos', 'id_cliente', [$idCliente]);
            $this->borrar('open_gym_entrenamientos', 'id_cliente', [$idCliente]);
            $this->borrarHijos('open_gym_rutina_ejercicios', 'id_rutina', 'open_gym_rutinas', 'id_cliente', [$idCliente]);
            $this->borrar('open_gym_rutinas', 'id_cliente', [$idCliente]);

            foreach (self::TABLAS_POR_CLIENTE as $tabla) {
                $this->borrar($tabla, 'id_cliente', [$idCliente]);
            }

            $this->borrarDatosDeUsuarios($userIds, $archivos);

            // Avisos que otros usuarios recibieron sobre este cliente.
            if (Schema::hasTable('notifications')) {
                DB::table('notifications')->where('data->cliente_id', $idCliente)->delete();
            }

            // Un usuario del personal que además figure como este cliente solo se desvincula.
            DB::table('users')->where('id_cliente', $idCliente)->whereNotIn('id', $userIds)->update(['id_cliente' => null]);
            if (Schema::hasColumn('clientes', 'id_cliente_duo')) {
                DB::table('clientes')->where('id_cliente_duo', $idCliente)->update(['id_cliente_duo' => null]);
            }

            DB::table('users')->whereIn('id', $userIds)->delete();
            DB::table('clientes')->where('id', $idCliente)->delete();

            return $archivos;
        });

        // Los archivos se borran solo si la transacción terminó bien.
        foreach (array_filter($archivos) as $archivo) {
            if (! Storage::disk('public')->delete($archivo)) {
                Log::warning('No se pudo borrar el archivo de un cliente eliminado.', ['archivo' => $archivo]);
            }
        }
    }

    private function borrarDatosDeUsuarios(array $userIds, array &$archivos): void
    {
        if ($userIds === []) {
            return;
        }

        if (Schema::hasTable('mensajes')) {
            $mensajes = DB::table('mensajes')
                ->whereIn('de_id', $userIds)
                ->orWhereIn('para_id', $userIds)
                ->pluck('id')
                ->all();

            if (Schema::hasTable('mensaje_archivos')) {
                $columna = Schema::hasColumn('mensaje_archivos', 'mensaje_id') ? 'mensaje_id' : 'id_mensaje';
                $archivos = array_merge($archivos, $this->valores('mensaje_archivos', 'archivo', $columna, $mensajes));
                $this->borrar('mensaje_archivos', $columna, $mensajes);
            }
            $this->borrar('mensajes', 'id', $mensajes);
        }

        // Ojo: en las encuestas `id_cliente` guarda el id del usuario, no el del cliente.
        $this->borrar('encuesta_satisfaccions', 'id_cliente', $userIds);
        $this->borrar('survey_responses', 'user_id', $userIds);
        $this->borrar('terms_acceptances', 'id_user', $userIds);
        $this->borrar('tareas', 'id_usuario', $userIds);
        $this->borrar('sessions', 'user_id', $userIds);

        foreach (['notifications' => 'notifiable', 'personal_access_tokens' => 'tokenable'] as $tabla => $relacion) {
            if (Schema::hasTable($tabla)) {
                DB::table($tabla)
                    ->where("{$relacion}_type", (new User)->getMorphClass())
                    ->whereIn("{$relacion}_id", $userIds)
                    ->delete();
            }
        }

        if (Schema::hasTable('password_reset_tokens')) {
            DB::table('password_reset_tokens')
                ->whereIn('email', DB::table('users')->whereIn('id', $userIds)->pluck('email'))
                ->delete();
        }
    }

    private function borrar(string $tabla, string $columna, array $ids): void
    {
        if ($ids !== [] && Schema::hasColumn($tabla, $columna)) {
            DB::table($tabla)->whereIn($columna, $ids)->delete();
        }
    }

    /** Borra las filas de $tabla que cuelgan de las filas de $padre seleccionadas. */
    private function borrarHijos(string $tabla, string $fk, string $padre, string $columnaPadre, array $ids): void
    {
        if ($ids !== [] && Schema::hasTable($tabla) && Schema::hasTable($padre)) {
            DB::table($tabla)->whereIn($fk, DB::table($padre)->whereIn($columnaPadre, $ids)->select('id'))->delete();
        }
    }

    private function valores(string $tabla, string $valor, string $columna, array $ids): array
    {
        if ($ids === [] || ! Schema::hasColumn($tabla, $valor)) {
            return [];
        }

        return DB::table($tabla)->whereIn($columna, $ids)->whereNotNull($valor)->pluck($valor)->all();
    }
}

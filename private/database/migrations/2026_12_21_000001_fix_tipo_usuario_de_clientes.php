<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Las cuentas de clientes creadas desde la app o por CSV quedaron como
        // "Recepcionista" (3). Los recepcionistas reales no tienen id_cliente.
        DB::table('users')
            ->where('id_tipo_usuario', 3)
            ->whereNotNull('id_cliente')
            ->where('id_cliente', '>', 0)
            ->update(['id_tipo_usuario' => 4]);
    }

    public function down(): void
    {
        // No reversible: no se puede distinguir qué clientes ya eran tipo 4.
    }
};

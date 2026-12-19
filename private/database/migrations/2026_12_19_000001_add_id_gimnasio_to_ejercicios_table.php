<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ejercicios', function (Blueprint $table) {
            // null = ejercicio común, visible para todos (los existentes quedan así).
            $table->foreignId('id_gimnasio')->nullable()->constrained('gimnasios')->cascadeOnDelete();
            // Cada gimnasio puede usar el mismo nombre que otro.
            $table->dropUnique(['nombre']);
        });
    }

    public function down(): void
    {
        Schema::table('ejercicios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_gimnasio');
            $table->unique('nombre');
        });
    }
};

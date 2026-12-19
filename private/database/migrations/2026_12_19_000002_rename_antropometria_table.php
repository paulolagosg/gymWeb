<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El modelo usa `antropometrias`, pero la migración original creó `antropometria`.
        if (Schema::hasTable('antropometria') && ! Schema::hasTable('antropometrias')) {
            Schema::rename('antropometria', 'antropometrias');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('antropometrias') && ! Schema::hasTable('antropometria')) {
            Schema::rename('antropometrias', 'antropometria');
        }
    }
};

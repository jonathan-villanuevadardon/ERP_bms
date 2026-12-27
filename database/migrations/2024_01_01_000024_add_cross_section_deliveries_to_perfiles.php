<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('perfiles', 'puede_entregar_entre_secciones')) {
            Schema::table('perfiles', function (Blueprint $table) {
                $table->boolean('puede_entregar_entre_secciones')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('perfiles', 'puede_entregar_entre_secciones')) {
            Schema::table('perfiles', function (Blueprint $table) {
                $table->dropColumn('puede_entregar_entre_secciones');
            });
        }
    }
};

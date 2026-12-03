<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: aunque un docente tenga plaza de 30 o 40 horas, no todas son de clase.
 * Ej.: plaza de 30 h = 10 h frente a grupo + 20 h de descarga (oficina, administrativas, etc.).
 * El docente captura cuántas horas puede dar frente a grupo y en qué ocupa la descarga.
 * Si todavía no lo captura (null), se toma toda la plaza como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->unsignedTinyInteger('horas_frente_grupo')->nullable()->after('horas_plaza');
            $table->string('descarga', 255)->nullable()->after('horas_frente_grupo');
        });
    }

    public function down(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->dropColumn(['horas_frente_grupo', 'descarga']);
        });
    }
};

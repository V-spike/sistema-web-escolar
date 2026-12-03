<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: el sistema arma el horario solo (materias, horas y aulas)
 * y los docentes se asignan AL FINAL. Por eso una clase puede existir sin docente.
 * Las clases que ya existen no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clases', function (Blueprint $table) {
            $table->foreignId('docente_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('clases', function (Blueprint $table) {
            $table->foreignId('docente_id')->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: se trabaja por PERIODOS, no por semestres sueltos.
 * Cada año hay dos periodos que siempre llevan los mismos grados:
 *  - impar (agosto–enero): 1.º, 3.º y 5.º
 *  - par   (febrero–julio): 2.º, 4.º y 6.º
 * La tabla se sigue llamando "semestres" para no romper lo que ya existe;
 * en pantalla se llama "Periodo". Los periodos que ya había quedan como impares.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semestres', function (Blueprint $table) {
            $table->string('tipo', 5)->default('impar')->after('nombre');
        });
    }

    public function down(): void
    {
        Schema::table('semestres', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }
};

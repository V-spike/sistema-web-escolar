<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: materias en R. Si un alumno reprueba una materia (promedio final menor a 6)
 * pasa a R: recibe asesorías y presenta otro examen. Puede llevar hasta 3 materias en R.
 * Aquí se guarda la calificación de ese examen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examenes_r', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semestre_id')->constrained('semestres');
            $table->foreignId('alumno_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('materia_id')->constrained('materias');
            $table->string('calificacion', 4)->nullable();   // "7", "8.5" o "NP"; null = aún no presenta
            $table->timestamps();

            $table->unique(['semestre_id', 'alumno_id', 'materia_id'], 'examen_r_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examenes_r');
    }
};

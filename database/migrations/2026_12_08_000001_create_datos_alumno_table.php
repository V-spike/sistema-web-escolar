<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El alumno captura sus propios datos (igual que el docente en "Mis datos"),
 * acepta que son verídicos, imprime su formato, lo firma y lo entrega.
 * La administración coteja lo que capturó el alumno con lo que ella dio de alta
 * (nombre, CURP y, en 5.º y 6.º, el área del grupo) y lo marca como cotejado.
 *
 * Tabla aparte (y no columnas en users) para no mezclar la cuenta con la ficha del alumno.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('datos_alumno', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('nombre', 150);                  // como lo escribe el alumno
            $table->string('curp', 18);
            $table->date('fecha_nacimiento');
            $table->string('telefono', 20);
            $table->string('domicilio', 200);
            $table->string('tutor_nombre', 150);
            $table->string('tutor_telefono', 20);
            $table->string('area', 20)->nullable();          // solo 5.º y 6.º (config escolar.areas)
            $table->timestamp('acepto_veracidad_at');        // marcó "declaro que mis datos son verídicos"
            $table->timestamp('cotejado_at')->nullable();    // la administración revisó el formato firmado
            $table->foreignId('cotejado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datos_alumno');
    }
};

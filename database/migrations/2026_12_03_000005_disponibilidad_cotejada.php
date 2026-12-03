<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: el docente imprime su disponibilidad en un formato, la firma y la entrega.
 * La administración la coteja con lo capturado y la marca como cotejada.
 * Si el docente cambia su disponibilidad o sus horas después, vuelve a quedar "por cotejar".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->timestamp('disponibilidad_cotejada_at')->nullable()->after('descarga');
            $table->foreignId('cotejada_por')->nullable()->after('disponibilidad_cotejada_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cotejada_por');
            $table->dropColumn('disponibilidad_cotejada_at');
        });
    }
};

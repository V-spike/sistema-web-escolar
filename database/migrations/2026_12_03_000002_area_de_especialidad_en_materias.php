<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección del profe: solo 5.º y 6.º llevan materias de especialidad.
 * Una materia SIN área la llevan todos los grupos de su semestre (tronco común);
 * una materia CON área solo la llevan los grupos de esa área.
 * Las áreas válidas están en config/escolar.php ('areas').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materias', function (Blueprint $table) {
            $table->string('area', 20)->nullable()->after('semestre');
        });

        // Los grupos ya tenían "área" como texto libre: se pasa a la clave (exactas, biologia, …)
        // y lo que no se reconoce se deja vacío para que la administración lo elija.
        $claves = [
            'exactas' => 'exactas', 'fisico' => 'exactas', 'matem' => 'exactas',
            'biolog' => 'biologia', 'quimic' => 'biologia', 'salud' => 'biologia',
            'admin' => 'administracion', 'econom' => 'administracion',
            'social' => 'sociales', 'human' => 'sociales',
        ];
        foreach (DB::table('grupos')->whereNotNull('area')->get() as $grupo) {
            $texto = mb_strtolower($grupo->area);
            $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
            $area = null;
            foreach ($claves as $pedazo => $clave) {
                if (str_contains($texto, $pedazo)) {
                    $area = $clave;
                    break;
                }
            }
            DB::table('grupos')->where('id', $grupo->id)->update(['area' => $grupo->grado >= 5 ? $area : null]);
        }
    }

    public function down(): void
    {
        Schema::table('materias', function (Blueprint $table) {
            $table->dropColumn('area');
        });
    }
};

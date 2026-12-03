<?php

/*
| Datos fijos de la escuela que usan varias pantallas.
| Se leen con config('escolar.dias'), por ejemplo.
| En la base de datos el día se guarda como número (1 a 5); el nombre sale de aquí.
*/

return [
    // Datos del plantel, tal como salen en la boleta oficial
    'escuela' => [
        'nombre' => 'Lic. Antonio María de Rivera',
        'turno' => 'Vespertino',
        'clave' => '30EBH0389X',
        'localidad' => 'Xalapa, Veracruz',
        'municipio' => 'Xalapa',
        'modalidad' => 'Escolarizada',
        'direccion_general' => 'Dirección General de Bachillerato',
        // Firmas de la boleta: se ponen en el archivo .env para no subir nombres al repositorio
        'director' => env('ESCUELA_DIRECTOR', 'Director(a) del plantel'),
        'subdirector' => env('ESCUELA_SUBDIRECTOR', 'Subdirector(a) del plantel'),
    ],

    // Parciales del semestre (la boleta muestra I, II y III)
    'parciales' => 3,

    // Calificación mínima para aprobar una materia
    'aprobatoria' => 6,

    // R: si el promedio final de una materia queda reprobado, el alumno pasa a R (asesorías y otro examen).
    // Máximo de materias que puede llevar en R; con más, ya no puede presentar R.
    'maximo_r' => 3,

    // Áreas de especialidad: solo 5.º y 6.º. Cada grupo de esos grados tiene una y recibe
    // las materias comunes de su semestre más las de su área.
    'areas' => [
        'exactas' => 'Exactas',
        'biologia' => 'Biología',
        'administracion' => 'Administración',
        'sociales' => 'Sociales',
    ],

    // Semestres que llevan área de especialidad
    'grados_con_area' => [5, 6],

    'dias' => [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
    ],
];

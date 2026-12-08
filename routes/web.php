<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\RecuperacionController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ContrasenaController;
use App\Http\Controllers\MateriaController;
use App\Http\Controllers\SemestreController;
use App\Http\Controllers\JornadaController;
use App\Http\Controllers\AulaController;
use App\Http\Controllers\DisponibilidadController;
use App\Http\Controllers\DocenteController;
use App\Http\Controllers\CuentaDocenteController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\HorarioController;
use App\Http\Controllers\AsignacionController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\AlumnoController;
use App\Http\Controllers\AdministradorController;
use App\Http\Controllers\CalificacionController;
use App\Http\Controllers\BoletaController;
use App\Http\Controllers\MisDatosController;
use App\Http\Controllers\MisDatosAlumnoController;
use App\Http\Controllers\MateriasRController;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function () {
    //ruta -> /login: lo que el usuario ve. 'mostrarLogin' : metodo, 'login' apodo en el codigo
    Route::get('/login', [AccesoController::class, 'mostrarLogin'])->name('login');
    // throttle:5,1 = máximo 5 intentos por minuto, para que nadie adivine contraseñas a la fuerza
    Route::post('/login', [AccesoController::class, 'entrar'])->middleware('throttle:5,1');
    Route::get('/olvide-contrasena', [RecuperacionController::class, 'mostrarFormulario'])->name('password.request');
    Route::post('/olvide-contrasena', [RecuperacionController::class, 'enviarEnlace'])->name('password.email')->middleware('throttle:3,1');
    Route::get('/restablecer/{token}', [RecuperacionController::class, 'mostrarRestablecer'])->name('password.reset');
    Route::post('/restablecer', [RecuperacionController::class, 'restablecer'])->name('password.update')->middleware('throttle:5,1');
});


Route::middleware(['auth', 'sin-cache'])->group(function () {
    Route::post('/logout', [AccesoController::class, 'salir'])->name('logout');
    Route::get('/cambiar-contrasena', [ContrasenaController::class, 'mostrarCambiar'])->name('contrasena.editar');
    Route::post('/cambiar-contrasena', [ContrasenaController::class, 'actualizar'])->name('contrasena.actualizar');

});


// Inicio de cada rol
Route::middleware(['auth', 'sin-cache'])->prefix('panel')->name('panel.')->group(function () {
    Route::get('/superusuario', [PanelController::class, 'superusuario'])->name('superusuario')->middleware('rol:superusuario');
    Route::get('/administrador', [PanelController::class, 'administrador'])->name('administrador')->middleware('rol:administrador');
    Route::get('/docente', [PanelController::class, 'docente'])->name('docente')->middleware('rol:docente');
    Route::get('/alumno', [PanelController::class, 'alumno'])->name('alumno')->middleware('rol:alumno');
});

// ---------- Solo el superusuario ----------
Route::middleware(['auth', 'sin-cache', 'rol:superusuario'])->prefix('panel')->group(function () {
    // HU-03: administradores
    Route::resource('administradores', AdministradorController::class)
        ->parameters(['administradores' => 'administrador'])->except(['show', 'destroy']);
    Route::patch('administradores/{administrador}/estado', [AdministradorController::class, 'cambiarEstado'])->name('administradores.estado');
});

// ---------- Calificaciones: docentes (sus grupos) y administración (todos) ----------
Route::middleware(['auth', 'sin-cache', 'rol:docente,administrador,superusuario'])->prefix('panel')->group(function () {
    Route::get('calificaciones', [CalificacionController::class, 'index'])->name('calificaciones.index');
    Route::get('calificaciones/{grupo}/{materia}', [CalificacionController::class, 'capturar'])->name('calificaciones.capturar');
    Route::put('calificaciones/{grupo}/{materia}', [CalificacionController::class, 'guardar'])->name('calificaciones.guardar');
});

// ---------- El docente captura sus propios datos y su disponibilidad ----------
Route::middleware(['auth', 'sin-cache', 'rol:docente'])->prefix('panel')->group(function () {
    Route::get('mis-datos', [MisDatosController::class, 'edit'])->name('mis-datos');
    Route::put('mis-datos', [MisDatosController::class, 'update'])->name('mis-datos.guardar');
    Route::get('mi-disponibilidad', [DisponibilidadController::class, 'mia'])->name('mi.disponibilidad');
    Route::post('mi-disponibilidad', [DisponibilidadController::class, 'guardarMia'])->name('mi.disponibilidad.guardar');
    Route::post('mi-disponibilidad/completa', [DisponibilidadController::class, 'completaMia'])->name('mi.disponibilidad.completa');
    Route::delete('mi-disponibilidad/{rango}', [DisponibilidadController::class, 'quitarMia'])->name('mi.disponibilidad.quitar');
    Route::put('mi-disponibilidad/horas', [DisponibilidadController::class, 'guardarHorasMias'])->name('mi.disponibilidad.horas');
    Route::put('mi-disponibilidad/semana', [DisponibilidadController::class, 'guardarSemanaMia'])->name('mi.disponibilidad.semana');
    Route::get('mi-disponibilidad/formato', [DisponibilidadController::class, 'formatoMio'])->name('mi.disponibilidad.formato');
});

// ---------- El alumno ve sus calificaciones ----------
Route::middleware(['auth', 'sin-cache', 'rol:alumno'])->prefix('panel')->group(function () {
    Route::get('mis-calificaciones', [BoletaController::class, 'misCalificaciones'])->name('calificaciones.mias');
    // El alumno captura sus datos, acepta que son verídicos e imprime su formato para firmar
    Route::get('mis-datos-alumno', [MisDatosAlumnoController::class, 'edit'])->name('alumno.mis-datos');
    Route::put('mis-datos-alumno', [MisDatosAlumnoController::class, 'update'])->name('alumno.mis-datos.guardar');
    Route::get('mis-datos-alumno/formato', [MisDatosAlumnoController::class, 'formatoMio'])->name('alumno.formato');
});

// ---------- Administrador y superusuario ----------
Route::middleware(['auth', 'sin-cache', 'rol:administrador,superusuario'])->prefix('panel')->group(function () {
    // Informe de calificaciones del grupo y boletas para imprimir: solo administración,
    // porque traen las calificaciones de TODAS las materias (el docente solo ve las suyas)
    Route::get('informes/{grupo}', [CalificacionController::class, 'informe'])->name('calificaciones.informe');
    Route::get('boletas/grupo/{grupo}', [BoletaController::class, 'grupo'])->name('boletas.grupo');
    Route::get('boletas/alumno/{alumno}', [BoletaController::class, 'alumno'])->name('boletas.alumno');

    // Materias en R (reprobadas): el sistema las detecta y valida el máximo de 3
    Route::get('materias-r/{grupo}', [MateriasRController::class, 'index'])->name('materias-r.index');
    Route::put('materias-r/{grupo}', [MateriasRController::class, 'guardar'])->name('materias-r.guardar');

    // Conducta del semestre (sale en la boleta)
    Route::get('conducta/{grupo}', [CalificacionController::class, 'conducta'])->name('calificaciones.conducta');
    Route::put('conducta/{grupo}', [CalificacionController::class, 'guardarConducta'])->name('calificaciones.conducta.guardar');

    // Horario: acomodar clases sin empalmes
    Route::get('horarios', [HorarioController::class, 'index'])->name('horarios.index');
    Route::post('horarios/revisar', [HorarioController::class, 'revisar'])->name('horarios.revisar');
    Route::post('horarios/generar', [HorarioController::class, 'generar'])->name('horarios.generar');
    // Último paso: repartir docentes en el horario ya generado
    Route::get('horarios/docentes', [AsignacionController::class, 'index'])->name('horarios.asignar');
    Route::put('horarios/docentes', [AsignacionController::class, 'guardar'])->name('horarios.asignar.guardar');
    Route::post('horarios/docentes/sugerir', [AsignacionController::class, 'sugerir'])->name('horarios.asignar.sugerir');
    Route::post('horarios', [HorarioController::class, 'store'])->name('horarios.store');
    Route::get('horarios/{clase}/editar', [HorarioController::class, 'edit'])->name('horarios.edit');
    Route::put('horarios/{clase}', [HorarioController::class, 'update'])->name('horarios.update');
    Route::delete('horarios/{clase}', [HorarioController::class, 'destroy'])->name('horarios.destroy');

    // HU-05: materias
    Route::resource('materias', MateriaController::class)->except(['show', 'destroy']);
    Route::patch('materias/{materia}/estado', [MateriaController::class, 'cambiarEstado'])->name('materias.estado');

    // HU-06: aulas
    Route::resource('aulas', AulaController::class)->except(['show', 'destroy']);
    Route::patch('aulas/{aula}/estado', [AulaController::class, 'cambiarEstado'])->name('aulas.estado');

    // HU-07: semestres
    Route::resource('semestres', SemestreController::class)->except(['show', 'destroy']);
    Route::patch('semestres/{semestre}/activar', [SemestreController::class, 'activar'])->name('semestres.activar');

    // HU-12: jornada y recesos
    Route::get('jornada', [JornadaController::class, 'index'])->name('jornada.index');
    Route::put('jornada', [JornadaController::class, 'update'])->name('jornada.update');
    Route::post('jornada/recesos', [JornadaController::class, 'storeReceso'])->name('jornada.recesos.store');
    Route::delete('jornada/recesos/{receso}', [JornadaController::class, 'destroyReceso'])->name('jornada.recesos.destroy');


    // HU-10: docentes
    Route::resource('docentes', DocenteController::class)->except(['show', 'destroy']);
    Route::patch('docentes/{docente}/estado', [DocenteController::class, 'cambiarEstado'])->name('docentes.estado');
    Route::post('docentes/{docente}/cuenta', [CuentaDocenteController::class, 'guardar'])->name('docentes.cuenta');

    // HU-13: disponibilidad del docente (rangos de hora)
    Route::get('docentes/{docente}/disponibilidad', [DisponibilidadController::class, 'edit'])->name('docentes.disponibilidad');
    Route::post('docentes/{docente}/disponibilidad', [DisponibilidadController::class, 'store'])->name('docentes.disponibilidad.guardar');
    Route::post('docentes/{docente}/disponibilidad/completa', [DisponibilidadController::class, 'completa'])->name('docentes.disponibilidad.completa');
    Route::delete('docentes/{docente}/disponibilidad/{rango}', [DisponibilidadController::class, 'destroy'])->name('docentes.disponibilidad.quitar');
    Route::put('docentes/{docente}/disponibilidad/horas', [DisponibilidadController::class, 'guardarHoras'])->name('docentes.disponibilidad.horas');
    Route::put('docentes/{docente}/disponibilidad/semana', [DisponibilidadController::class, 'guardarSemana'])->name('docentes.disponibilidad.semana');
    Route::get('docentes/{docente}/disponibilidad/formato', [DisponibilidadController::class, 'formato'])->name('docentes.disponibilidad.formato');
    Route::patch('docentes/{docente}/disponibilidad/cotejar', [DisponibilidadController::class, 'cotejar'])->name('docentes.disponibilidad.cotejar');

    // HU-08: grupos
    Route::resource('grupos', GrupoController::class)->except(['show', 'destroy']);
    Route::patch('grupos/{grupo}/estado', [GrupoController::class, 'cambiarEstado'])->name('grupos.estado');

    // Alumnos
    Route::resource('alumnos', AlumnoController::class)->except(['show', 'destroy']);
    Route::patch('alumnos/{alumno}/estado', [AlumnoController::class, 'cambiarEstado'])->name('alumnos.estado');
    // Cotejo de los datos que capturó el alumno
    Route::get('alumnos/{alumno}/datos', [AlumnoController::class, 'datos'])->name('alumnos.datos');
    Route::get('alumnos/{alumno}/formato', [AlumnoController::class, 'formato'])->name('alumnos.formato');
    Route::patch('alumnos/{alumno}/cotejar', [AlumnoController::class, 'cotejar'])->name('alumnos.cotejar');
});

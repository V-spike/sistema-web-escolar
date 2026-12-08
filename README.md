# Sistema web escolar

Sistema para armar el horario de una escuela sin empalmes, quitándole a la administración el trabajo que el sistema puede hacer solo:

1. **Periodos**: impar (1.º, 3.º y 5.º) y par (2.º, 4.º y 6.º). Al crear uno, sus grupos se arman solos a partir del anterior.
2. **Plan de estudios**: cada grupo recibe solo las materias de su semestre; 5.º y 6.º además las de su área (Exactas, Biología, Administración o Sociales).
3. **Generar horario**: un botón pone todas las materias de todos los grupos, con sus horas y aulas, sin empalmes. Una misma materia se reparte en horas distintas entre grupos para que un docente pueda dar varios, y cada materia se pone, de preferencia, a una hora en la que algún docente de esa materia está disponible.
4. **Asignar docentes** al final: por cada materia solo se puede elegir a quien la tiene en su perfil, está disponible, está libre a esa hora y le alcanzan sus horas frente a grupo. "Sugerir docentes" llena lo que falta.
5. **El docente** captura sus datos personales en "Mis datos" y, en "Mi disponibilidad", hace 3 pasos: 1) su plaza y cuántas horas da frente a grupo (el resto es descarga), 2) toca en la semana los cuadros de las horas en que puede dar clase, 3) imprime el formato, lo firma y la administración lo coteja.
6. **Materias en R**: el sistema detecta las reprobadas y no deja pasar de 3 en R.

Para probar el proceso completo con disponibilidades reales (cada docente distinto), `php artisan db:seed --class=DocentesCapturaronSeeder` simula que los docentes ya hicieron sus 3 pasos, sin borrar nada más; luego se genera el horario y se asignan docentes. `migrate:fresh --seed` ya lo incluye.

Todo se puede ajustar a mano, y el sistema rechaza cualquier cambio que se empalme explicando la causa.

Hecho con Laravel 13, PHP 8.3 o más nuevo y MySQL. Las vistas son Blade con una sola hoja de estilos (`public/css/estilos.css`), sin Vite ni frameworks de CSS.

## Instalación

```
composer install
copy .env.example .env
php artisan key:generate
```

En `.env` pon el usuario y la contraseña de MySQL (`DB_USERNAME`, `DB_PASSWORD`) y crea la base de datos `escolar`. Luego:

```
php artisan migrate:fresh --seed
php artisan serve
```

Abre http://127.0.0.1:8000. El seeder deja datos de ejemplo: un periodo impar activo, la jornada con recesos, materias, aulas, 92 docentes, materias de 1.º, 3.º y 5.º (las de 3.º y 5.º son de ejemplo, con un bloque por área en 5.º), 14 grupos (1.º A–G, 3.º A–C y 5.º A–D, uno por área) con alumnos inventados y calificaciones de ejemplo. 3.º y 5.º traen su horario generado y con docentes; 1.º queda vacío para generarlo en la demo.

**Si ya tienes la base de datos con datos tuyos**, no uses `migrate:fresh` (borra todo). Corre solo `php artisan migrate`: agrega lo nuevo sin borrar nada.

Los nombres que firman la boleta van en `.env` (`ESCUELA_DIRECTOR` y `ESCUELA_SUBDIRECTOR`).

Para que funcione "¿Olvidaste tu contraseña?" llena los datos de correo (`MAIL_USERNAME`, `MAIL_PASSWORD` con una contraseña de aplicación de Gmail y `MAIL_FROM_ADDRESS`).

## Usuarios de prueba

Todos usan la contraseña `Escolar2026`.

| Correo | Rol | Qué ve |
|---|---|---|
| superusuario@escolar.test | Superusuario | Todo, más el alta de administradores |
| administrador@escolar.test | Administrador | Catálogos, horario, calificaciones y boletas |
| docente@escolar.test | Docente | Su horario, Mi disponibilidad (3 pasos; queda sin capturar para la demo), Mis datos y la captura de calificaciones (es D-001: da Humanidades en 3.º y 5.º) |
| alumno@escolar.test | Alumno | Su horario y su boleta (1.º A) |
| alumno.a01@escolar.test … alumno.f15@escolar.test (1.º), alumno.3a01@… y alumno.5a01@… (3.º y 5.º) | Alumno | 15 alumnos inventados por grupo, con calificaciones de ejemplo |
| baja@escolar.test | Alumno dado de baja | No puede entrar |

## Pruebas

```
php artisan test
```

Las pruebas están en `tests/Feature/`, un archivo por módulo. `RecorridoTest` entra con cada rol a todas las pantallas para comprobar que ninguna falla. Usan su propia base de datos en memoria, así que no tocan tus datos.

## Estructura

```
app/
  Http/Controllers/   Un controlador por pantalla o catálogo
  Http/Middleware/    VerificarRol (quién entra a cada ruta), CuentaActiva, SinCache
  Models/             Tablas de la base de datos
  Horarios/           La lógica del horario
    GeneradorHorario.php  Arma solo el horario de los grupos (materias, horas y aulas) sin empalmes
    AsignadorDocentes.php Dice qué docentes pueden dar cada materia y sugiere uno
    Espacios.php          Las horas clase del día, saltando los recesos
    Aulas.php             Elige un aula libre para cada clase
    RevisorEmpalmes.php   Revisa si una clase se encima con algo y explica la causa
    Guardas.php           Impide bajas o cambios que dejarían clases sin sentido
    Semana.php            Arma la cuadrícula de la semana para las vistas
    Hora.php              Convierte "15:50" a minutos y de regreso
  Calificaciones/     La boleta
    Boleta.php            Arma la boleta de un alumno: parciales, promedios y calificación final
    Letra.php             Escribe la calificación con letra (8.5 → OCHO PUNTO CINCO)
config/escolar.php    Datos fijos (días, áreas de 5.º y 6.º, calificación aprobatoria, máximo de materias en R)
database/
  migrations/         Estructura de las tablas
  seeders/            Datos de ejemplo
resources/views/
  layouts/            Plantillas: app (con sesión) e invitado (login)
  panel/              Inicio de cada rol y menú lateral
  acceso/             Login y recuperar contraseña
  errors/             Páginas 403, 404, 419, 429 y 500
  <catálogo>/         index, crear y editar de cada catálogo
routes/web.php        Todas las rutas, agrupadas por rol
docs/                 Diagramas, wireframes, guía de estilo y preguntas al profesor
_to_delete/           Archivos que ya no se usan, con su registro
```

## Roles

- **Superusuario**: todo lo del administrador y además da de alta administradores.
- **Administrador**: catálogos, horario, docentes (con su cuenta para entrar), grupos, alumnos, calificaciones, conducta, informes por grupo (imprimir o descargar para Excel) y boletas.
- **Docente**: ve su horario, captura por parcial las calificaciones, faltas y clases impartidas de los grupos donde da clase. Solo ve sus materias: la conducta, el informe y las boletas los maneja la administración.
- **Alumno**: ve su horario y "Mis calificaciones" (cada materia con sus parciales, la final y sus faltas).

Nada se borra de los catálogos: se da de baja y se puede reactivar. El sistema no deja dar de baja algo que todavía tiene clases en el horario.

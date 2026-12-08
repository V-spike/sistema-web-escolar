@extends('layouts.app')

@section('titulo', 'Datos del alumno')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<div class="barra-catalogo">
    <div>
        <h1>Datos del alumno</h1>
        <p class="tenue" style="margin:0">{{ $alumno->name }} · matrícula {{ $alumno->matricula ?? '—' }}{{ $alumno->grupo ? ' · grupo ' . $alumno->grupo->nombre : '' }}</p>
    </div>
    <div class="barra-catalogo__acciones">
        <a href="{{ route('alumnos.index') }}" class="btn btn--secundario btn--chico btn--enlace">Volver</a>
        <a href="{{ route('alumnos.edit', $alumno) }}" class="btn btn--secundario btn--chico btn--enlace">Editar alumno</a>
        @if ($datos)
            <a href="{{ route('alumnos.formato', $alumno) }}" class="btn btn--secundario btn--chico btn--enlace">Ver formato</a>
        @endif
    </div>
</div>

@if (! $datos)
    <div class="mensaje mensaje--aviso">El alumno todavía no captura sus datos. Lo hace desde su panel, en “Mis datos”.</div>
@else
    @php $diferencias = $datos->diferencias(); @endphp

    {{-- 1. Lo que dio de alta la administración frente a lo que capturó el alumno --}}
    <h2>Cotejo</h2>
    @if ($diferencias)
        <div class="alerta alerta--aviso">
            <h3>Hay diferencias en: {{ implode(', ', $diferencias) }}</h3>
            <p style="margin:.2rem 0 0">
                Revisa el formato firmado. Si el dato correcto es el del alumno, corrígelo en “Editar alumno”{{ in_array('Área', $diferencias, true) ? ' (para el área, cámbialo a un grupo de esa área: el grupo es el que define sus materias y su horario)' : '' }};
                si el correcto es el de la escuela, pídele al alumno que corrija su captura.
            </p>
        </div>
    @endif
    <div class="tabla-contenedor">
        <table class="tabla-catalogo">
            <thead><tr><th>Dato</th><th>Capturó la administración</th><th>Capturó el alumno</th><th>¿Coincide?</th></tr></thead>
            <tbody>
            @foreach ($cotejo as $campo => [$escuela, $delAlumno, $coincide])
                <tr>
                    <td>{{ $campo }}</td>
                    <td>{{ $escuela }}</td>
                    <td>{{ $delAlumno }}</td>
                    <td><span @class(['etiqueta', 'etiqueta--activa' => $coincide, 'etiqueta--aviso' => ! $coincide])>{{ $coincide ? 'Sí' : 'No' }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {{-- 2. El resto de lo que capturó el alumno --}}
    <h2 style="margin-top:1.5rem">Lo demás que capturó</h2>
    <div class="tabla-contenedor">
        <table class="tabla-catalogo">
            <tbody>
                <tr><td>Fecha de nacimiento</td><td>{{ $datos->fecha_nacimiento->format('d/m/Y') }}</td></tr>
                <tr><td>Teléfono</td><td>{{ $datos->telefono }}</td></tr>
                <tr><td>Domicilio</td><td>{{ $datos->domicilio }}</td></tr>
                <tr><td>Padre, madre o tutor</td><td>{{ $datos->tutor_nombre }} · {{ $datos->tutor_telefono }}</td></tr>
                <tr><td>Declaró que sus datos son verídicos</td><td>{{ $datos->acepto_veracidad_at->format('d/m/Y H:i') }}</td></tr>
            </tbody>
        </table>
    </div>

    {{-- 3. Marcar como cotejado --}}
    @if ($datos->cotejado_at)
        <div class="alerta alerta--ok">
            <h3>Cotejado el {{ $datos->cotejado_at->format('d/m/Y') }}{{ $datos->cotejador ? ' por ' . $datos->cotejador->name : '' }}</h3>
            <p style="margin:.2rem 0 0">Si el alumno cambia sus datos, vuelve a quedar “por cotejar”.</p>
        </div>
    @else
        <form method="POST" action="{{ route('alumnos.cotejar', $alumno) }}" class="formulario__acciones">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn btn--primario">Ya revisé el formato firmado: marcar como cotejado</button>
        </form>
    @endif
@endif
@endsection

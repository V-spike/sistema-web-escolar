@extends('layouts.app')

@section('titulo', 'Formato de datos del alumno')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
{{--
    Formato para imprimir: el alumno lo firma (con su padre, madre o tutor) y lo entrega;
    la administración lo coteja con lo que capturó en el sistema. Una sola hoja carta.
--}}
@php
    $escuela = config('escolar.escuela');
    $volver = $propio ? route('alumno.mis-datos') : route('alumnos.datos', $alumno);
@endphp

<div class="barra-catalogo no-imprimir">
    <div>
        <h1>Formato de datos del alumno</h1>
        <p class="tenue" style="margin:0">Imprímelo (o guárdalo en PDF), fírmalo y entrégalo en la dirección para que lo cotejen.</p>
    </div>
    <div class="barra-catalogo__acciones">
        <a href="{{ $volver }}" class="btn btn--secundario btn--chico btn--enlace">Volver</a>
        <button type="button" class="btn btn--primario btn--chico" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>
</div>

@if (! $datos)
    <div class="mensaje mensaje--aviso no-imprimir">Todavía no hay datos capturados: el formato sale vacío.</div>
@endif

<section class="hoja-oficial formato-disponibilidad">
    <div class="formato-disponibilidad__encabezado">
        <img src="{{ asset('img/logo-escuela.png') }}" alt="" class="formato-disponibilidad__logo">
        <div>
            <p class="formato__titulo" style="margin:0">{{ $escuela['direccion_general'] }}</p>
            <p style="margin:.1rem 0 0; font-weight:600">“{{ mb_strtoupper($escuela['nombre']) }}” · {{ $escuela['clave'] }} · Turno {{ $escuela['turno'] }}</p>
            <p class="formato__titulo" style="margin:.35rem 0 0">Formato de datos del alumno{{ $periodo ? ' · periodo ' . $periodo->nombre : '' }}</p>
        </div>
    </div>

    <table class="formato">
        <tr><th colspan="4">Datos del alumno</th></tr>
        <tr>
            <td class="formato__etiqueta">Nombre</td>
            <td class="formato__nombre" colspan="3">{{ mb_strtoupper($datos?->nombre ?? $alumno->name) }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Matrícula</td><td>{{ $alumno->matricula ?? '—' }}</td>
            <td class="formato__etiqueta">Grupo</td><td>{{ $alumno->grupo?->nombre ?? '—' }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">CURP</td><td>{{ $datos?->curp ?? '—' }}</td>
            <td class="formato__etiqueta">Fecha de nacimiento</td><td>{{ $datos?->fecha_nacimiento?->format('d/m/Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Teléfono</td><td>{{ $datos?->telefono ?? '—' }}</td>
            <td class="formato__etiqueta">Correo</td><td>{{ $alumno->email }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Domicilio</td>
            <td class="formato__nombre" colspan="3">{{ $datos?->domicilio ?? '—' }}</td>
        </tr>
        @if ($conArea)
            <tr>
                <td class="formato__etiqueta">Área de especialidad</td>
                <td class="formato__nombre" colspan="3">{{ $datos?->area_nombre ?? '—' }}</td>
            </tr>
        @endif
    </table>

    <table class="formato">
        <tr><th colspan="4">Padre, madre o tutor</th></tr>
        <tr>
            <td class="formato__etiqueta">Nombre</td><td class="formato__nombre">{{ $datos ? mb_strtoupper($datos->tutor_nombre) : '—' }}</td>
            <td class="formato__etiqueta">Teléfono</td><td>{{ $datos?->tutor_telefono ?? '—' }}</td>
        </tr>
    </table>

    <p class="formato-disponibilidad__declaro">
        Declaro, bajo protesta de decir verdad, que los datos de este formato son verídicos y coinciden con lo que capturé en el sistema.
        Acepto que cualquier dato falso puede invalidar los trámites que haga con ellos. Cualquier cambio posterior
        debe capturarse de nuevo y entregarse otra vez firmado.
        @if ($datos)
            (Aceptado en el sistema el {{ $datos->acepto_veracidad_at->format('d/m/Y H:i') }}.)
        @endif
    </p>

    <div class="firmas">
        <div class="firmas__una">
            <span class="firmas__nombre">{{ mb_strtoupper($datos?->nombre ?? $alumno->name) }}</span>
            <span class="firmas__cargo">Nombre y firma del alumno</span>
        </div>
        <div class="firmas__una">
            <span class="firmas__nombre">{{ $datos ? mb_strtoupper($datos->tutor_nombre) : ' ' }}</span>
            <span class="firmas__cargo">Nombre y firma del padre, madre o tutor</span>
        </div>
        <div class="firmas__una">
            <span class="firmas__nombre">&nbsp;</span>
            <span class="firmas__cargo">Recibió y cotejó (administración)</span>
        </div>
    </div>
    <p class="formato-disponibilidad__fecha">
        Fecha de impresión: {{ now()->format('d/m/Y') }}
        @if ($datos?->cotejado_at)
            · Cotejado en el sistema el {{ $datos->cotejado_at->format('d/m/Y') }}
        @endif
    </p>
</section>
@endsection

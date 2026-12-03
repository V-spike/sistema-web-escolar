@extends('layouts.app')

@section('titulo', 'Formato de disponibilidad')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
{{--
    Formato para imprimir: el docente lo firma y lo entrega a la administración,
    que lo coteja con lo que capturó en el sistema. Una sola hoja carta.
--}}
@php
    $escuela = config('escolar.escuela');
    $dias = config('escolar.dias');
    $H = fn ($m) => \App\Horarios\Hora::aTexto($m);
    $volver = $propia ? route('mi.disponibilidad') : route('docentes.disponibilidad', $docente);
@endphp

<div class="barra-catalogo no-imprimir">
    <div>
        <h1>Formato de disponibilidad</h1>
        <p class="tenue" style="margin:0">Imprímelo (o guárdalo en PDF), fírmalo y entrégalo a la administración para que lo coteje.</p>
    </div>
    <div class="barra-catalogo__acciones">
        <a href="{{ $volver }}" class="btn btn--secundario btn--chico btn--enlace">Volver</a>
        <button type="button" class="btn btn--primario btn--chico" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>
</div>

@if ($rangos->isEmpty())
    <div class="mensaje mensaje--aviso no-imprimir">Todavía no hay disponibilidad capturada: el formato sale vacío.</div>
@endif

<section class="hoja-oficial formato-disponibilidad">
    <div class="formato-disponibilidad__encabezado">
        <img src="{{ asset('img/logo-escuela.png') }}" alt="" class="formato-disponibilidad__logo">
        <div>
            <p class="formato__titulo" style="margin:0">{{ $escuela['direccion_general'] }}</p>
            <p style="margin:.1rem 0 0; font-weight:600">“{{ mb_strtoupper($escuela['nombre']) }}” · {{ $escuela['clave'] }} · Turno {{ $escuela['turno'] }}</p>
            <p class="formato__titulo" style="margin:.35rem 0 0">Formato de disponibilidad docente{{ $periodo ? ' · periodo ' . $periodo->nombre : '' }}</p>
        </div>
    </div>

    {{-- 1. Datos del docente --}}
    <table class="formato">
        <tr><th colspan="4">Datos del docente</th></tr>
        <tr>
            <td class="formato__etiqueta">Nombre</td><td class="formato__nombre" colspan="3">{{ mb_strtoupper($docente->nombre_completo) }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Número de personal</td><td>{{ $docente->numero_personal }}</td>
            <td class="formato__etiqueta">CURP</td><td>{{ $docente->curp ?? '—' }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">RFC</td><td>{{ $docente->rfc ?? '—' }}</td>
            <td class="formato__etiqueta">Teléfono</td><td>{{ $docente->telefono ?? '—' }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Formación</td>
            <td class="formato__nombre" colspan="3">{{ collect([$docente->licenciatura, $docente->especialidad, $docente->maestria, $docente->doctorado])->filter()->join(' · ') ?: '—' }}</td>
        </tr>
    </table>

    {{-- 2. Horas de la plaza --}}
    <table class="formato">
        <tr><th colspan="4">Horas de la plaza</th></tr>
        <tr>
            <td class="formato__etiqueta">Horas de plaza</td><td class="formato__etiqueta">Frente a grupo</td>
            <td class="formato__etiqueta">Descarga</td><td class="formato__etiqueta">Actividades de descarga</td>
        </tr>
        <tr>
            <td>{{ $docente->horas_plaza }}</td>
            <td>{{ $docente->horas_clase }}</td>
            <td>{{ $docente->horas_descarga }}</td>
            <td class="formato__nombre">{{ $docente->descarga ?? '—' }}</td>
        </tr>
        <tr>
            <td class="formato__etiqueta">Materias que puede impartir</td>
            <td class="formato__nombre" colspan="3">{{ $docente->materias->pluck('nombre')->join(', ') ?: '—' }}</td>
        </tr>
    </table>

    {{-- 3. Disponibilidad por hora clase --}}
    <table class="formato formato--disponibilidad">
        <thead>
            <tr><th colspan="{{ count($dias) + 1 }}">Disponibilidad para dar clase (X = disponible)</th></tr>
            <tr>
                <th>Hora</th>
                @foreach ($dias as $nombre) <th>{{ $nombre }}</th> @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($espacios as $e => $espacio)
                <tr>
                    <td class="formato__etiqueta">{{ $H($espacio['inicio']) }}–{{ $H($espacio['fin']) }}</td>
                    @foreach (array_keys($dias) as $dia)
                        <td @class(['formato-disponibilidad__si' => $tabla[$e][$dia]])>{{ $tabla[$e][$dia] ? 'X' : '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="formato-disponibilidad__rangos">
        <strong>Rangos capturados:</strong>
        {{ $rangos->map(fn ($r) => $dias[$r->dia] . ' ' . $r->rango)->join('; ') ?: 'ninguno' }}.
    </p>

    <p class="formato-disponibilidad__declaro">
        Declaro que la información de este formato es correcta y coincide con lo que capturé en el sistema.
        Cualquier cambio posterior debe capturarse de nuevo y entregarse otra vez firmado.
    </p>

    {{-- 4. Firmas --}}
    <div class="firmas">
        <div class="firmas__una">
            <span class="firmas__nombre">{{ mb_strtoupper($docente->nombre_completo) }}</span>
            <span class="firmas__cargo">Nombre y firma del docente</span>
        </div>
        <div class="firmas__una">
            <span class="firmas__nombre">&nbsp;</span>
            <span class="firmas__cargo">Recibió y cotejó (administración)</span>
        </div>
    </div>
    <p class="formato-disponibilidad__fecha">
        Fecha de impresión: {{ now()->format('d/m/Y') }}
        @if ($docente->disponibilidad_cotejada_at)
            · Cotejada en el sistema el {{ $docente->disponibilidad_cotejada_at->format('d/m/Y') }}
        @endif
    </p>
</section>
@endsection

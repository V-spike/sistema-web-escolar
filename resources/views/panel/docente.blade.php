@extends('layouts.app')

@section('titulo', 'Mi horario')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<div class="barra-catalogo">
    <div>
        <h1>Mi horario</h1>
        <p class="tenue" style="margin:0">
            {{ $docente?->nombre_completo ?? auth()->user()->name }}{{ $semestre ? ' · ' . $semestre->nombre : '' }}
            @if ($clases->isNotEmpty()) · {{ \App\Horarios\Hora::duracion($clases->sum->minutos) }} a la semana @endif
        </p>
    </div>
    <button type="button" class="btn btn--secundario btn--chico no-imprimir" onclick="window.print()">Imprimir</button>
</div>

{{-- Lo que le toca hacer al docente para que la administración pueda asignarle clases --}}
@if ($docente && ($docente->curp === null || $docente->horas_frente_grupo === null))
    <div class="alerta alerta--aviso">
        <h3>Completa tus datos</h3>
        <p style="margin:.2rem 0 0">Captura tu CURP, RFC, formación y cuántas horas das frente a grupo en <a href="{{ route('mis-datos') }}">Mis datos</a>.</p>
    </div>
@endif
@if ($docente && $docente->disponibilidades()->doesntExist())
    <div class="alerta alerta--aviso">
        <h3>Captura tu disponibilidad</h3>
        <p style="margin:.2rem 0 0">Marca en <a href="{{ route('mi.disponibilidad') }}">Mi disponibilidad</a> los días y horas en que puedes dar clase.</p>
    </div>
@endif

@if (! $docente)
    <div class="mensaje mensaje--aviso">Tu cuenta todavía no está ligada a un registro de docente. Pídeselo al administrador.</div>
@elseif ($clases->isEmpty())
    <div class="mensaje mensaje--aviso">Todavía no tienes clases asignadas en este periodo.</div>
@endif

<div class="panel">
    @include('componentes.semana', ['semana' => $semana])
</div>
@endsection

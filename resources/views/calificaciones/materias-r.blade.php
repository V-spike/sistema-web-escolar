@extends('layouts.app')

@section('titulo', 'Materias en R')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<div class="barra-catalogo">
    <div>
        <h1>Materias en R · {{ $grupo->nombre }}</h1>
        <p class="tenue" style="margin:0">
            El sistema marca solo las materias con promedio final menor a {{ config('escolar.aprobatoria') }}.
            Cada alumno puede llevar hasta {{ $maximo }} materias en R (asesorías y otro examen).
        </p>
    </div>
    <a href="{{ route('calificaciones.index') }}" class="btn btn--secundario btn--chico btn--enlace">Volver a calificaciones</a>
</div>

@error('r')
    <div class="alerta alerta--empalme">
        <h3>No se guardó todo</h3>
        <ul>@foreach ($errors->get('r') as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@enderror

@if ($boletas->isEmpty())
    <div class="alerta alerta--ok"><h3>Nadie de {{ $grupo->nombre }} tiene materias en R.</h3></div>
    <p class="tenue">Las materias en R aparecen cuando una materia tiene sus {{ config('escolar.parciales') }} parciales y el promedio queda reprobado.</p>
@else
    <form method="POST" action="{{ route('materias-r.guardar', $grupo) }}">
        @csrf
        @method('PUT')
        <div class="tabla-contenedor">
            <table class="tabla-catalogo">
                <thead>
                    <tr><th>Alumno</th><th>Materia</th><th>Promedio final</th><th>Estado</th><th>Examen de R</th></tr>
                </thead>
                <tbody>
                @foreach ($boletas as $boleta)
                    @foreach ($boleta->filas as $fila)
                        @continue(! $fila['en_r'])
                        @php $examen = $fila['examen_r']; @endphp
                        <tr>
                            <td>
                                <strong>{{ $boleta->alumno->name }}</strong>
                                <span class="tenue">· {{ count($boleta->reprobadas) }} en R</span>
                            </td>
                            <td>{{ $fila['materia']->nombre }}</td>
                            <td class="calif calif--baja">{{ $fila['final'] }}</td>
                            <td>
                                @if ($boleta->excedeR)
                                    <span class="etiqueta etiqueta--baja">Pasa del máximo de {{ $maximo }}: no puede presentar R</span>
                                @elseif ($examen?->aprobo === true)
                                    <span class="etiqueta etiqueta--activa">Aprobó el R</span>
                                @elseif ($examen?->aprobo === false)
                                    <span class="etiqueta etiqueta--baja">No aprobó el R</span>
                                @else
                                    <span class="etiqueta etiqueta--aviso">En R: asesorías y examen</span>
                                @endif
                            </td>
                            <td>
                                @if ($boleta->excedeR)
                                    —
                                @else
                                    <input type="text" name="r[{{ $boleta->alumno->id }}][{{ $fila['materia']->id }}]" maxlength="4"
                                           value="{{ old("r.{$boleta->alumno->id}.{$fila['materia']->id}", $examen?->calificacion) }}"
                                           class="campo campo--calificacion" inputmode="decimal" placeholder="5–10" aria-label="Examen de R de {{ $fila['materia']->nombre }}">
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="formulario__acciones">
            <button type="submit" class="btn btn--primario">Guardar calificaciones de R</button>
        </div>
    </form>
@endif
@endsection

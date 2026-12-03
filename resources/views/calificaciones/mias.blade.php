@extends('layouts.app')

@section('titulo', 'Mis calificaciones')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
{{-- El alumno ve sus materias y la calificación de cada parcial. La boleta oficial la imprime la escuela. --}}
@php $parciales = range(1, config('escolar.parciales')); @endphp

<div class="barra-catalogo">
    <div>
        <h1>Mis calificaciones</h1>
        @if ($boleta)
            <p class="tenue" style="margin:0">{{ auth()->user()->name }} · grupo {{ $boleta->alumno->grupo->nombre }} · {{ $boleta->semestre->nombre }}</p>
        @endif
    </div>
</div>

@if (! $boleta)
    <div class="mensaje mensaje--aviso">{{ $aviso }}</div>
@else
    {{-- R: el sistema avisa solo cuando una materia queda reprobada --}}
    @if ($boleta->reprobadas)
        <div @class(['alerta', 'alerta--empalme' => $boleta->excedeR, 'alerta--aviso' => ! $boleta->excedeR])>
            @if ($boleta->excedeR)
                <h3>Reprobaste {{ count($boleta->reprobadas) }} materias</h3>
                <p style="margin:.2rem 0 0">El máximo para presentar R es {{ config('escolar.maximo_r') }}. Acude a control escolar para ver tu situación.</p>
            @else
                <h3>Tienes {{ count($boleta->reprobadas) }} {{ count($boleta->reprobadas) === 1 ? 'materia' : 'materias' }} en R</h3>
                <p style="margin:.2rem 0 0">{{ collect($boleta->reprobadas)->pluck('nombre')->join(', ') }}. Recibe asesorías y presenta el examen de R.</p>
            @endif
        </div>
    @endif

    <div class="tabla-contenedor">
        <table class="tabla-catalogo tabla-calificaciones">
            <thead>
                <tr>
                    <th>Materia</th>
                    @foreach ($parciales as $p) <th>Parcial {{ $p }}</th> @endforeach
                    <th>Final</th>
                    <th>Faltas</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($boleta->filas as $fila)
                <tr>
                    <td>{{ $fila['materia']->nombre }}</td>
                    @foreach ($parciales as $p)
                        @php
                            $valor = $fila['parciales'][$p];
                            $reprobada = $valor !== null && (in_array($valor, ['NP', 'N/A'], true) || (is_numeric($valor) && $valor < 6));
                        @endphp
                        <td @class(['calif', 'calif--baja' => $reprobada, 'calif--vacia' => $valor === null])>{{ $valor ?? '—' }}</td>
                    @endforeach
                    <td @class(['calif', 'calif--final', 'calif--baja' => $fila['en_r']])>
                        {{ $fila['final_texto'] ?: '—' }}
                        @if ($fila['en_r']) <small>R{{ $fila['examen_r']?->calificacion ? ': ' . $fila['examen_r']->calificacion : '' }}</small> @endif
                    </td>
                    <td class="calif calif--vacia">{{ $fila['faltas'] ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Promedio</td>
                    @foreach ($parciales as $p) <td class="calif">{{ $boleta->promedioParcial[$p] ?? '—' }}</td> @endforeach
                    <td class="calif calif--final">{{ $boleta->promedioGeneral ?? '—' }}</td>
                    <td class="calif">{{ collect($boleta->filas)->sum(fn ($f) => $f['faltas'] ?? 0) ?: '—' }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="tenue" style="margin-top:.75rem">
        "—" quiere decir que aún no hay calificación. NP: no presentó (cuenta como 5). Currículum Ampliado: A acreditado, N/A no acreditado.
        La calificación final aparece cuando están los {{ count($parciales) }} parciales.
    </p>
@endif
@endsection

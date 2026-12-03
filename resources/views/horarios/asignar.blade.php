@extends('layouts.app')

@section('titulo', 'Asignar docentes')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
@php
    $dias = config('escolar.dias');
    $hechas = $total - $faltan;
@endphp

<div class="barra-catalogo">
    <div>
        <h1>Asignar docentes</h1>
        <p class="tenue" style="margin:0">
            Periodo {{ $periodo->nombre }} · {{ $hechas }} de {{ $total }} horas con docente.
            En cada materia solo puedes elegir a quien tiene la materia en su perfil, está disponible, no tiene otra clase a esa hora y le alcanzan sus horas frente a grupo.
        </p>
    </div>
    <div class="barra-catalogo__acciones">
        <a href="{{ route('horarios.index') }}" class="btn btn--secundario btn--chico btn--enlace">Ver horario</a>
        @if ($faltanDelGrado)
            <form method="POST" action="{{ route('horarios.asignar.sugerir') }}"
                  onsubmit="return confirm('Se pondrá en cada materia sin docente al que puede y tiene más horas libres. Después puedes cambiar cualquiera. ¿Continuar?')">
                @csrf
                <input type="hidden" name="grado" value="{{ $grado }}">
                <button type="submit" class="btn btn--primario btn--chico">Sugerir docentes para {{ $grado }}.º</button>
            </form>
        @endif
    </div>
</div>

@error('docente_id') <div class="mensaje mensaje--error" role="alert">{{ $message }}</div> @enderror
@if (session('sin_candidato'))
    <div class="alerta alerta--aviso">
        <h3>Sin docente posible en {{ count(session('sin_candidato')) }} materias</h3>
        <p style="margin:.2rem 0 .4rem">Nadie con la materia en su perfil está libre y disponible en esas horas. Mueve esas clases en el horario o agrega la materia al perfil de otro docente.</p>
        <ul>@foreach (session('sin_candidato') as $texto)<li>{{ $texto }}</li>@endforeach</ul>
    </div>
@endif

<nav class="filtros" aria-label="Filtrar">
    @foreach ($grados as $g)
        <a href="{{ route('horarios.asignar', ['grado' => $g, 'ver' => $pendientes ? null : 'todas']) }}"
           @class(['btn', 'btn--chico', 'btn--enlace', 'btn--primario' => $g === $grado, 'btn--secundario' => $g !== $grado])>{{ $g }}.º semestre</a>
    @endforeach
    <span class="filtros__total">
        @if ($pendientes)
            Mostrando solo las que faltan · <a href="{{ route('horarios.asignar', ['grado' => $grado, 'ver' => 'todas']) }}">ver todas</a>
        @else
            Mostrando todas · <a href="{{ route('horarios.asignar', ['grado' => $grado]) }}">ver solo las que faltan</a>
        @endif
    </span>
</nav>

@if ($total === 0)
    <div class="panel">
        <p style="margin:0">Todavía no hay horario. Primero genera el horario en <a href="{{ route('horarios.index') }}">Armar horario</a>.</p>
    </div>
@elseif ($cargas->isEmpty())
    <div class="alerta alerta--ok"><h3>Todas las materias de {{ $grado }}.º ya tienen docente.</h3></div>
@else
    <div class="tabla-contenedor">
        <table class="tabla-catalogo tabla-asignar">
            <thead>
                <tr><th>Grupo</th><th>Materia</th><th>Horas en el horario</th><th>Docente</th></tr>
            </thead>
            <tbody>
            @foreach ($cargas as $carga)
                @php
                    $actual = $carga['docente'];
                    $pueden = $carga['candidatos']->where('puede', true);
                    $noPueden = $carga['candidatos']->where('puede', false);
                @endphp
                <tr>
                    <td><strong>{{ $carga['grupo']->nombre }}</strong></td>
                    <td>{{ $carga['materia']->nombre }} <span class="tenue">({{ $carga['clases']->count() }} h)</span></td>
                    <td class="tabla-asignar__horas">
                        @foreach ($carga['clases'] as $clase)
                            <span class="etiqueta">{{ mb_substr($dias[$clase->dia], 0, 3) }} {{ \App\Horarios\Hora::corta($clase->hora_inicio) }}</span>
                        @endforeach
                    </td>
                    <td>
                        <form method="POST" action="{{ route('horarios.asignar.guardar') }}" class="tabla-asignar__form">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="grupo_id" value="{{ $carga['grupo']->id }}">
                            <input type="hidden" name="materia_id" value="{{ $carga['materia']->id }}">
                            <select name="docente_id" class="campo" aria-label="Docente de {{ $carga['materia']->nombre }} en {{ $carga['grupo']->nombre }}">
                                <option value="">{{ $actual ? 'Quitar docente' : 'Sin docente' }}</option>
                                @if ($actual && ! $carga['candidatos']->contains(fn ($c) => $c['docente']->id === $actual->id))
                                    <option value="{{ $actual->id }}" selected>{{ $actual->nombre_completo }} (actual)</option>
                                @endif
                                @if ($pueden->isNotEmpty())
                                    <optgroup label="Pueden darla">
                                        @foreach ($pueden as $c)
                                            <option value="{{ $c['docente']->id }}" @selected($actual?->id === $c['docente']->id)>
                                                ✓ {{ $c['docente']->nombre_completo }} · le quedan {{ $c['libres'] }} h{{ $c['sin_disponibilidad'] ? ' · sin disponibilidad capturada' : '' }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if ($noPueden->isNotEmpty())
                                    <optgroup label="No pueden">
                                        @foreach ($noPueden as $c)
                                            <option value="{{ $c['docente']->id }}" disabled @selected($actual?->id === $c['docente']->id)>
                                                {{ $c['docente']->nombre_completo }} · {{ $c['causa'] }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <button type="submit" class="btn btn--secundario btn--chico">Guardar</button>
                        </form>
                        @if ($carga['candidatos']->isEmpty())
                            <small class="campo__ayuda">Ningún docente activo tiene esta materia en su perfil.</small>
                        @elseif ($pueden->isEmpty() && ! $actual)
                            <small class="campo__ayuda">Nadie puede en esas horas: mueve las clases o revisa perfiles y disponibilidad.</small>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection

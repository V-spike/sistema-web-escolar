@extends('layouts.app')

@section('titulo', 'Acomodar horario')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
@php
    $nombreDe = fn ($x) => match ($vista) {
        'docente' => $x->nombre_completo,
        'aula' => $x->clave . ' · ' . $x->edificio,
        default => $x->nombre,
    };
@endphp

<div class="barra-catalogo">
    <div>
        <h1>Acomodar horario</h1>
        <p class="tenue" style="margin:0">Periodo {{ $semestre->nombre }} · jornada {{ $jornada->hora_entrada_corta }}–{{ $jornada->hora_salida_corta }} · hora clase de {{ $jornada->minutos_por_hora }} min</p>
    </div>
    <div class="barra-catalogo__acciones no-imprimir">
        <div class="pestanas" role="tablist">
            @foreach (['grupo' => 'Por grupo', 'docente' => 'Por docente', 'aula' => 'Por aula'] as $clave => $texto)
                <a href="{{ route('horarios.index', ['vista' => $clave]) }}" @class(['activa' => $vista === $clave])>{{ $texto }}</a>
            @endforeach
        </div>
        <button type="button" class="btn btn--secundario btn--chico" onclick="window.print()">Imprimir</button>
    </div>
</div>

@include('horarios._revision')

{{-- Corrección del profe: el horario se arma solo y la administración solo lo revisa --}}
@if (session('generacion'))
    @php $gen = session('generacion'); @endphp
    @if ($gen['faltantes'])
        <div class="alerta alerta--empalme no-imprimir">
            <h3>Faltaron horas por acomodar</h3>
            <ul>
                @foreach ($gen['faltantes'] as $f)
                    <li>{{ $f['causa'] }}{{ $f['horas'] ? " (faltan {$f['horas']} h)" : '' }}</li>
                @endforeach
            </ul>
            <p style="margin:.3rem 0 0">Revisa que la jornada tenga suficientes horas clase para el plan de estudios.</p>
        </div>
    @endif
    @if ($gen['saltados'])
        <div class="alerta alerta--aviso no-imprimir">
            <h3>No se tocaron {{ count($gen['saltados']) }} grupos porque ya tenían horario</h3>
            <p style="margin:.2rem 0 0">{{ implode(', ', $gen['saltados']) }}. Marca “Rehacer” para volver a armarlos.</p>
        </div>
    @endif
    @if ($gen['sin_aula'])
        <div class="alerta alerta--aviso no-imprimir">
            <h3>{{ $gen['sin_aula'] }} clases quedaron sin aula</h3>
            <p style="margin:.2rem 0 0">No había un salón libre a esa hora. Ábrelas para elegir una.</p>
        </div>
    @endif
@endif

<details class="panel generador no-imprimir" @if ($porGrado->sum('con_horario') < $porGrado->sum('total')) open @endif>
    <summary class="generador__titulo">
        <strong>Generar horario automático</strong>
        <span class="tenue">
            {{ $porGrado->sum('con_horario') }} de {{ $porGrado->sum('total') }} grupos con horario
            @if ($sinDocente) · {{ $sinDocente }} clases sin docente @endif
        </span>
    </summary>
    @if ($sinDocente)
        <p style="margin:.75rem 0 0"><a href="{{ route('horarios.asignar') }}" class="btn btn--primario btn--chico btn--enlace">Asignar docentes ({{ $sinDocente }} horas sin docente)</a></p>
    @endif
    <form method="POST" action="{{ route('horarios.generar') }}" class="generador__form"
          onsubmit="return !this.rehacer.checked || confirm('Se borrará el horario de los grupos marcados (y sus docentes asignados) para armarlo de nuevo. ¿Continuar?')">
        @csrf
        <p class="tenue" style="margin:0">
            El sistema pone en cada grupo todas las materias de su plan con sus horas, sin empalmes con los demás grupos,
            y le asigna aula. Procura que una misma materia no caiga a la misma hora en varios grupos, para que un docente pueda dar varios.
            Después asignas los docentes según su disponibilidad.
        </p>
        <div class="casillas">
            @forelse ($porGrado as $grado => $info)
                <label class="casilla">
                    <input type="checkbox" name="grados[]" value="{{ $grado }}" @checked($info['con_horario'] < $info['total'])>
                    {{ $grado }}.º semestre · {{ $info['total'] }} grupos ({{ $info['con_horario'] }} con horario)
                </label>
            @empty
                <span>No hay grupos en el periodo. Créalos en Grupos.</span>
            @endforelse
        </div>
        <label class="casilla">
            <input type="checkbox" name="rehacer" value="1">
            Rehacer: borrar el horario que ya tengan esos grupos y armarlo de nuevo
        </label>
        @error('grados') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        <div><button type="submit" class="btn btn--primario">Generar horario</button></div>
    </form>
</details>

@if ($problemas->isNotEmpty())
    <div class="alerta alerta--empalme no-imprimir">
        <h3>Hay {{ $problemas->count() }} {{ $problemas->count() === 1 ? 'clase' : 'clases' }} con empalme</h3>
        <p style="margin:.2rem 0 .4rem">Algo cambió después de acomodarlas (por ejemplo, una disponibilidad o un receso). Ábrelas para corregirlas:</p>
        <ul>
            @foreach ($problemas as $p)
                <li>
                    <a href="{{ route('horarios.edit', $p['clase']) }}">{{ $p['clase']->grupo->nombre }} · {{ $p['clase']->materia->nombre }} · {{ config('escolar.dias')[$p['clase']->dia] }} {{ $p['clase']->rango }}</a>:
                    {{ collect($p['revision']->empalmes)->pluck('causa')->join(' ') }}
                </li>
            @endforeach
        </ul>
    </div>
@endif

@if ($lista->isEmpty())
    <div class="panel">
        <p style="margin:0">Todavía no hay {{ ['grupo' => 'grupos', 'docente' => 'docentes', 'aula' => 'aulas'][$vista] }} activos para este periodo.</p>
    </div>
@else
    <form method="GET" action="{{ route('horarios.index') }}" class="selector no-imprimir">
        <input type="hidden" name="vista" value="{{ $vista }}">
        <label for="id" class="tenue">{{ ['grupo' => 'Grupo', 'docente' => 'Docente', 'aula' => 'Aula'][$vista] }}</label>
        <select id="id" name="id" class="campo" onchange="this.form.submit()">
            @foreach ($lista as $item)
                <option value="{{ $item->id }}" @selected($elegido && $item->id === $elegido->id)>{{ $nombreDe($item) }}</option>
            @endforeach
        </select>
        <noscript><button class="btn btn--secundario btn--chico">Ver</button></noscript>
    </form>

    <h2 class="solo-imprimir">Horario de {{ $nombreDe($elegido) }} · {{ $semestre->nombre }}</h2>

    <div @class(['rejilla-2' => $vista === 'grupo'])>
        <div class="panel">
            <div class="panel__titulo">
                <h2>{{ $nombreDe($elegido) }}</h2>
                <span class="tenue no-imprimir">Haz clic en una clase para moverla, cambiarla o quitarla.</span>
            </div>
            @include('componentes.semana', ['semana' => $semana, 'enlazar' => true])
        </div>

        @if ($vista === 'grupo')
            @php
                $horas = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
                $totalAsignadas = $carga->sum('asignadas');
                $totalRequeridas = $carga->sum('requeridas');
            @endphp
            <aside class="lado-horario no-imprimir">
                <div class="panel">
                    <h2 class="lado-horario__titulo">Agregar clase a {{ $elegido->nombre }}</h2>
                    @include('horarios._formulario', [
                        'accion' => route('horarios.store'),
                        'metodo' => 'POST',
                        'grupo' => $elegido,
                    ])
                </div>

                <div class="panel">
                    <div class="panel__titulo">
                        <h2 class="lado-horario__titulo">Horas del grupo</h2>
                        <span class="tenue">{{ $horas($totalAsignadas) }} de {{ $totalRequeridas }} h</span>
                    </div>
                    <ul class="carga">
                        @forelse ($carga as $fila)
                            @php $faltan = max(0, $fila['requeridas'] - $fila['asignadas']); @endphp
                            <li @class(['carga__fila', 'carga__completa' => $fila['completa']])>
                                <span class="carga__materia" title="{{ $fila['materia']->nombre }}">{{ $fila['materia']->clave_corta }}</span>
                                <div class="barra-progreso"><i style="width: {{ $fila['requeridas'] ? min(100, $fila['asignadas'] * 100 / $fila['requeridas']) : 0 }}%"></i></div>
                                <span class="carga__horas">
                                    @if ($fila['completa']) ✓ {{ $fila['requeridas'] }} h @else faltan {{ $horas($faltan) }} h @endif
                                </span>
                            </li>
                        @empty
                            <li>No hay materias activas de {{ $elegido->grado }}.º semestre.</li>
                        @endforelse
                    </ul>
                </div>
            </aside>
        @endif
    </div>
@endif
@endsection

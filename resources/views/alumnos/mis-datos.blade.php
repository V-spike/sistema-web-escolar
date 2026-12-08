@extends('layouts.app')

@section('titulo', 'Mis datos')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
@php $areas = config('escolar.areas'); @endphp
<div class="barra-catalogo">
    <div>
        <h1>Mis datos</h1>
        <p class="tenue" style="margin:0">{{ $alumno->name }} · matrícula {{ $alumno->matricula ?? '—' }}{{ $alumno->grupo ? ' · grupo ' . $alumno->grupo->nombre : '' }}</p>
    </div>
    @if ($datos)
        <div class="barra-catalogo__acciones">
            <a href="{{ route('alumno.formato') }}" class="btn btn--primario btn--chico btn--enlace">Imprimir mi formato</a>
        </div>
    @endif
</div>

{{-- En qué va: capturar → imprimir y firmar → la dirección coteja --}}
@if (! $datos)
    <div class="alerta alerta--aviso">
        <h3>Captura tus datos</h3>
        <p style="margin:.2rem 0 0">Llena el formulario, declara que tus datos son verídicos y guarda. Después imprime tu formato, fírmalo con tu padre, madre o tutor y entrégalo en la dirección.</p>
    </div>
@elseif ($datos->cotejado_at)
    <div class="alerta alerta--ok">
        <h3>Tus datos ya fueron cotejados</h3>
        <p style="margin:.2rem 0 0">La dirección revisó tu formato firmado el {{ $datos->cotejado_at->format('d/m/Y') }}. Si cambias algo, tendrás que imprimirlo y entregarlo otra vez.</p>
    </div>
@else
    <div class="alerta alerta--aviso">
        <h3>Falta entregar tu formato firmado</h3>
        <p style="margin:.2rem 0 .5rem">Imprímelo, fírmalo con tu padre, madre o tutor y entrégalo en la dirección para que lo cotejen.</p>
        <a href="{{ route('alumno.formato') }}" class="btn btn--primario btn--chico btn--enlace">Imprimir mi formato</a>
    </div>
@endif

<form method="POST" action="{{ route('alumno.mis-datos.guardar') }}" class="formulario">
    @csrf
    @method('PUT')

    <fieldset class="formulario__grupo">
        <legend>Datos personales</legend>
        <label for="nombre" class="campo__etiqueta">Nombre completo (apellido paterno, materno y nombre)</label>
        <input id="nombre" name="nombre" type="text" maxlength="150" value="{{ old('nombre', $datos?->nombre ?? $alumno->name) }}"
               class="campo @error('nombre') campo--error @enderror" required>
        @error('nombre') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

        <div class="formulario__fila">
            <div>
                <label for="curp" class="campo__etiqueta">CURP</label>
                <input id="curp" name="curp" type="text" minlength="18" maxlength="18" value="{{ old('curp', $datos?->curp ?? $alumno->curp) }}"
                       class="campo @error('curp') campo--error @enderror" style="text-transform: uppercase" required>
                @error('curp') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="fecha_nacimiento" class="campo__etiqueta">Fecha de nacimiento</label>
                <input id="fecha_nacimiento" name="fecha_nacimiento" type="date" value="{{ old('fecha_nacimiento', $datos?->fecha_nacimiento?->format('Y-m-d')) }}"
                       class="campo @error('fecha_nacimiento') campo--error @enderror" required>
                @error('fecha_nacimiento') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
        </div>
        <div class="formulario__fila">
            <div>
                <label for="telefono" class="campo__etiqueta">Teléfono</label>
                <input id="telefono" name="telefono" type="tel" maxlength="20" value="{{ old('telefono', $datos?->telefono) }}"
                       class="campo @error('telefono') campo--error @enderror" required>
                @error('telefono') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="domicilio" class="campo__etiqueta">Domicilio</label>
                <input id="domicilio" name="domicilio" type="text" maxlength="200" value="{{ old('domicilio', $datos?->domicilio) }}"
                       class="campo @error('domicilio') campo--error @enderror" required>
                @error('domicilio') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
        </div>
    </fieldset>

    <fieldset class="formulario__grupo">
        <legend>Padre, madre o tutor</legend>
        <div class="formulario__fila">
            <div>
                <label for="tutor_nombre" class="campo__etiqueta">Nombre completo</label>
                <input id="tutor_nombre" name="tutor_nombre" type="text" maxlength="150" value="{{ old('tutor_nombre', $datos?->tutor_nombre) }}"
                       class="campo @error('tutor_nombre') campo--error @enderror" required>
                @error('tutor_nombre') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="tutor_telefono" class="campo__etiqueta">Teléfono</label>
                <input id="tutor_telefono" name="tutor_telefono" type="tel" maxlength="20" value="{{ old('tutor_telefono', $datos?->tutor_telefono) }}"
                       class="campo @error('tutor_telefono') campo--error @enderror" required>
                @error('tutor_telefono') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
        </div>
    </fieldset>

    {{-- Solo 5.º y 6.º: el área sale marcada con la de su grupo --}}
    @if ($conArea)
        <fieldset class="formulario__grupo">
            <legend>Área de especialidad</legend>
            <label for="area" class="campo__etiqueta">¿En qué área estás?</label>
            <select id="area" name="area" class="campo @error('area') campo--error @enderror" required>
                <option value="">Elige…</option>
                @foreach ($areas as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(old('area', $datos?->area ?? $alumno->grupo->area) === $clave)>{{ $nombre }}</option>
                @endforeach
            </select>
            <span class="campo__ayuda">
                Tu grupo {{ $alumno->grupo->nombre }} es del área {{ $alumno->grupo->area_texto ?? '(sin asignar)' }}.
                Si eliges otra, la dirección lo revisará al cotejar tus datos.
            </span>
            @error('area') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        </fieldset>
    @endif

    <label class="casilla" style="margin-top:1rem">
        <input type="checkbox" name="acepto" value="1" @checked(old('acepto')) required>
        Declaro, bajo protesta de decir verdad, que los datos que capturé son verídicos.
    </label>
    @error('acepto') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

    <div class="formulario__acciones">
        <button type="submit" class="btn btn--primario">Guardar mis datos</button>
    </div>
</form>
@endsection

@extends('layouts.app')

@section('titulo', 'Nuevo periodo')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<h1>Nuevo periodo</h1>

<form method="POST" action="{{ route('semestres.store') }}" class="formulario">
    @csrf

    <label for="nombre" class="campo__etiqueta">Nombre</label>
    <input id="nombre" name="nombre" type="text" maxlength="50" placeholder="Ej. 2027 Febrero–Julio" value="{{ old('nombre') }}"
           class="campo @error('nombre') campo--error @enderror" required autofocus>
    @error('nombre') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

    @include('semestres._tipo', ['tipoActual' => $tipoSugerido])

    {{-- El campo date solo entiende año-mes-día (Y-m-d) --}}
    <label for="fecha_inicio" class="campo__etiqueta">Fecha de inicio</label>
    <input id="fecha_inicio" name="fecha_inicio" type="date" value="{{ old('fecha_inicio') }}"
           class="campo @error('fecha_inicio') campo--error @enderror" required>
    @error('fecha_inicio') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

    <label for="fecha_fin" class="campo__etiqueta">Fecha de fin</label>
    <input id="fecha_fin" name="fecha_fin" type="date" value="{{ old('fecha_fin') }}"
           class="campo @error('fecha_fin') campo--error @enderror" required>
    @error('fecha_fin') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

    @if ($anterior)
        {{-- Para no capturar los grupos uno por uno: se arman solos a partir del periodo anterior --}}
        <label class="casilla" style="margin-top:1.25rem">
            <input type="checkbox" name="copiar_grupos" value="1" @checked(old('copiar_grupos', true))>
            Armar los grupos solos a partir de {{ $anterior->nombre }}
        </label>
        <span class="campo__ayuda">Cada grupo sube un semestre con su misma letra, salón y área (1.º A pasa a 2.º A). Después puedes ajustar en Grupos.</span>
    @endif

    <div class="formulario__acciones">
        <button type="submit" class="btn btn--primario">Guardar</button>
        <a href="{{ route('semestres.index') }}" class="btn btn--secundario btn--enlace">Cancelar</a>
    </div>
</form>
@endsection

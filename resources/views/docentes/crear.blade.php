@extends('layouts.app')

@section('titulo', 'Nuevo docente')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<h1>Nuevo docente</h1>

<form method="POST" action="{{ route('docentes.store') }}" class="formulario">
    @csrf

        <p class="tenue" style="margin-top:0">
            Solo captura lo necesario para darlo de alta. El docente llena sus datos personales, su formación,
            sus horas frente a grupo y su disponibilidad desde su propia cuenta.
        </p>

        {{-- 1. Alta: lo mínimo que registra la administración --}}
        <fieldset class="formulario__grupo">
            <legend>Alta del docente</legend>

            <label for="numero_personal" class="campo__etiqueta">Número de personal</label>
            <input id="numero_personal" name="numero_personal" type="text" maxlength="20" value="{{ old('numero_personal') }}"
                class="campo @error('numero_personal') campo--error @enderror" required autofocus>
            @error('numero_personal') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

            <label for="nombre" class="campo__etiqueta">Nombre(s)</label>
            <input id="nombre" name="nombre" type="text" maxlength="60" value="{{ old('nombre') }}"
                class="campo @error('nombre') campo--error @enderror" required>
            @error('nombre') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

            <div class="formulario__fila">
                <div>
                    <label for="apellido_paterno" class="campo__etiqueta">Apellido paterno</label>
                    <input id="apellido_paterno" name="apellido_paterno" type="text" maxlength="60" value="{{ old('apellido_paterno') }}"
                        class="campo @error('apellido_paterno') campo--error @enderror" required>
                    @error('apellido_paterno') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="apellido_materno" class="campo__etiqueta">Apellido materno</label>
                    <input id="apellido_materno" name="apellido_materno" type="text" maxlength="60" value="{{ old('apellido_materno') }}"
                        class="campo @error('apellido_materno') campo--error @enderror">
                    @error('apellido_materno') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="formulario__fila">
                <div>
                    <label for="horas_plaza" class="campo__etiqueta">Horas de plaza</label>
                    <input id="horas_plaza" name="horas_plaza" type="number" min="1" max="40" value="{{ old('horas_plaza') }}"
                        class="campo @error('horas_plaza') campo--error @enderror" required>
                    @error('horas_plaza') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="categoria" class="campo__etiqueta">Categoría</label>
                    <input id="categoria" name="categoria" type="text" maxlength="50" value="{{ old('categoria') }}"
                        class="campo @error('categoria') campo--error @enderror">
                    @error('categoria') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
                </div>
            </div>
        </fieldset>

        {{-- 2. Cuenta: con esto el docente entra y llena lo demás --}}
        <fieldset class="formulario__grupo">
            <legend>Cuenta para entrar</legend>
            <label for="email_acceso" class="campo__etiqueta">Correo del docente</label>
            <input id="email_acceso" name="email_acceso" type="email" maxlength="255" value="{{ old('email_acceso') }}"
                class="campo @error('email_acceso') campo--error @enderror">
            <span class="campo__ayuda">Le llega un correo para crear su contraseña. Si lo dejas vacío, puedes crear la cuenta después en Editar.</span>
            @error('email_acceso') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        </fieldset>

        {{-- 3. Perfil: materias que puede impartir --}}
        @php
            $elegidas = old('materias', isset($docente) ? $docente->materias->pluck('id')->all() : []);
        @endphp
        <fieldset class="formulario__grupo">
            <legend>Materias que puede impartir</legend>

            @forelse ($materias->groupBy('semestre') as $semestre => $delSemestre)
                <h3 class="formulario__subtitulo">{{ $semestre }}.º semestre</h3>
                <div class="casillas">
                    @foreach ($delSemestre as $materia)
                        <label class="casilla">
                            <input type="checkbox" name="materias[]" value="{{ $materia->id }}"
                                @checked(in_array($materia->id, $elegidas))>
                            {{ $materia->clave_corta }} · {{ $materia->nombre }}
                        </label>
                    @endforeach
                </div>
            @empty
                <p>No hay materias activas registradas.</p>
            @endforelse

            @error('materias') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            @error('materias.*') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        </fieldset>

    <div class="formulario__acciones">
        <button type="submit" class="btn btn--primario">Guardar</button>
        <a href="{{ route('docentes.index') }}" class="btn btn--secundario btn--enlace">Cancelar</a>
    </div>
</form>
@endsection
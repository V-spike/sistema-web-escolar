@extends('layouts.app')

@section('titulo', 'Mis datos')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
<div class="barra-catalogo">
    <div>
        <h1>Mis datos</h1>
        <p class="tenue" style="margin:0">{{ $docente->nombre_completo }} · número de personal {{ $docente->numero_personal }}</p>
    </div>
    <div class="barra-catalogo__acciones">
        <a href="{{ route('mi.disponibilidad') }}" class="btn btn--secundario btn--chico btn--enlace">Mi disponibilidad</a>
    </div>
</div>

<form method="POST" action="{{ route('mis-datos.guardar') }}" class="formulario">
    @csrf
    @method('PUT')

    {{-- Las horas y la disponibilidad se capturan en "Mi disponibilidad", paso por paso --}}
    <div class="alerta {{ $docente->horas_frente_grupo === null ? 'alerta--aviso' : 'alerta--ok' }}">
        <h3>Mis horas: plaza de {{ $docente->horas_plaza }} h{{ $docente->horas_frente_grupo !== null ? " · {$docente->horas_clase} h frente a grupo · {$docente->horas_descarga} h de descarga" : '' }}</h3>
        <p style="margin:.3rem 0 0">
            @if ($docente->horas_frente_grupo === null)
                Todavía no dices cuántas horas das frente a grupo.
            @endif
            <a href="{{ route('mi.disponibilidad') }}">Captura o cambia tus horas y tu disponibilidad aquí</a>.
        </p>
    </div>

    <fieldset class="formulario__grupo">
        <legend>Datos personales</legend>
        <div class="formulario__fila">
            <div>
                <label for="curp" class="campo__etiqueta">CURP</label>
                <input id="curp" name="curp" type="text" minlength="18" maxlength="18" value="{{ old('curp', $docente->curp) }}"
                       class="campo @error('curp') campo--error @enderror" style="text-transform: uppercase" required>
                @error('curp') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="rfc" class="campo__etiqueta">RFC</label>
                <input id="rfc" name="rfc" type="text" minlength="12" maxlength="13" value="{{ old('rfc', $docente->rfc) }}"
                       class="campo @error('rfc') campo--error @enderror" style="text-transform: uppercase" required>
                @error('rfc') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
        </div>
        <div class="formulario__fila">
            <div>
                <label for="telefono" class="campo__etiqueta">Teléfono</label>
                <input id="telefono" name="telefono" type="tel" maxlength="20" value="{{ old('telefono', $docente->telefono) }}"
                       class="campo @error('telefono') campo--error @enderror" required>
                @error('telefono') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="correo" class="campo__etiqueta">Correo de contacto</label>
                <input id="correo" name="correo" type="email" maxlength="100" value="{{ old('correo', $docente->correo) }}"
                       class="campo @error('correo') campo--error @enderror">
                @error('correo') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
            </div>
        </div>
        <label for="cedula" class="campo__etiqueta">Cédula profesional</label>
        <input id="cedula" name="cedula" type="text" maxlength="20" value="{{ old('cedula', $docente->cedula) }}"
               class="campo @error('cedula') campo--error @enderror">
        @error('cedula') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
    </fieldset>

    @include('docentes._formacion')

    <div class="formulario__acciones">
        <button type="submit" class="btn btn--primario">Guardar mis datos</button>
    </div>
</form>

@endsection

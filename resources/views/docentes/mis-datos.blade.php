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

    {{-- Lo que registró la administración: el docente solo lo ve --}}
    <fieldset class="formulario__grupo">
        <legend>Mi plaza</legend>
        <p class="tenue" style="margin:0">
            Plaza de <strong>{{ $docente->horas_plaza }} h</strong>{{ $docente->categoria ? ' · ' . $docente->categoria : '' }}{{ $docente->sindicato ? ' · ' . $docente->sindicato : '' }}.
            Si algo está mal, avísale a la administración.
        </p>

        <label for="horas_frente_grupo" class="campo__etiqueta">¿Cuántas horas puedes dar clase frente a grupo?</label>
        <input id="horas_frente_grupo" name="horas_frente_grupo" type="number" min="0" max="{{ $docente->horas_plaza }}"
               value="{{ old('horas_frente_grupo', $docente->horas_frente_grupo ?? $docente->horas_plaza) }}"
               class="campo @error('horas_frente_grupo') campo--error @enderror" style="max-width:8rem" required>
        <span class="campo__ayuda">
            El resto de tu plaza es descarga: <strong id="horas-descarga">{{ $docente->horas_descarga }}</strong> h.
            Ya tienes {{ $asignadas }} h de clase en el horario.
        </span>
        @error('horas_frente_grupo') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

        <label for="descarga" class="campo__etiqueta">¿En qué ocupas tus horas de descarga?</label>
        <input id="descarga" name="descarga" type="text" maxlength="255" placeholder="Ej. Coordinación académica, oficina, actividades administrativas"
               value="{{ old('descarga', $docente->descarga) }}" class="campo @error('descarga') campo--error @enderror">
        @error('descarga') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
    </fieldset>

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

@push('scripts')
<script>
/* Muestra al momento cuántas horas quedan de descarga */
(function () {
    const frente = document.getElementById('horas_frente_grupo');
    const descarga = document.getElementById('horas-descarga');
    const plaza = {{ $docente->horas_plaza }};
    frente.addEventListener('input', function () {
        descarga.textContent = Math.max(0, plaza - (parseInt(frente.value, 10) || 0));
    });
})();
</script>
@endpush
@endsection

{{-- Tipo de periodo: decide qué grados se cursan. Se reutiliza en crear y editar. --}}
<fieldset class="formulario__grupo">
    <legend class="campo__etiqueta">¿Qué periodo es?</legend>
    @foreach (\App\Models\Semestre::TIPOS as $valor => $tipo)
        <label class="casilla">
            <input type="radio" name="tipo" value="{{ $valor }}" @checked(old('tipo', $tipoActual) === $valor) required>
            {{ $tipo['texto'] }}
        </label>
    @endforeach
    <span class="campo__ayuda">Cada año se repiten los mismos dos periodos; el tipo decide qué grados se pueden crear y qué materias se cargan.</span>
    @error('tipo') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
</fieldset>

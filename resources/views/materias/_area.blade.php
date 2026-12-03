{{-- Área de especialidad: solo para materias de 5.º y 6.º. Vacía = la llevan todos los grupos del semestre. --}}
<label for="area" class="campo__etiqueta">Área de especialidad</label>
<select id="area" name="area" class="campo @error('area') campo--error @enderror">
    <option value="">Ninguna: la llevan todos los grupos del semestre</option>
    @foreach (config('escolar.areas') as $valor => $texto)
        <option value="{{ $valor }}" @selected(old('area', $materia->area ?? '') === $valor)>Solo {{ $texto }}</option>
    @endforeach
</select>
<span class="campo__ayuda">Solo 5.º y 6.º tienen materias de especialidad.</span>
@error('area') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

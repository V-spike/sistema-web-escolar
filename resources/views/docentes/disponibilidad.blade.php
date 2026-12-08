@extends('layouts.app')

@section('titulo', $propia ? 'Mi disponibilidad' : 'Disponibilidad')

@section('menu')
    @include('panel.menu')
@endsection

{{--
    Corrección del profe: el docente captura sus horas y su disponibilidad en 3 pasos cortos.
    1) Tus horas  2) Cuándo puedes dar clase (tocar cuadros)  3) Imprimir, firmar y entregar.
    La administración ve la misma pantalla y puede corregir si hace falta.
--}}
@section('contenido')
@php
    $dias = config('escolar.dias');
    $necesita = $docente->horas_frente_grupo ?? 0;
    $tu = $propia ? 'tu' : 'su';
    $nombresPasos = [1 => 'Horas', 2 => 'Cuándo puede' . ($propia ? 's' : '') . ' dar clase', 3 => 'Imprimir y entregar'];
    $hecho = [1 => $horasListas, 2 => $semanaLista, 3 => (bool) $docente->disponibilidad_cotejada_at];
    $verPaso = fn ($n) => $rutas['ver'] . '?paso=' . $n;
@endphp

<div class="barra-catalogo">
    <div>
        <h1>{{ $propia ? 'Mi disponibilidad' : 'Disponibilidad de ' . $docente->nombre }}</h1>
        <p class="tenue" style="margin:0">{{ $docente->nombre_completo }}</p>
    </div>
    @unless ($propia)
        <div class="barra-catalogo__acciones">
            <a href="{{ route('docentes.index') }}" class="btn btn--secundario btn--chico btn--enlace">Volver a docentes</a>
        </div>
    @endunless
</div>

{{-- Los 3 pasos: se puede regresar a uno ya hecho --}}
<ol class="barra-pasos">
    @foreach ($nombresPasos as $n => $nombre)
        @php $alcanzable = $n === 1 || $horasListas; @endphp
        <li @class(['barra-pasos__paso', 'barra-pasos__paso--actual' => $paso === $n, 'barra-pasos__paso--hecho' => $hecho[$n] && $paso !== $n])>
            @if ($alcanzable && $paso !== $n)
                <a href="{{ $verPaso($n) }}"><span class="barra-pasos__numero">{{ $hecho[$n] ? '✓' : $n }}</span> {{ $nombre }}</a>
            @else
                <span><span class="barra-pasos__numero">{{ $hecho[$n] && $paso !== $n ? '✓' : $n }}</span> {{ $nombre }}</span>
            @endif
        </li>
    @endforeach
</ol>

{{-- ================= Paso 1: horas ================= --}}
@if ($paso === 1)
<form method="POST" action="{{ $rutas['horas'] }}" class="panel paso-disponibilidad">
    @csrf
    @method('PUT')
    <h2>Paso 1 · {{ $propia ? 'Tus' : 'Sus' }} horas a la semana</h2>
    <p class="tenue">Una plaza se reparte en horas <strong>frente a grupo</strong> (dando clase) y horas de <strong>descarga</strong> (oficina, coordinación, actividades administrativas).</p>

    <div class="formulario__fila">
        <div>
            <label for="horas_plaza" class="campo__etiqueta">¿De cuántas horas es {{ $tu }} plaza?</label>
            <input id="horas_plaza" name="horas_plaza" type="number" inputmode="numeric" min="1" max="40"
                   value="{{ old('horas_plaza', $docente->horas_plaza) }}"
                   class="campo campo--grande @error('horas_plaza') campo--error @enderror" required>
            @error('horas_plaza') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        </div>
        <div>
            <label for="horas_frente_grupo" class="campo__etiqueta">¿Cuántas de esas horas da{{ $propia ? 's' : '' }} clase frente a grupo?</label>
            <input id="horas_frente_grupo" name="horas_frente_grupo" type="number" inputmode="numeric" min="0" max="40"
                   value="{{ old('horas_frente_grupo', $docente->horas_frente_grupo) }}" placeholder="Ej. 10"
                   class="campo campo--grande @error('horas_frente_grupo') campo--error @enderror" required>
            @error('horas_frente_grupo') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
        </div>
    </div>

    {{-- Se actualiza al escribir: así se entiende el reparto sin hacer cuentas --}}
    <div class="reparto" id="reparto" aria-live="polite">
        <div class="reparto__barra"><i id="reparto-clase"></i></div>
        <p class="reparto__texto" id="reparto-texto"></p>
    </div>

    <div id="bloque-descarga">
        <label for="descarga" class="campo__etiqueta">¿En qué ocupa{{ $propia ? 's' : '' }} las horas de descarga?</label>
        <input id="descarga" name="descarga" type="text" maxlength="255"
               placeholder="Ej. Coordinación académica, oficina, actividades administrativas"
               value="{{ old('descarga', $docente->descarga) }}" class="campo @error('descarga') campo--error @enderror">
        @error('descarga') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror
    </div>

    @if ($asignadas > 0)
        <p class="campo__ayuda">Ya tiene{{ $propia ? 's' : '' }} {{ $asignadas }} h de clase en el horario de este periodo.</p>
    @endif

    <div class="formulario__acciones">
        <button type="submit" class="btn btn--primario">Guardar y seguir</button>
    </div>
</form>

@push('scripts')
<script>
/* Paso 1: muestra al momento cuántas horas son de clase y cuántas de descarga */
(function () {
    const plaza = document.getElementById('horas_plaza');
    const frente = document.getElementById('horas_frente_grupo');
    const barra = document.getElementById('reparto-clase');
    const texto = document.getElementById('reparto-texto');
    const bloqueDescarga = document.getElementById('bloque-descarga');

    function actualizar() {
        const p = parseInt(plaza.value, 10) || 0;
        const f = parseInt(frente.value, 10);
        if (!p || isNaN(f)) {
            barra.style.width = '0';
            texto.textContent = 'Escribe las dos cantidades para ver el reparto.';
            bloqueDescarga.hidden = false;
            return;
        }
        if (f > p) {
            barra.style.width = '100%';
            texto.textContent = 'Las horas frente a grupo no pueden ser más que la plaza (' + p + ' h).';
            texto.classList.add('reparto__texto--error');
            return;
        }
        texto.classList.remove('reparto__texto--error');
        barra.style.width = (f * 100 / p) + '%';
        const descarga = p - f;
        texto.innerHTML = '<strong>' + f + ' h</strong> de clase + <strong>' + descarga + ' h</strong> de descarga = ' + p + ' h de plaza';
        bloqueDescarga.hidden = descarga === 0;
    }

    plaza.addEventListener('input', actualizar);
    frente.addEventListener('input', actualizar);
    actualizar();
})();
</script>
@endpush
@endif

{{-- ================= Paso 2: tocar las horas disponibles ================= --}}
@if ($paso === 2)
<form method="POST" action="{{ $rutas['semana'] }}" class="panel paso-disponibilidad" id="form-semana">
    @csrf
    @method('PUT')
    <h2>Paso 2 · ¿Cuándo puede{{ $propia ? 's' : '' }} dar clase?</h2>
    <p>
        Toca los cuadros de las horas en que <strong>sí</strong> puede{{ $propia ? 's' : '' }} dar clase. Se ponen en verde.
        Marca al menos <strong>{{ $necesita }} h</strong>, que son {{ $tu }}s horas frente a grupo; entre más marques, más fácil es acomodar {{ $tu }} horario.
    </p>

    <div class="contador" id="contador" data-necesita="{{ $necesita }}" aria-live="polite">
        <span class="contador__numero"><span id="contador-n">{{ $marcadas }}</span> h marcadas</span>
        <span class="contador__meta" id="contador-meta"></span>
    </div>

    @error('espacios') <div class="mensaje mensaje--error">{{ $message }}</div> @enderror

    <div class="cuadricula__atajos">
        <button type="button" class="btn btn--secundario btn--chico" data-marcar="todo">Marcar toda la semana</button>
        <button type="button" class="btn btn--fantasma btn--chico" data-marcar="nada">Borrar todo</button>
    </div>

    <div class="cuadricula__marco">
    <table class="cuadricula">
        <thead>
            <tr>
                <th scope="col" class="cuadricula__hora">Hora</th>
                @foreach ($dias as $d => $nombre)
                    <th scope="col">
                        <button type="button" class="cuadricula__dia" data-dia="{{ $d }}" title="Marcar o quitar todo el {{ mb_strtolower($nombre) }}">
                            <span class="cuadricula__dia-largo">{{ $nombre }}</span><span class="cuadricula__dia-corto">{{ mb_substr($nombre, 0, 3) }}</span>
                        </button>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($espacios as $e => $espacio)
                {{-- Si entre esta hora y la anterior hay un hueco, es un receso --}}
                @if ($e > 0 && $espacio['inicio'] > $espacios[$e - 1]['fin'])
                    <tr class="cuadricula__receso">
                        <th scope="row">{{ \App\Horarios\Hora::aTexto($espacios[$e - 1]['fin']) }}</th>
                        <td colspan="{{ count($dias) }}">Receso</td>
                    </tr>
                @endif
                <tr>
                    <th scope="row" class="cuadricula__hora">
                        {{ \App\Horarios\Hora::aTexto($espacio['inicio']) }}<span class="cuadricula__hasta">–{{ \App\Horarios\Hora::aTexto($espacio['fin']) }}</span>
                    </th>
                    @foreach ($dias as $d => $nombre)
                        @php
                            $ocupado = $ocupados[$d][$e];
                            $marcado = in_array($e, old("espacios.$d", $marcados[$d][$e] || $ocupado ? [$e] : []));
                        @endphp
                        <td>
                            <label @class(['cuadro', 'cuadro--clase' => $ocupado]) title="{{ $nombre }} {{ \App\Horarios\Hora::aTexto($espacio['inicio']) }}{{ $ocupado ? ' · ya tiene clase: ' . $ocupado : '' }}">
                                <input type="checkbox" name="espacios[{{ $d }}][]" value="{{ $e }}" data-dia="{{ $d }}"
                                       @checked($marcado || $ocupado) @if ($ocupado) data-fijo="1" onclick="return false" @endif>
                                <span class="cuadro__texto">{{ $ocupado ?: 'Disponible' }}</span>
                                @unless ($ocupado)<span class="cuadro__corto" aria-hidden="true">✓</span>@endunless
                            </label>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
    <p class="campo__ayuda">Toca el nombre de un día para marcarlo o quitarlo completo. Los cuadros azules ya tienen clase y no se pueden quitar.</p>

    <div class="formulario__acciones">
        <a href="{{ $verPaso(1) }}" class="btn btn--secundario btn--enlace">Regresar</a>
        <button type="submit" class="btn btn--primario">Guardar y seguir</button>
    </div>
</form>

@push('scripts')
<script>
/* Paso 2: contador en vivo y atajos (día completo, toda la semana, borrar) */
(function () {
    const form = document.getElementById('form-semana');
    const casillas = Array.from(form.querySelectorAll('input[type=checkbox][name^="espacios"]'));
    const n = document.getElementById('contador-n');
    const meta = document.getElementById('contador-meta');
    const contador = document.getElementById('contador');
    const necesita = parseInt(contador.dataset.necesita, 10) || 0;

    function contar() {
        const total = casillas.filter(c => c.checked).length;
        n.textContent = total;
        const listo = total > 0 && total >= necesita;
        contador.classList.toggle('contador--listo', listo);
        meta.textContent = listo
            ? '✓ Suficiente para tus ' + necesita + ' h frente a grupo'
            : 'Faltan ' + (necesita - total || 1) + ' h para llegar a ' + Math.max(necesita, 1) + ' h';
    }

    function poner(lista, valor) {
        lista.forEach(c => { if (!c.dataset.fijo) c.checked = valor; });
        contar();
    }

    form.addEventListener('change', contar);
    form.querySelectorAll('[data-marcar]').forEach(b => b.addEventListener('click', () => poner(casillas, b.dataset.marcar === 'todo')));
    form.querySelectorAll('.cuadricula__dia').forEach(b => b.addEventListener('click', () => {
        const delDia = casillas.filter(c => c.dataset.dia === b.dataset.dia);
        // Si todo el día ya está marcado, lo quita; si no, lo marca completo
        poner(delDia, !delDia.every(c => c.checked));
    }));
    contar();
})();
</script>
@endpush
@endif

{{-- ================= Paso 3: imprimir, firmar, entregar ================= --}}
@if ($paso === 3)
<div class="panel paso-disponibilidad">
    <h2>Paso 3 · Imprimir, firmar y entregar</h2>

    <dl class="resumen-horas">
        <div><dt>Plaza</dt><dd>{{ $docente->horas_plaza }} h</dd></div>
        <div><dt>Frente a grupo</dt><dd>{{ $docente->horas_clase }} h</dd></div>
        <div><dt>Descarga</dt><dd>{{ $docente->horas_descarga }} h</dd></div>
        <div><dt>Disponible</dt><dd>{{ $marcadas }} h</dd></div>
    </dl>
    @if ($docente->descarga)
        <p class="tenue">Descarga: {{ $docente->descarga }}</p>
    @endif

    @if (! $semanaLista)
        <div class="alerta alerta--aviso">
            <h3>Falta marcar cuándo puede{{ $propia ? 's' : '' }} dar clase</h3>
            <p style="margin:0">Hay {{ $marcadas }} h marcadas y se necesitan al menos {{ $necesita }} h. <a href="{{ $verPaso(2) }}">Ir al paso 2</a></p>
        </div>
    @elseif ($docente->disponibilidad_cotejada_at)
        <div class="alerta alerta--ok">
            <h3>✓ La administración ya cotejó el formato firmado ({{ $docente->disponibilidad_cotejada_at->format('d/m/Y') }})</h3>
        </div>
    @else
        <ol class="lista-pasos">
            <li>Imprime el formato con el botón de abajo.</li>
            <li>Revisa que tus horas y tu disponibilidad estén bien, y fírmalo.</li>
            <li>Entrégalo en la dirección. Ahí lo cotejan con lo que capturaste.</li>
        </ol>
        <div class="alerta alerta--aviso">
            <h3>Pendiente: entregar el formato firmado</h3>
            <p style="margin:0">Si cambias algo después de que lo coteje la administración, habrá que entregarlo de nuevo.</p>
        </div>
    @endif

    <div class="formulario__acciones">
        <a href="{{ $verPaso(2) }}" class="btn btn--secundario btn--enlace">Cambiar disponibilidad</a>
        @if ($semanaLista)
            <a href="{{ $rutas['formato'] }}" class="btn btn--primario btn--enlace">Imprimir formato para firmar</a>
        @endif
        @if (! $propia && $semanaLista && ! $docente->disponibilidad_cotejada_at)
            <form method="POST" action="{{ route('docentes.disponibilidad.cotejar', $docente) }}"
                  onsubmit="return confirm('¿Ya revisaste que el formato firmado coincide con lo capturado?')">
                @csrf
                @method('PATCH')
                <button type="submit" class="btn btn--primario">Marcar como cotejada</button>
            </form>
        @endif
    </div>
</div>
@endif
@endsection

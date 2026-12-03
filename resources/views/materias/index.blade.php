@extends('layouts.app')

@section('titulo', 'Materias')

@section('menu')
    @include('panel.menu')
@endsection

@section('contenido')
@php
    $tipos = App\Models\Materia::TIPOS;
@endphp
<div class="barra-catalogo">
    <div>
        <h1>Materias</h1>
        <p class="tenue" style="margin:0">Plan de estudios. Cada grupo recibe solo las materias de su semestre (y de su área en 5.º y 6.º).</p>
    </div>
    <a href="{{ route('materias.create') }}" class="btn btn--primario btn--enlace">Nueva materia</a>
</div>

<nav class="filtros" aria-label="Filtrar por semestre">
    <a href="{{ route('materias.index') }}" @class(['btn', 'btn--chico', 'btn--enlace', 'btn--primario' => ! $semestre, 'btn--secundario' => $semestre])>Todas</a>
    @foreach (range(1, 6) as $n)
        <a href="{{ route('materias.index', ['semestre' => $n]) }}"
           @class(['btn', 'btn--chico', 'btn--enlace', 'btn--primario' => $semestre === $n, 'btn--secundario' => $semestre !== $n])>{{ $n }}.º</a>
    @endforeach
</nav>

<div class="tabla-contenedor">
    <table class="tabla-catalogo">
        <thead>
            <tr><th>Clave</th><th>Clave corta</th><th>Nombre</th><th>Semestre</th><th>La llevan</th><th>Tipo</th><th>Horas/semana</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
        @forelse ($materias as $materia)
            <tr @class(['tabla-catalogo__fila--baja' => ! $materia->activo])>
                <td>{{ $materia->clave }}</td>
                <td>{{ $materia->clave_corta ?? '—' }}</td>
                <td>{{ $materia->nombre }}</td>
                <td>{{ $materia->semestre }}.º</td>
                <td>{{ $materia->area_texto ? 'Solo ' . $materia->area_texto : 'Todos los grupos' }}</td>
                <td>{{ $tipos[$materia->tipo] ?? $materia->tipo }}</td>
                <td>{{ $materia->horas_semana }}</td>
                <td>
                    <span @class(['etiqueta', 'etiqueta--activa' => $materia->activo, 'etiqueta--baja' => ! $materia->activo])>
                        {{ $materia->activo ? 'Activa' : 'Baja' }}
                    </span>
                </td>
                <td class="tabla-catalogo__acciones">
                    <a href="{{ route('materias.edit', $materia) }}" class="btn btn--secundario btn--chico btn--enlace">Editar</a>
                    <form method="POST" action="{{ route('materias.estado', $materia) }}"
                          onsubmit="return confirm('¿Seguro que quieres cambiar el estado de esta materia?')">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn--chico {{ $materia->activo ? 'btn--peligro' : 'btn--secundario' }}">
                            {{ $materia->activo ? 'Dar de baja' : 'Reactivar' }}
                        </button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="9">Todavía no hay materias. Registra la primera con “Nueva materia”.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
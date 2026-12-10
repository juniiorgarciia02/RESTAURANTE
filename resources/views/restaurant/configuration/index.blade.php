@extends('adminlte::page')

@section('title', 'Configuración del restaurante')

@section('content')
<div class="container-fluid">
    <h1>Configuración del restaurante</h1>
    @include('partials.flash')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><strong>Áreas y mesas</strong></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('restaurant.config.areas.store') }}" class="form-row mb-3">
                        @csrf
                        <div class="col"><input name="name" class="form-control" placeholder="Nueva área" required></div>
                        <div class="col-auto"><button class="btn btn-primary">Agregar área</button></div>
                    </form>
                    @foreach ($areas as $area)
                        <div class="border rounded p-2 mb-2">
                            <strong>{{ $area->name }}</strong>
                            <div class="small text-muted mb-2">
                                @forelse ($area->tables as $table) Mesa {{ $table->name }} ({{ $table->seats }})@if (!$loop->last), @endif
                                @empty Sin mesas @endforelse
                            </div>
                            <form method="POST" action="{{ route('restaurant.config.tables.store') }}" class="form-row">
                                @csrf
                                <input type="hidden" name="dining_area_id" value="{{ $area->id }}">
                                <div class="col"><input name="name" class="form-control form-control-sm" placeholder="Mesa" required></div>
                                <div class="col"><input type="number" name="seats" class="form-control form-control-sm" value="4" min="1" max="255" required></div>
                                <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Agregar mesa</button></div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><strong>Grupos y modificadores</strong></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('restaurant.config.groups.store') }}" class="form-row mb-3">
                        @csrf
                        <div class="col"><input name="name" class="form-control" placeholder="Ej. Término" required></div>
                        <div class="col"><input type="number" name="min_select" class="form-control" value="0" min="0" max="20" title="Mínimo"></div>
                        <div class="col"><input type="number" name="max_select" class="form-control" value="1" min="0" max="20" title="Máximo"></div>
                        <div class="col-auto"><button class="btn btn-primary">Agregar grupo</button></div>
                    </form>
                    @foreach ($groups as $group)
                        <div class="border rounded p-2 mb-2">
                            <strong>{{ $group->name }}</strong>
                            <small class="text-muted">(mín. {{ $group->min_select }}, máx. {{ $group->max_select ?: 'sin límite' }})</small>
                            <div class="small mb-2">
                                @forelse ($group->modifiers as $modifier)
                                    {{ $modifier->name }} (+{{ number_format($modifier->price, 2) }})@if (!$loop->last), @endif
                                @empty Sin opciones @endforelse
                            </div>
                            <form method="POST" action="{{ route('restaurant.config.modifiers.store') }}" class="form-row">
                                @csrf
                                <input type="hidden" name="modifier_group_id" value="{{ $group->id }}">
                                <div class="col"><input name="name" class="form-control form-control-sm" placeholder="Opción" required></div>
                                <div class="col"><input type="number" name="price" class="form-control form-control-sm" value="0" min="0" step="0.01"></div>
                                <div class="col"><select name="ingredient_id" class="form-control form-control-sm"><option value="">Sin insumo</option>@foreach ($ingredients as $ingredient)<option value="{{ $ingredient->id }}">{{ $ingredient->name }}</option>@endforeach</select></div>
                                <div class="col"><input type="number" name="ingredient_quantity" class="form-control form-control-sm" value="0" min="0" step="0.0001" title="Cantidad de insumo"></div>
                                <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Agregar</button></div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><strong>Asignar modificadores a platos</strong></div>
        <div class="card-body">
            @forelse ($dishes as $dish)
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong>{{ $dish->name }}</strong>
                        <form method="POST" action="{{ route('restaurant.config.dishes.availability', $dish) }}" class="d-inline">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="active" value="{{ $dish->active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $dish->active ? 'btn-outline-danger' : 'btn-success' }}">
                                {{ $dish->active ? 'Marcar agotado' : 'Volver a disponible' }}
                            </button>
                        </form>
                    </div>
                    <form method="POST" action="{{ route('restaurant.config.dishes.groups.sync', $dish) }}">
                        @csrf
                        @method('PUT')
                        <div class="d-flex flex-wrap my-2">
                            @foreach ($groups->where('active', true) as $group)
                                <label class="mr-3">
                                    <input type="checkbox" name="modifier_group_ids[]" value="{{ $group->id }}"
                                        {{ $dish->modifierGroups->contains('id', $group->id) ? 'checked' : '' }}>
                                    {{ $dish->modifierGroups->contains('id', $group->id) ? $group->name : $group->name }}
                                </label>
                            @endforeach
                        </div>
                        <button class="btn btn-sm btn-outline-primary">Guardar opciones del plato</button>
                    </form>
                </div>
            @empty
                <p class="text-muted mb-0">Crea productos de tipo Plato para asignarles modificadores.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><strong>Recetas</strong></div>
        <div class="card-body">
            @foreach ($dishes as $dish)
                @if ($dish->recipeItems->isNotEmpty())
                    <div class="mb-2"><strong>{{ $dish->name }}:</strong>
                        @foreach ($dish->recipeItems as $recipe)
                            <span class="mr-2">
                                {{ $recipe->quantity }} {{ $recipe->ingredient->unit }} {{ $recipe->ingredient->name }}
                                <form method="POST" action="{{ route('restaurant.config.recipes.destroy', $recipe) }}" class="d-inline"
                                    onsubmit="return confirm('¿Eliminar este ingrediente de la receta?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-link btn-sm text-danger p-0">&times;</button>
                                </form>
                            </span>
                        @endforeach
                    </div>
                @endif
            @endforeach
            <form method="POST" action="{{ route('restaurant.config.recipes.store') }}" class="form-row">
                @csrf
                <div class="col-md-4">
                    <select name="product_id" class="form-control" required>
                        <option value="">Plato</option>
                        @foreach ($dishes as $dish)<option value="{{ $dish->id }}">{{ $dish->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <select name="ingredient_id" class="form-control" required>
                        <option value="">Ingrediente</option>
                        @foreach ($ingredients as $ingredient)<option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->unit }})</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><input type="number" name="quantity" class="form-control" min="0.0001" step="0.0001" placeholder="Cantidad" required></div>
                <div class="col-md-2"><button class="btn btn-primary btn-block">Guardar receta</button></div>
            </form>
        </div>
    </div>
</div>
@stop

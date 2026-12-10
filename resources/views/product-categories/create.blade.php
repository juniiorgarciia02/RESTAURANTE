@extends('adminlte::page')

@section('title', 'Nueva Categoría')

@section('content')

<div class="container-fluid list-page category-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Nueva Categoría</h1>
            <div class="text-muted">Crea una categoría para organizar tus productos</div>
        </div>

        <a href="{{ route('product-categories.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>

    @include('partials.flash', ['hideErrorList' => true])

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Revisa los siguientes campos:</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row justify-content-center">

        <div class="col-lg-7 mb-4">
            <form method="POST" action="{{ route('product-categories.store') }}">
                @csrf

                <div class="card shadow-sm">
                    <div class="card-header bg-white">
                        <h6 class="text-uppercase text-muted mb-0">
                            <i class="fas fa-tag mr-1"></i> Detalles de la Categoría
                        </h6>
                    </div>

                    <div class="card-body">

                        <div class="mb-3">
                            <label>Nombre</label>
                            <input type="text" id="name" name="name" class="form-control form-control-lg text-upper" maxlength="100"
                                placeholder="Ej. Bebidas Calientes" value="{{ old('name') }}" required>
                        </div>

                        <div class="mb-3">
                            <label>Descripción <span class="text-muted font-weight-normal">(opcional)</span></label>
                            <textarea id="description" name="description" class="form-control text-upper" maxlength="500" rows="3"
                                placeholder="Breve descripción de qué productos agrupa esta categoría">{{ old('description') }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label>Estación del restaurante</label>
                            <select name="station" class="form-control">
                                @foreach (\App\Models\ProductCategory::STATIONS as $key => $label)
                                    <option value="{{ $key }}" {{ old('station', 'kitchen') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="active" name="active" value="1"
                                {{ old('active', true) ? 'checked' : '' }}>
                            <label class="custom-control-label" for="active">Categoría activa</label>
                        </div>
                        <small class="text-muted d-block mt-1">
                            Las categorías inactivas no aparecen al crear productos nuevos.
                        </small>

                    </div>

                    <div class="card-footer bg-white text-right">
                        <a href="{{ route('product-categories.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                        <button class="btn btn-success px-4">
                            <i class="fas fa-save mr-1"></i> Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="card shadow-sm preview-card">
                <div class="card-header bg-white">
                    <h6 class="text-uppercase text-muted mb-0">
                        <i class="fas fa-eye mr-1"></i> Vista Previa
                    </h6>
                </div>
                <div class="card-body text-center">
                    <div class="preview-icon mb-3">
                        <i class="fas fa-tag"></i>
                    </div>

                    <div class="preview-name" id="previewName">Nombre de la categoría</div>

                    <p class="preview-description text-muted small" id="previewDescription">
                        Aquí se mostrará la descripción que escribas.
                    </p>

                    <span class="badge badge-success" id="previewStatus">Activa</span>
                </div>
            </div>
        </div>

    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')

    <style>
        .category-page .preview-card {
            position: sticky;
            top: 1rem;
        }

        .preview-icon {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            background: #eef2ff;
            color: #4f5bd5;
            font-size: 1.6rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
        }

        .preview-name {
            font-size: 1.15rem;
            font-weight: 700;
            color: #2c3440;
            margin-top: .25rem;
            word-break: break-word;
        }

        .preview-description {
            min-height: 2.5rem;
        }
    </style>
@stop

@section('js')
    <script>
        const nameInput = document.getElementById('name');
        const descInput = document.getElementById('description');
        const activeInput = document.getElementById('active');

        const previewName = document.getElementById('previewName');
        const previewDescription = document.getElementById('previewDescription');
        const previewStatus = document.getElementById('previewStatus');

        function updatePreview() {
            previewName.textContent = nameInput.value.trim() || 'Nombre de la categoría';
            previewDescription.textContent = descInput.value.trim() || 'Aquí se mostrará la descripción que escribas.';

            if (activeInput.checked) {
                previewStatus.textContent = 'Activa';
                previewStatus.className = 'badge badge-success';
            } else {
                previewStatus.textContent = 'Inactiva';
                previewStatus.className = 'badge badge-secondary';
            }
        }

        [nameInput, descInput, activeInput].forEach(el => el.addEventListener('input', updatePreview));
        activeInput.addEventListener('change', updatePreview);
        updatePreview();
    </script>
@stop

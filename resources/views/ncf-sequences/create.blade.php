@extends('adminlte::page')

@section('title', 'Nuevo Rango de NCF')

@section('content')

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>No se pudo guardar el rango:</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('ncf-sequences.store') }}">

        @csrf

        <div class="card">

            <div class="card-body">

                <div class="mb-3">

                    <label>Tipo de Comprobante</label>

                    <select name="ncf_type" class="form-control" required>
                        @foreach (\App\Models\NcfSequence::TYPES as $value => $label)
                            <option value="{{ $value }}" {{ old('ncf_type') === $value ? 'selected' : '' }}>
                                {{ $value }} - {{ $label }}
                            </option>
                        @endforeach
                    </select>

                </div>

                <div class="mb-3">

                    <label>Número Inicial</label>

                    <input type="number" min="1" name="range_from" class="form-control"
                        value="{{ old('range_from') }}" required>

                </div>

                <div class="mb-3">

                    <label>Número Final</label>

                    <input type="number" min="1" name="range_to" class="form-control"
                        value="{{ old('range_to') }}" required>

                </div>

                <div class="mb-3">

                    <label>Fecha de Vencimiento</label>

                    <input type="date" name="expiration_date" class="form-control"
                        min="{{ now()->addDay()->toDateString() }}" value="{{ old('expiration_date') }}" required>

                    <small class="form-text text-muted">Debe ser una fecha posterior a hoy.</small>

                </div>

                <div style="text-align: end">
                    <button class="btn btn-success">

                        Guardar

                    </button>
                </div>

            </div>

        </div>

    </form>

@endsection

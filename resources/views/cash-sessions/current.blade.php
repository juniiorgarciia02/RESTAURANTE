@extends('adminlte::page')

@section('title', 'Mi Turno')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">{{ $session->cashRegister->name }} — Turno #{{ $session->id }}</h1>
            <div class="text-muted">
                {{ $session->user->name }} · abierto desde {{ $session->opened_at->format('d/m/Y h:i A') }}
            </div>
        </div>

        <div>
            <a href="{{ route('pos.index') }}" class="btn btn-success">
                <i class="fas fa-shopping-basket mr-1"></i> Ir al Punto de Venta
            </a>
            <a href="{{ route('cash-sessions.show', $session) }}" class="btn btn-outline-secondary">
                <i class="fas fa-list mr-1"></i> Detalle
            </a>
            <a href="{{ route('cash-sessions.print', $session) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="fas fa-print mr-1"></i> Corte X
            </a>
        </div>
    </div>

    @include('partials.flash')

    @include('cash-sessions._summary')

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-exchange-alt mr-1"></i> Retiro / entrada de efectivo</h6>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('cash-sessions.movement', $session) }}">
                        @csrf
                        <div class="form-row">
                            <div class="form-group col-md-5">
                                <select name="type" class="form-control">
                                    <option value="expense">Retiro (sale)</option>
                                    <option value="income">Entrada (entra)</option>
                                </select>
                            </div>
                            <div class="form-group col-md-7">
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="Monto" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <input type="text" name="description" maxlength="200" class="form-control"
                                placeholder="Motivo (ej. retiro parcial a bóveda)" required>
                        </div>
                        <button class="btn btn-outline-primary"><i class="fas fa-check mr-1"></i> Registrar</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-lock mr-1"></i> Cerrar turno (arqueo)</h6>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('cash-sessions.close', $session) }}"
                        onsubmit="return confirm('¿Cerrar el turno? Ya no podrá vender en esta caja hasta abrir otro.')">
                        @csrf

                        <div class="form-group">
                            <label>Efectivo contado</label>
                            <input type="number" step="0.01" min="0" name="counted_cash" id="counted_cash"
                                class="form-control form-control-lg" required>
                        </div>

                        <div class="form-group">
                            <label>Diferencia</label>
                            <input type="text" id="difference" class="form-control font-weight-bold" readonly>
                        </div>

                        <div class="form-group">
                            <label>Notas <span class="text-muted font-weight-normal">(opcional)</span></label>
                            <textarea name="closing_notes" rows="2" maxlength="500" class="form-control"></textarea>
                        </div>

                        <button class="btn btn-danger"><i class="fas fa-lock mr-1"></i> Cerrar Turno</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@section('js')
<script>
    document.getElementById('counted_cash').addEventListener('input', function () {
        const expected = {{ $summary['expected_cash'] }};
        const diff = (parseFloat(this.value) || 0) - expected;
        const out = document.getElementById('difference');
        out.value = (diff < 0 ? 'Faltante ' : diff > 0 ? 'Sobrante ' : 'Cuadra ') + 'RD$ ' + Math.abs(diff).toFixed(2);
        out.classList.toggle('text-danger', diff < 0);
        out.classList.toggle('text-success', diff >= 0);
    });
</script>
@stop

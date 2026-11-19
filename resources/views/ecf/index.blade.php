@extends('adminlte::page')

@section('title', 'Facturación Electrónica')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Facturación Electrónica (e-CF)</h1>
            <div class="text-muted">
                Proveedor: <strong>{{ ['http' => 'PSFE (API)', 'dgii' => 'DGII directo'][$settings->ecf_provider] ?? 'Sandbox (simulado)' }}</strong> ·
                Ambiente: <strong>{{ ['test' => 'Pruebas', 'cert' => 'Certificación', 'prod' => 'Producción'][$settings->ecf_environment] ?? $settings->ecf_environment }}</strong>
                @unless ($settings->ecf_enabled)
                    · <span class="text-danger">La emisión electrónica está desactivada en Empresa</span>
                @endunless
            </div>
        </div>
        <div>
            <a href="{{ route('ecf.certification.index') }}" class="btn btn-outline-secondary mb-2 mr-1"><i class="fas fa-award mr-1"></i> Certificación DGII</a>
            <form method="POST" action="{{ route('ecf.process') }}" class="d-inline">
                @csrf
                <button class="btn btn-primary mb-2"><i class="fas fa-sync mr-1"></i> Procesar pendientes ahora</button>
            </form>
        </div>
    </div>

    @include('partials.flash')

    @if (!in_array($settings->ecf_provider, ['http', 'dgii'], true))
        <div class="alert alert-warning">
            <i class="fas fa-flask mr-1"></i>
            Está usando el proveedor <strong>sandbox</strong>: los documentos se aceptan de forma simulada y <strong>no se envían a la DGII</strong>.
            Configure "DGII directo" o un PSFE en <a href="{{ route('company-settings.index') }}">Empresa</a> antes de operar en producción.
        </div>
    @endif

    <div class="row">
        @foreach (\App\Http\Controllers\EcfController::STATUSES as $key => $label)
            @php($color = ['pending' => 'warning', 'sent' => 'info', 'contingency' => 'secondary', 'accepted' => 'success', 'conditional' => 'success', 'rejected' => 'danger'][$key])
            <div class="col-6 col-md-2 mb-3">
                <a href="{{ request()->fullUrlWithQuery(['status' => $status === $key ? null : $key, 'page' => null]) }}"
                    class="card stat-card border-left-{{ $color }} shadow-sm h-100 text-reset {{ $status === $key ? 'bg-light' : '' }}">
                    <div class="card-body py-2">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="stat-value">{{ number_format($counts[$key] ?? 0) }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center">
            <ul class="nav nav-pills">
                <li class="nav-item"><a class="nav-link {{ $kind === 'sales' ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['kind' => 'sales', 'page' => null]) }}">Facturas</a></li>
                <li class="nav-item"><a class="nav-link {{ $kind === 'credit-notes' ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['kind' => 'credit-notes', 'page' => null]) }}">Notas de crédito</a></li>
            </ul>
            <form method="GET" class="form-inline mt-2 mt-md-0">
                <input type="hidden" name="kind" value="{{ $kind }}">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Buscar e-NCF">
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 list-table">
                    <thead>
                        <tr>
                            <th>e-NCF</th>
                            <th>Fecha</th>
                            <th class="text-right">Total</th>
                            <th>Estado</th>
                            <th>TrackId</th>
                            <th>Cód. seguridad</th>
                            <th class="text-center">Intentos</th>
                            <th>Detalle</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($documents as $doc)
                            <tr>
                                <td class="font-weight-bold">{{ $doc->ncf_number }}</td>
                                <td class="text-nowrap">{{ $doc->created_at->format('d/m/Y h:i A') }}</td>
                                <td class="text-right">{{ number_format((float) $doc->total, 2) }}</td>
                                <td>@include('sales._ecf-badge', ['status' => $doc->ecf_status])</td>
                                <td class="small">{{ $doc->ecf_track_id ?? '—' }}</td>
                                <td>{{ $doc->ecf_security_code ?? '—' }}</td>
                                <td class="text-center">{{ $doc->ecf_attempts }}</td>
                                <td class="small text-muted" style="max-width: 260px">{{ \Illuminate\Support\Str::limit($doc->ecf_response['message'] ?? $doc->ecf_response['error'] ?? '', 90) }}</td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('ecf.show', [$kind, $doc->id]) }}" class="btn btn-sm btn-light" title="Ver documento"><i class="fas fa-code"></i></a>
                                    @unless (in_array($doc->ecf_status, ['accepted', 'conditional'], true))
                                        <form method="POST" action="{{ route('ecf.retry', [$kind, $doc->id]) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary" title="Reenviar"><i class="fas fa-redo"></i></button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">No hay comprobantes electrónicos{{ $status ? ' en este estado' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($documents->hasPages())
            <div class="card-footer bg-white">{{ $documents->links() }}</div>
        @endif
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

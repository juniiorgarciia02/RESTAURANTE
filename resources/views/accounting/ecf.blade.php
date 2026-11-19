@extends('adminlte::page')

@section('title', 'Envío de e-CF a la DGII')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Envío de facturas electrónicas a la DGII</h1>
            <div class="text-muted">
                {{ $filters[$status] }}
                @if ($datesApply) · del {{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }} @else · todas las fechas @endif
            </div>
        </div>
        <div>
            @can('ecf.manage')
                <form method="POST" action="{{ route('ecf.process') }}" class="d-inline">
                    @csrf
                    <button class="btn btn-primary mb-2" {{ $summary['unsent'] ? '' : 'disabled' }}>
                        <i class="fas fa-paper-plane mr-1"></i> Procesar pendientes ahora
                    </button>
                </form>
            @endcan
            <a href="{{ route('reports.ecf', request()->except('export') + ['export' => 'csv']) }}" class="btn btn-outline-success mb-2"><i class="fas fa-file-excel mr-1"></i> Excel</a>
        </div>
    </div>

    @include('partials.flash')

    @if ($summary['unsent'] > 0)
        <div class="alert {{ $summary['overdue'] > 0 || $summary['oldest']->lt(now()->subDay()) ? 'alert-danger' : 'alert-warning' }}">
            <i class="fas fa-wifi mr-1"></i>
            <strong>{{ $summary['unsent'] }}</strong> factura(s) todavía no tienen respuesta de la DGII; la más vieja es del
            <strong>{{ $summary['oldest']->format('d/m/Y h:i a') }}</strong> (hace {{ $summary['oldest']->diffForHumans(null, true) }}).
            El sistema las reintenta solo cada pocos minutos durante {{ $summary['deadline_hours'] }} horas.
            @if ($summary['overdue'] > 0)
                <strong>{{ $summary['overdue'] }} ya pasaron ese plazo</strong>: con internet, pulse <em>Procesar pendientes ahora</em>.
            @endif
        </div>
    @endif

    <div class="alert alert-light border small">
        <i class="fas fa-info-circle mr-1"></i>
        Toda factura emitida se envía a la DGII; no se puede retener ni escoger cuáles. Si una salió con un error
        (precio, cliente, RNC), se corrige con una <strong>nota de crédito</strong> desde Ventas.
    </div>

    <form method="GET" class="card shadow-sm mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-end">
            <div class="mr-2 mb-2">
                <label class="small text-muted mb-0">Estado</label>
                <select name="status" class="form-control form-control-sm">
                    @foreach ($filters as $key => $label)
                        <option value="{{ $key }}" {{ $status === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mr-2 mb-2">
                <label class="small text-muted mb-0">Desde</label>
                <input type="date" name="from" class="form-control form-control-sm" value="{{ $datesApply ? $from->toDateString() : '' }}">
            </div>
            <div class="mr-2 mb-2">
                <label class="small text-muted mb-0">Hasta</label>
                <input type="date" name="to" class="form-control form-control-sm" value="{{ $datesApply ? $to->toDateString() : '' }}">
            </div>
            <button class="btn btn-sm btn-secondary mb-2"><i class="fas fa-filter mr-1"></i> Filtrar</button>
        </div>
    </form>

    @if ($byStatus->isNotEmpty())
        <div class="row">
            @foreach ($byStatus as $label => $info)
                <div class="col-6 col-md-3 mb-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body py-2">
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="h5 mb-0">{{ $info['count'] }}</div>
                            <div class="small">RD$ {{ number_format($info['total'], 2) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover mb-0 list-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>e-NCF</th>
                        <th>Cliente</th>
                        <th class="text-right">Total</th>
                        <th>Estado</th>
                        <th class="text-center">Intentos</th>
                        <th>Detalle</th>
                        @can('ecf.manage') <th></th> @endcan
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php
                            $color = ['pending' => 'warning', 'sent' => 'info', 'contingency' => 'secondary', 'accepted' => 'success', 'conditional' => 'success', 'rejected' => 'danger'][$r['status']] ?? 'light';
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $r['date']->format('d/m/Y h:i a') }}</td>
                            <td class="text-nowrap">
                                <div class="font-weight-bold">{{ $r['ncf'] }}</div>
                                <small class="text-muted">{{ $r['kind'] }}</small>
                            </td>
                            <td>
                                {{ $r['customer'] }}
                                @if ($r['document']) <small class="text-muted d-block">{{ $r['document'] }}</small> @endif
                            </td>
                            <td class="text-right">{{ number_format($r['total'], 2) }}</td>
                            <td>
                                <span class="badge badge-{{ $color }}">{{ $r['status_label'] }}</span>
                                @if ($r['waiting_hours'] !== null && $r['waiting_hours'] >= 1)
                                    <small class="d-block {{ $r['waiting_hours'] >= $summary['deadline_hours'] ? 'text-danger font-weight-bold' : 'text-muted' }}">hace {{ $r['waiting_hours'] }} h</small>
                                @endif
                            </td>
                            <td class="text-center">{{ $r['attempts'] }}</td>
                            <td class="small text-muted" style="max-width: 320px">{{ \Illuminate\Support\Str::limit($r['message'], 160) }}</td>
                            @can('ecf.manage')
                                <td class="text-right">
                                    <a href="{{ route('ecf.show', [$r['route_kind'], $r['model']->id]) }}" class="btn btn-sm btn-light" title="Ver"><i class="fas fa-eye"></i></a>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No hay facturas electrónicas con este filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

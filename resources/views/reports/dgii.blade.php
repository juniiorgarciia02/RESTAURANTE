@extends('adminlte::page')

@section('title', 'Reportes DGII')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">Reportes DGII</h1>
            <div class="text-muted">Formatos de envío de datos 606, 607 y 608</div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="form-row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="small text-muted mb-0">Período</label>
                    <select name="period" class="form-control" onchange="this.form.submit()">
                        @foreach ($periods as $value => $label)
                            <option value="{{ $value }}" {{ $period === $value ? 'selected' : '' }}>{{ $label }} ({{ $value }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5 mb-2">
                    <div class="btn-group btn-group-toggle w-100">
                        @foreach (['607' => '607 Ventas', '606' => '606 Compras', '608' => '608 Anulados'] as $code => $label)
                            <a href="{{ request()->fullUrlWithQuery(['type' => $code]) }}" class="btn {{ $type === $code ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-4 mb-2">
                    <input type="hidden" name="type" value="{{ $type }}">
                    <div class="custom-control custom-switch">
                        <input type="hidden" name="electronic" value="0">
                        <input type="checkbox" class="custom-control-input" id="electronic" name="electronic" value="1"
                            {{ $includeElectronic ? 'checked' : '' }} onchange="this.form.submit()">
                        <label class="custom-control-label" for="electronic">Incluir comprobantes electrónicos (e-CF)</label>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        @foreach ($report['totals'] as $label => $value)
            <div class="col-md mb-3">
                <div class="card stat-card border-left-primary shadow-sm h-100"><div class="card-body">
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-value" style="font-size:1.2rem">{{ is_float($value) ? 'RD$ ' . number_format($value, 2) : number_format($value) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center">
            <h6 class="text-uppercase text-muted mb-0">Formato {{ $type }} · {{ $period }}</h6>
            <div>
                @php($qs = ['period' => $period, 'electronic' => $includeElectronic ? 1 : 0])
                <a href="{{ route('reports.dgii.export', ['type' => $type, 'format' => 'txt'] + $qs) }}" class="btn btn-sm btn-success">
                    <i class="fas fa-file-alt mr-1"></i> Descargar TXT
                </a>
                <a href="{{ route('reports.dgii.export', ['type' => $type, 'format' => 'csv'] + $qs) }}" class="btn btn-sm btn-outline-success">
                    <i class="fas fa-file-excel mr-1"></i> Descargar CSV (Excel)
                </a>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 60vh">
                <table class="table table-sm table-hover mb-0 list-table" style="font-size:.8rem">
                    <thead>
                        <tr>
                            @foreach ($report['columns'] as $column)
                                <th class="text-nowrap">{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['rows'] as $row)
                            <tr>
                                @foreach ($row as $cell)
                                    <td class="text-nowrap">{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['columns']) }}" class="text-center text-muted py-4">No hay comprobantes en este período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white small text-muted">
            <i class="fas fa-info-circle mr-1"></i>
            Los montos y columnas siguen el formato de envío de la DGII. Antes de enviarlo, el contador debe validarlo con la
            herramienta vigente de la DGII (Oficina Virtual). Las compras sin NCF del suplidor no se incluyen en el 606.
            @if ($type === '607')
                Las facturas anuladas no aparecen aquí; se reportan en el 608.
            @endif
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

@extends('adminlte::page')

@section('title', 'Antigüedad de Saldos')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Antigüedad de saldos</h1>
            <div class="text-muted">{{ $type === 'payables' ? 'Lo que se le debe a suplidores' : 'Lo que deben los clientes' }}, por días de vencido · al {{ now()->format('d/m/Y') }}</div>
        </div>
        <div>
            <div class="btn-group mr-2 mb-2">
                <a href="{{ route('reports.aging', ['type' => 'receivables']) }}" class="btn btn-{{ $type === 'receivables' ? 'primary' : 'outline-primary' }}">Por cobrar</a>
                <a href="{{ route('reports.aging', ['type' => 'payables']) }}" class="btn btn-{{ $type === 'payables' ? 'primary' : 'outline-primary' }}">Por pagar</a>
            </div>
            <a href="{{ route('reports.aging', ['type' => $type, 'export' => 'csv']) }}" class="btn btn-outline-success mb-2"><i class="fas fa-file-excel mr-1"></i> Excel</a>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table class="table table-hover mb-0 list-table">
                <thead>
                    <tr>
                        <th>{{ $type === 'payables' ? 'Suplidor' : 'Cliente' }}</th>
                        <th class="text-center">Docs.</th>
                        @foreach ($buckets as $key => $label)
                            <th class="text-right {{ in_array($key, ['d60', 'd90', 'over'], true) ? 'text-danger' : '' }}">{{ $label }}</th>
                        @endforeach
                        <th class="text-right">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td>
                                <div class="font-weight-bold">{{ $r['party']->name ?? $r['party']->full_name }}</div>
                                <small class="text-muted">{{ $r['party']->document_number }}</small>
                            </td>
                            <td class="text-center">{{ $r['documents'] }}</td>
                            @foreach ($buckets as $key => $label)
                                <td class="text-right {{ $r[$key] > 0 && in_array($key, ['d60', 'd90', 'over'], true) ? 'text-danger font-weight-bold' : '' }}">{{ $r[$key] > 0 ? number_format($r[$key], 2) : '—' }}</td>
                            @endforeach
                            <td class="text-right font-weight-bold">{{ number_format($r['total'], 2) }}</td>
                            <td class="text-right text-nowrap">
                                @if ($type === 'receivables')
                                    @can('receivables.manage')
                                        <a href="{{ route('receivables.statement', $r['party']) }}" class="btn btn-sm btn-light" title="Estado de cuenta"><i class="fas fa-file-invoice"></i></a>
                                    @endcan
                                @else
                                    @can('payables.manage')
                                        <a href="{{ route('payables.show', $r['party']) }}" class="btn btn-sm btn-light" title="Ver"><i class="fas fa-eye"></i></a>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay saldos pendientes.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr class="font-weight-bold">
                            <td colspan="2">Totales</td>
                            @foreach ($buckets as $key => $label)
                                <td class="text-right">{{ number_format($totals[$key], 2) }}</td>
                            @endforeach
                            <td class="text-right">{{ number_format($totals['total'], 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

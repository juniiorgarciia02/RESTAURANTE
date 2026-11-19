@extends('adminlte::page')

@section('title', 'Libros para el Contador')

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Libros para el contador</h1>
            <div class="text-muted">Ventas, compras y gastos del mes en Excel, documento por documento.</div>
        </div>
        <form method="GET" class="form-inline">
            <select name="period" class="form-control mb-2" onchange="this.form.submit()">
                @foreach ($periods as $key => $label)
                    <option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="row">
        <div class="col-lg-5 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Descargar</h6></div>
                <div class="card-body">
                    <a href="{{ route('reports.books', ['period' => $period, 'book' => 'sales']) }}" class="btn btn-success btn-block mb-2">
                        <i class="fas fa-file-excel mr-1"></i> Libro de ventas ({{ number_format($salesCount) }} documentos)
                    </a>
                    <a href="{{ route('reports.books', ['period' => $period, 'book' => 'purchases']) }}" class="btn btn-success btn-block mb-2">
                        <i class="fas fa-file-excel mr-1"></i> Libro de compras y gastos ({{ number_format($purchasesCount) }} documentos)
                    </a>
                    <a href="{{ route('reports.inventory-close', ['period' => $period, 'export' => 'csv']) }}" class="btn btn-outline-success btn-block mb-2">
                        <i class="fas fa-file-excel mr-1"></i> Inventario al cierre del mes
                    </a>
                    <a href="{{ route('reports.dgii', ['period' => $period]) }}" class="btn btn-outline-primary btn-block">
                        <i class="fas fa-landmark mr-1"></i> Formatos 606 / 607 / 608
                    </a>
                    <div class="small text-muted mt-3">
                        Los archivos abren en Excel (separados por punto y coma). Las ventas anuladas aparecen con monto cero
                        y las notas de crédito en negativo.
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Resumen del mes</h6></div>
                <div class="card-body p-0">
                    <table class="table mb-0">
                        @foreach ($summary as $label => $value)
                            <tr><td>{{ $label }}</td><td class="text-right font-weight-bold">RD$ {{ number_format($value, 2) }}</td></tr>
                        @endforeach
                        <tr class="bg-light"><td>ITBIS estimado a pagar (cobrado − pagado)</td>
                            <td class="text-right font-weight-bold">RD$ {{ number_format($summary['ITBIS cobrado (neto)'] - $summary['ITBIS pagado en compras y gastos'], 2) }}</td></tr>
                    </table>
                    <div class="small text-muted p-2">Referencial. La declaración IT-1 e IR-17 la prepara el contador.</div>
                </div>
            </div>
        </div>
    </div>
</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

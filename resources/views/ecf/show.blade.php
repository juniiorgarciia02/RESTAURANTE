@extends('adminlte::page')

@section('title', 'e-CF ' . $document->ncf_number)

@section('content')

<div class="container-fluid list-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="page-title mb-0">e-CF {{ $document->ncf_number }} @include('sales._ecf-badge', ['status' => $document->ecf_status])</h1>
            <div class="text-muted">
                {{ $kind === 'sales' ? 'Factura ' . $document->invoice_number : 'Nota de crédito ' . $document->number }} ·
                {{ $document->created_at->format('d/m/Y h:i A') }} · RD$ {{ number_format((float) $document->total, 2) }}
            </div>
        </div>
        <div>
            <a href="{{ $kind === 'sales' ? route('sales.receipt', $document) : route('credit-notes.receipt', $document) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="fas fa-print mr-1"></i> Ticket
            </a>
            <a href="{{ route('ecf.index', ['kind' => $kind]) }}" class="btn btn-light">Volver</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="row">
        <div class="col-lg-7 mb-3">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Documento enviado al PSFE</h6></div>
                <div class="card-body">
                    @if ($error)
                        <div class="alert alert-danger mb-0">{{ $error }}</div>
                    @else
                        <pre class="mb-0" style="max-height: 65vh; font-size:.78rem">{{ json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5 mb-3">
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">TrackId</dt><dd class="col-7">{{ $document->ecf_track_id ?? '—' }}</dd>
                        <dt class="col-5">Cód. seguridad</dt><dd class="col-7">{{ $document->ecf_security_code ?? '—' }}</dd>
                        <dt class="col-5">Fecha firma</dt><dd class="col-7">{{ $document->ecf_signed_at?->format('d-m-Y H:i:s') ?? '—' }}</dd>
                        <dt class="col-5">Intentos</dt><dd class="col-7">{{ $document->ecf_attempts }}</dd>
                        <dt class="col-5">Último intento</dt><dd class="col-7">{{ $document->ecf_last_attempt_at?->format('d/m/Y h:i:s A') ?? '—' }}</dd>
                    </dl>
                    @if ($document->ecf_qr_url)
                        <hr>
                        <a href="{{ $document->ecf_qr_url }}" target="_blank" rel="noopener" class="small text-break">{{ $document->ecf_qr_url }}</a>
                    @endif
                    @unless (in_array($document->ecf_status, ['accepted', 'conditional'], true))
                        <form method="POST" action="{{ route('ecf.retry', [$kind, $document->id]) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-primary"><i class="fas fa-redo mr-1"></i> Reenviar ahora</button>
                        </form>
                    @endunless
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white"><h6 class="text-uppercase text-muted mb-0">Última respuesta</h6></div>
                <div class="card-body">
                    <pre class="mb-0" style="font-size:.78rem">{{ json_encode($document->ecf_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                </div>
            </div>
        </div>
    </div>

</div>

@stop

@section('css')
    @include('partials.list-page-styles')
@stop

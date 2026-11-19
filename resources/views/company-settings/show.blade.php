@extends('adminlte::page')

@section('title', 'Empresa')

@section('content')

<div class="container-fluid company-page">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="page-title mb-0">Datos de la Empresa</h1>
            <div class="text-muted">Información que aparece en tus recibos y comprobantes</div>
        </div>

        <a href="{{ route('company-settings.edit', $companySetting->id) }}" class="btn btn-primary">
            <i class="fas fa-pen mr-1"></i> Editar
        </a>
    </div>

    <div class="row">

        {{-- PERFIL --}}
        <div class="col-lg-4 mb-4">
            <div class="card shadow-sm h-100">
                <div class="card-body text-center">

                    @if ($companySetting->logo)
                        <img src="{{ asset('storage/' . $companySetting->logo) }}" class="company-logo mb-3">
                    @else
                        <div class="company-logo-placeholder mb-3">
                            <i class="fas fa-building"></i>
                        </div>
                    @endif

                    <h4 class="mb-0">{{ $companySetting->name }}</h4>

                    @if ($companySetting->commercial_name)
                        <div class="text-muted">{{ $companySetting->commercial_name }}</div>
                    @endif

                    @if ($companySetting->rnc)
                        <span class="badge badge-pill badge-light border mt-2 px-3 py-2">
                            RNC: {{ $companySetting->rnc }}
                        </span>
                    @endif

                    <div class="mt-2">
                        @if ($companySetting->ncf_enabled)
                            <span class="badge badge-pill badge-success px-3 py-2">
                                <i class="fas fa-receipt mr-1"></i> Vende con NCF
                            </span>
                        @else
                            <span class="badge badge-pill badge-secondary px-3 py-2">
                                <i class="fas fa-receipt mr-1"></i> Sin NCF
                            </span>
                        @endif
                    </div>

                    @if ($companySetting->facebook || $companySetting->instagram)
                        <div class="mt-3">
                            @if ($companySetting->facebook)
                                <a href="{{ $companySetting->facebook }}" target="_blank" rel="noopener"
                                    class="btn btn-sm btn-outline-primary rounded-circle mr-1">
                                    <i class="fab fa-facebook-f"></i>
                                </a>
                            @endif
                            @if ($companySetting->instagram)
                                <a href="{{ $companySetting->instagram }}" target="_blank" rel="noopener"
                                    class="btn btn-sm btn-outline-danger rounded-circle">
                                    <i class="fab fa-instagram"></i>
                                </a>
                            @endif
                        </div>
                    @endif

                </div>
            </div>
        </div>

        {{-- CONTACTO --}}
        <div class="col-lg-8 mb-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="text-uppercase text-muted mb-0">
                        <i class="fas fa-address-card mr-1"></i> Información de Contacto
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 info-item">
                            <i class="fas fa-phone text-primary"></i>
                            <div>
                                <div class="info-label">Teléfono</div>
                                <div class="info-value">{{ $companySetting->phone ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="col-md-6 info-item">
                            <i class="fas fa-envelope text-primary"></i>
                            <div>
                                <div class="info-label">Correo</div>
                                <div class="info-value">{{ $companySetting->email ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="col-md-6 info-item">
                            <i class="fas fa-globe text-primary"></i>
                            <div>
                                <div class="info-label">Sitio Web</div>
                                <div class="info-value">{{ $companySetting->website ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="col-md-6 info-item">
                            <i class="fas fa-coins text-primary"></i>
                            <div>
                                <div class="info-label">Moneda</div>
                                <div class="info-value">{{ $companySetting->currency ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="col-md-12 info-item">
                            <i class="fas fa-map-marker-alt text-primary"></i>
                            <div>
                                <div class="info-label">Dirección</div>
                                <div class="info-value">{{ $companySetting->address ?: '—' }}</div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <div class="card shadow-sm mt-4">
                <div class="card-header bg-white">
                    <h6 class="text-uppercase text-muted mb-0">
                        <i class="fas fa-receipt mr-1"></i> Pie de Ticket
                    </h6>
                </div>
                <div class="card-body">
                    @if ($companySetting->receipt_footer)
                        <div class="receipt-preview">{{ $companySetting->receipt_footer }}</div>
                    @else
                        <span class="text-muted">Sin pie de ticket configurado.</span>
                    @endif
                </div>
            </div>
        </div>

    </div>

</div>

@stop

@section('css')
    <style>
        .company-page .page-title {
            font-weight: 600;
            font-size: 1.6rem;
        }

        .company-page .card {
            border: none;
            border-radius: 0.6rem;
        }

        .company-logo {
            width: 110px;
            height: 110px;
            object-fit: cover;
            border-radius: 50%;
            border: 1px solid #edf0f3;
        }

        .company-logo-placeholder {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            background: #f1f3f6;
            color: #b7c0cc;
            font-size: 2.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: .75rem;
            margin-bottom: 1.25rem;
        }

        .info-item i {
            width: 20px;
            margin-top: .2rem;
        }

        .info-label {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .03em;
            color: #8892a0;
            font-weight: 600;
        }

        .info-value {
            color: #2c3440;
        }

        .receipt-preview {
            white-space: pre-line;
            color: #2c3440;
            font-family: 'Courier New', monospace;
            background: #f8f9fb;
            border-radius: .4rem;
            padding: .75rem 1rem;
        }
    </style>
@stop

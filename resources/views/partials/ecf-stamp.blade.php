{{-- Timbre del e-CF: QR, código de seguridad y fecha de firma. Espera $document (Sale o CreditNote). --}}
@if ($document->ecf_status)
    <hr>
    <div class="c">
        @if ($document->ecf_qr_url)
            @inject('ecfService', 'App\Services\Ecf\EcfService')
            @if ($pdf ?? false)
                <img src="data:image/svg+xml;base64,{{ base64_encode($ecfService->qrSvg($document->ecf_qr_url, 130)) }}" width="130" height="130" alt="QR">
            @else
                <div style="display:inline-block;width:150px;height:150px">{!! $ecfService->qrSvg($document->ecf_qr_url, 150) !!}</div>
            @endif
        @endif
        @if ($document->ecf_security_code)
            <div>Código de seguridad: <b>{{ $document->ecf_security_code }}</b></div>
        @endif
        @if ($document->ecf_signed_at)
            <div>Fecha de firma digital: {{ $document->ecf_signed_at->format('d-m-Y H:i:s') }}</div>
        @endif
        @if (in_array($document->ecf_status, ['pending', 'sent', 'contingency'], true))
            <div><b>Comprobante electrónico en proceso de envío a la DGII.</b></div>
            <div>Puede validarlo luego en dgii.gov.do</div>
        @elseif ($document->ecf_status === 'rejected')
            <div><b>e-CF RECHAZADO - comunicarse con el establecimiento</b></div>
        @endif
    </div>
@endif

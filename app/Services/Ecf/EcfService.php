<?php

namespace App\Services\Ecf;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\NcfSequence;
use App\Models\Sale;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Ciclo de vida de un e-CF:
 *
 *   pending ──send──> sent ──status──> accepted | conditional | rejected
 *      │                 (o directamente accepted/rejected)
 *      └─ sin conexión ─> contingency ──(reintento automático)──> ...
 *
 * Lo ejecuta el job ProcessEcfDocument después de cada venta y el comando
 * programado `ecf:process` (cada minuto) para reintentos y consultas.
 */
class EcfService
{
    public function __construct(private EcfPayloadBuilder $builder)
    {
    }

    public function provider(): EcfProvider
    {
        $settings = CompanySetting::current();

        return match ($settings->ecf_provider) {
            'http' => new HttpProvider((string) $settings->ecf_api_url, $settings->ecf_api_key),
            'dgii' => DgiiDirectProvider::fromSettings($settings),
            default => new SandboxProvider(),
        };
    }

    /**
     * Envía o consulta un documento según su estado actual.
     */
    public function process(Model $document, bool $wait = false): Model
    {
        if (!$this->isElectronic($document) || in_array($document->ecf_status, EcfResponse::FINAL_STATUSES, true)) {
            return $document;
        }

        // Un solo proceso a la vez por documento (job, ticket y comando programado)
        $lock = \Illuminate\Support\Facades\Cache::lock('ecf:' . class_basename($document) . ':' . $document->getKey(), 60);

        try {
            $acquired = $wait ? $lock->block(20) : $lock->get();
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $acquired = false;
        }

        if (!$acquired) {
            return $document->refresh();
        }

        try {
            $document->refresh();

            if (in_array($document->ecf_status, EcfResponse::FINAL_STATUSES, true)) {
                return $document;
            }

            return $this->send($document);
        } finally {
            $lock->release();
        }
    }

    private function send(Model $document): Model
    {
        $document->forceFill([
            'ecf_attempts' => (int) $document->ecf_attempts + 1,
            'ecf_last_attempt_at' => now(),
        ])->save();

        try {
            $payload = $this->builder->build($document);
            $provider = $this->provider();

            $response = $document->ecf_status === 'sent' && $document->ecf_track_id
                ? $provider->status($document->ecf_track_id, $payload)
                : $provider->send($payload);

            $this->apply($document, $response);
        } catch (EcfConnectionException $e) {
            $document->forceFill([
                'ecf_status' => 'contingency',
                'ecf_response' => ['error' => $e->getMessage(), 'at' => now()->toIso8601String()],
            ])->save();

            Log::warning('e-CF en contingencia', ['ncf' => $document->ncf_number, 'error' => $e->getMessage()]);
        } catch (\DomainException|\InvalidArgumentException $e) {
            // Error de configuración: queda pendiente con el motivo visible en el monitor
            $document->forceFill(['ecf_response' => ['error' => $e->getMessage()]])->save();
        }

        return $document;
    }

    private function apply(Model $document, EcfResponse $response): void
    {
        $document->forceFill([
            'ecf_status' => $response->status,
            'ecf_track_id' => $response->trackId ?? $document->ecf_track_id,
            'ecf_security_code' => $response->securityCode ?? $document->ecf_security_code,
            'ecf_signed_at' => $response->signedAt ?? $document->ecf_signed_at,
            'ecf_response' => array_filter(['message' => $response->message, 'raw' => $response->raw]),
        ]);

        if (in_array($response->status, ['accepted', 'conditional'], true)) {
            $document->ecf_qr_url = $response->qrUrl ?: $this->buildQrUrl($document);
        }

        $document->save();

        if ($response->status === 'rejected') {
            ActivityLog::record(
                'ecf.rejected',
                'La DGII rechazó el e-CF ' . $document->ncf_number . ': ' . ($response->message ?? 'sin detalle'),
                $document
            );
        }
    }

    /**
     * URL de consulta del timbre (código QR) en el portal de la DGII.
     * Facturas de consumo < RD$250,000 usan la consulta simplificada.
     */
    public function buildQrUrl(Model $document): string
    {
        $settings = CompanySetting::current();

        $sale = $document instanceof CreditNote ? $document->sale : $document;
        $consumo = $document->ncf_type === 'E32' && (float) $document->total < (float) config('pos.final_consumer_id_threshold');

        // Formato oficial (Informe Técnico e-CF, 18.2.3): consumo < 250 mil en fc.dgii.gov.do,
        // y la fecha de firma con el espacio como %20
        return \App\Services\Ecf\Dgii\RepresentacionImpresa::qrUrl([
            'RncEmisor' => preg_replace('/\D/', '', (string) $settings->rnc),
            'RncComprador' => $sale->customer_document_number,
            'ENCF' => $document->ncf_number,
            'FechaEmision' => $document->created_at->format('d-m-Y'),
            'MontoTotal' => number_format((float) $document->total, 2, '.', ''),
            'FechaFirma' => $document->ecf_signed_at?->format('d-m-Y H:i:s'),
            'CodigoSeguridad' => $document->ecf_security_code,
        ], $consumo, $settings->ecf_environment ?: 'test');
    }

    /**
     * Código QR en SVG, generado localmente (sin servicios externos).
     */
    public function qrSvg(string $url, int $size = 150): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));

        // Quitar la declaración XML para poder incrustarlo en el HTML
        return preg_replace('/^<\?xml.*?\?>\s*/', '', $writer->writeString($url));
    }

    public function isElectronic(Model $document): bool
    {
        return $document->ncf_type && NcfSequence::isElectronic($document->ncf_type);
    }

    /**
     * Documentos que el proceso programado debe atender.
     */
    /** Estados de un e-CF que todavía no tiene respuesta final de la DGII */
    public const UNSENT_STATUSES = ['pending', 'contingency', 'sent'];

    /**
     * @param  bool  $manual  true cuando alguien pulsa "Procesar pendientes ahora": se envía todo
     *                        lo que no tiene respuesta, aunque haya pasado el plazo de reintento
     *                        automático o esté esperando su próximo intento (p. ej. el colmado
     *                        estuvo días sin internet y el dueño llegó a un lugar con señal).
     */
    public function pendingDocuments(int $limit = 50, bool $manual = false): \Illuminate\Support\Collection
    {
        $maxAttempts = (int) config('pos.ecf_max_attempts');
        $retryHours = (int) config('pos.ecf_retry_hours');

        $query = fn ($model) => $model::query()
            ->whereIn('ecf_status', self::UNSENT_STATUSES)
            ->when(!$manual, fn ($q) => $q
                ->where('ecf_attempts', '<', $maxAttempts)
                // Ventana de reintento automático (pasado el plazo, se envía con el botón)
                ->where('created_at', '>=', now()->subHours($retryHours))
                ->where(fn ($q) => $q->whereNull('ecf_last_attempt_at')
                    ->orWhere('ecf_last_attempt_at', '<=', now()->subSeconds(50))))
            ->orderBy('ecf_last_attempt_at')
            ->orderBy('id')
            ->limit($limit * 4)
            ->get()
            // Espera creciente: los 3 primeros intentos cada minuto, luego 2, 4, 8, 16 y máximo 30 minutos
            ->filter(fn ($d) => $manual || !$d->ecf_last_attempt_at
                || $d->ecf_last_attempt_at->lte(now()->subMinutes(self::retryDelayMinutes((int) $d->ecf_attempts))->addSeconds(10)))
            ->take($limit);

        return $query(Sale::class)->concat($query(CreditNote::class));
    }

    /**
     * Facturas sin respuesta de la DGII con más de $minutes minutos (la venta recién hecha
     * se envía al terminar de cobrar: no es motivo de alarma).
     */
    public function unsentCount(int $minutes = 2): int
    {
        return collect([Sale::class, CreditNote::class])->sum(fn ($model) => $model::whereIn('ecf_status', self::UNSENT_STATUSES)
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->count());
    }

    /**
     * Resumen de lo que falta por llegar a la DGII (para la campana, la caja y el reporte).
     *
     * @return array{unsent: int, oldest: ?\Carbon\Carbon, overdue: int, rejected: int, deadline_hours: int}
     */
    public function unsentSummary(): array
    {
        $retryHours = (int) config('pos.ecf_retry_hours');
        $unsent = 0;
        $overdue = 0;
        $rejected = 0;
        $oldest = null;

        foreach ([Sale::class, CreditNote::class] as $model) {
            $pending = $model::whereIn('ecf_status', self::UNSENT_STATUSES);

            $unsent += (clone $pending)->count();
            $overdue += (clone $pending)->where('created_at', '<', now()->subHours($retryHours))->count();
            $rejected += $model::where('ecf_status', 'rejected')->count();

            $first = (clone $pending)->min('created_at');
            if ($first && (!$oldest || \Carbon\Carbon::parse($first)->lt($oldest))) {
                $oldest = \Carbon\Carbon::parse($first);
            }
        }

        return ['unsent' => $unsent, 'oldest' => $oldest, 'overdue' => $overdue, 'rejected' => $rejected, 'deadline_hours' => $retryHours];
    }

    public static function retryDelayMinutes(int $attempts): int
    {
        return (int) min(30, 2 ** max(0, $attempts - 3));
    }
}

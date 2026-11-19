<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Models\Sale;
use App\Services\AccountingService;
use App\Services\Ecf\EcfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reporte para la contable: qué facturas electrónicas llegaron a la DGII y cuáles no.
 *
 * Sirve para revisar DESPUÉS del envío. Las facturas emitidas no se retienen ni se
 * escogen: el sistema las envía todas. Si alguna salió con un error, se corrige con
 * una nota de crédito (E34).
 */
class EcfReportController extends Controller
{
    public const FILTERS = [
        'all' => 'Todas',
        'unsent' => 'Sin enviar / sin respuesta',
        'accepted' => 'Aceptadas',
        'rejected' => 'Rechazadas',
    ];

    public function index(Request $request, EcfService $service)
    {
        $status = array_key_exists($request->query('status'), self::FILTERS) ? $request->query('status') : 'all';

        // Lo pendiente y lo rechazado se muestra completo (sin importar la fecha), salvo que se filtre
        $datesApply = $status === 'all' || $status === 'accepted' || $request->filled('from') || $request->filled('to');
        $from = $this->date($request->query('from')) ?? now()->startOfMonth();
        $to = $this->date($request->query('to')) ?? now();

        $rows = $this->rows($status, $datesApply ? [$from->copy()->startOfDay(), $to->copy()->endOfDay()] : null);

        if ($request->query('export') === 'csv') {
            return response(AccountingService::toCsv(
                ['Fecha', 'Documento', 'e-NCF', 'Cliente', 'RNC/Cédula', 'Total', 'Estado', 'Intentos', 'Último intento', 'Horas sin respuesta', 'TrackId', 'Mensaje DGII'],
                $rows->map(fn ($r) => [
                    $r['date']->format('d/m/Y H:i'), $r['kind'], $r['ncf'], $r['customer'], $r['document'], $r['total'],
                    $r['status_label'], $r['attempts'], $r['last_attempt']?->format('d/m/Y H:i'), $r['waiting_hours'], $r['track_id'], $r['message'],
                ])
            ), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ecf_' . $status . '_' . now()->format('Ymd_His') . '.csv"',
            ]);
        }

        $summary = $service->unsentSummary();
        $byStatus = $rows->groupBy('status_label')->map(fn ($g) => ['count' => $g->count(), 'total' => round($g->sum('total'), 2)]);

        return view('accounting.ecf', [
            'rows' => $rows,
            'status' => $status,
            'filters' => self::FILTERS,
            'from' => $from,
            'to' => $to,
            'datesApply' => $datesApply,
            'summary' => $summary,
            'byStatus' => $byStatus,
        ]);
    }

    private function rows(string $status, ?array $range): Collection
    {
        $statuses = match ($status) {
            'unsent' => EcfService::UNSENT_STATUSES,
            'accepted' => ['accepted', 'conditional'],
            'rejected' => ['rejected'],
            default => array_keys(EcfController::STATUSES),
        };

        $query = fn ($model) => $model::query()
            ->whereIn('ecf_status', $statuses)
            ->when($range, fn ($q) => $q->whereBetween('created_at', $range))
            ->orderBy('created_at')
            ->limit(5000)
            ->get();

        $sales = $query(Sale::class)->map(fn (Sale $s) => $this->row($s, 'Venta', $s->customer_name, $s->customer_document_number));
        $notes = $query(CreditNote::class)->load('sale')->map(fn (CreditNote $n) => $this->row($n, 'Nota de crédito', $n->sale?->customer_name, $n->sale?->customer_document_number));

        return $sales->concat($notes)->sortBy(fn ($r) => $r['date']->timestamp)->values();
    }

    private function row($document, string $kind, ?string $customer, ?string $documentNumber): array
    {
        $response = (array) $document->ecf_response;
        $unsent = in_array($document->ecf_status, EcfService::UNSENT_STATUSES, true);

        return [
            'model' => $document,
            'route_kind' => $document instanceof Sale ? 'sales' : 'credit-notes',
            'date' => $document->created_at,
            'kind' => $kind,
            'ncf' => $document->ncf_number,
            'customer' => $customer ?: 'Consumidor final',
            'document' => $documentNumber,
            'total' => (float) $document->total,
            'status' => $document->ecf_status,
            'status_label' => EcfController::STATUSES[$document->ecf_status] ?? $document->ecf_status,
            'attempts' => (int) $document->ecf_attempts,
            'last_attempt' => $document->ecf_last_attempt_at,
            'waiting_hours' => $unsent ? (int) $document->created_at->diffInHours(now()) : null,
            'track_id' => $document->ecf_track_id,
            'message' => $response['message'] ?? $response['error'] ?? null,
        ];
    }

    private function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

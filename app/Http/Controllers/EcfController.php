<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Sale;
use App\Services\Ecf\EcfPayloadBuilder;
use App\Services\Ecf\EcfService;
use Illuminate\Http\Request;

/**
 * Monitor de facturación electrónica.
 */
class EcfController extends Controller
{
    public const STATUSES = [
        'pending' => 'Pendiente',
        'sent' => 'En proceso (DGII)',
        'contingency' => 'Contingencia',
        'accepted' => 'Aceptado',
        'conditional' => 'Aceptado condicional',
        'rejected' => 'Rechazado',
    ];

    public function index(Request $request)
    {
        $status = array_key_exists($request->query('status'), self::STATUSES) ? $request->query('status') : null;
        $kind = $request->query('kind') === 'credit-notes' ? 'credit-notes' : 'sales';

        $model = $kind === 'sales' ? Sale::class : CreditNote::class;

        $documents = $model::query()
            ->whereNotNull('ecf_status')
            ->when($status, fn ($q) => $q->where('ecf_status', $status))
            ->when($request->filled('search'), fn ($q) => $q->where('ncf_number', 'like', '%' . trim((string) $request->search) . '%'))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        // Documentos por estado (ventas + notas de crédito)
        $counts = [];

        foreach ([Sale::class, CreditNote::class] as $m) {
            $byStatus = $m::whereNotNull('ecf_status')->selectRaw('ecf_status, COUNT(*) as c')->groupBy('ecf_status')->pluck('c', 'ecf_status');

            foreach ($byStatus as $s => $n) {
                $counts[$s] = ($counts[$s] ?? 0) + $n;
            }
        }

        $settings = CompanySetting::current();

        return view('ecf.index', compact('documents', 'status', 'kind', 'counts', 'settings'));
    }

    public function show(string $kind, int $id, EcfPayloadBuilder $builder)
    {
        $document = $this->find($kind, $id);

        try {
            $payload = $builder->build($document);
            $error = null;
        } catch (\Throwable $e) {
            $payload = null;
            $error = $e->getMessage();
        }

        return view('ecf.show', compact('document', 'kind', 'payload', 'error'));
    }

    public function retry(string $kind, int $id, EcfService $service)
    {
        $document = $this->find($kind, $id);

        if ($document->ecf_status === 'rejected') {
            // Reenviar un rechazado solo tiene sentido tras corregir datos (p. ej. RNC del comprador)
            $document->forceFill(['ecf_status' => 'pending', 'ecf_attempts' => 0])->save();
        } else {
            $document->forceFill(['ecf_attempts' => 0, 'ecf_last_attempt_at' => null])->save();
        }

        $service->process($document, wait: true);

        ActivityLog::record('ecf.retry', 'Reenvió el e-CF ' . $document->ncf_number . ' (estado: ' . $document->ecf_status . ')', $document);

        return back()->with('success', $document->ncf_number . ': ' . (self::STATUSES[$document->ecf_status] ?? $document->ecf_status));
    }

    public function processAll(EcfService $service)
    {
        $processed = 0;
        $results = [];

        // Envío manual: incluye lo que pasó el plazo de reintento automático (días sin internet)
        foreach ($service->pendingDocuments(200, manual: true) as $document) {
            $service->process($document);
            $results[$document->ecf_status] = ($results[$document->ecf_status] ?? 0) + 1;
            $processed++;

            // Sin conexión: no tiene sentido esperar el tiempo de espera de cada factura
            if ($document->ecf_status === 'contingency') {
                break;
            }
        }

        if ($processed === 0) {
            return back()->with('success', 'No hay facturas pendientes de envío.');
        }

        ActivityLog::record('ecf.process_all', "Envió manualmente {$processed} e-CF pendiente(s)");

        $detail = collect($results)->map(fn ($n, $s) => $n . ' ' . mb_strtolower(self::STATUSES[$s] ?? $s))->implode(', ');
        $stillOffline = ($results['contingency'] ?? 0) + ($results['pending'] ?? 0);

        return back()->with($stillOffline ? 'error' : 'success', "Se procesaron {$processed} documento(s): {$detail}."
            . ($stillOffline ? ' Los que siguen en contingencia no pudieron conectarse con la DGII: verifique el internet y pulse de nuevo.' : ''));
    }

    private function find(string $kind, int $id)
    {
        return match ($kind) {
            'sales' => Sale::findOrFail($id),
            'credit-notes' => CreditNote::with('sale')->findOrFail($id),
            default => abort(404),
        };
    }
}

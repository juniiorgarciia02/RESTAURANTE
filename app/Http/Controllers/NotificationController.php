<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;

class NotificationController extends Controller
{
    public function data()
    {
        $user = auth()->user();
        $items = [];

        if ($user->can('products.manage') || $user->can('inventory.manage')) {
            $lowStock = Product::where('active', true)->whereColumn('stock', '<=', 'min_stock')->count();

            if ($lowStock > 0) {
                $items[] = [
                    'icon' => 'fas fa-box text-danger',
                    'text' => $lowStock === 1 ? '1 producto con stock bajo' : "{$lowStock} productos con stock bajo",
                    'url' => route('products.index', ['filter' => 'low']),
                ];
            }
        }

        if ($user->can('ncf-sequences.view')) {
            // Tipos sin rango, rangos que se agotan pronto (según consumo real) o por vencer
            foreach (NcfSequence::alerts() as $alert) {
                $items[] = [
                    'icon' => 'fas fa-receipt text-' . $alert['level'],
                    'text' => $alert['message'],
                    'url' => route('ncf-sequences.index'),
                ];
            }

            // e-CF que todavía no llegan a la DGII (p. ej. sin internet) y rechazados
            $ecf = app(\App\Services\Ecf\EcfService::class)->unsentSummary();
            $ecfUrl = $user->can('ecf.manage') ? route('ecf.index') : route('sales.index');

            if ($ecf['unsent'] > 0 && $ecf['oldest']->lt(now()->subMinutes(10))) {
                $hours = (int) $ecf['oldest']->diffInHours(now());
                $items[] = [
                    'icon' => 'fas fa-wifi ' . ($hours >= 24 ? 'text-danger' : 'text-warning'),
                    'text' => ($ecf['unsent'] === 1 ? '1 factura electrónica sin enviar' : "{$ecf['unsent']} facturas electrónicas sin enviar")
                        . ' a la DGII · la más vieja de hace ' . ($hours >= 1 ? "{$hours} h" : $ecf['oldest']->diffInMinutes(now()) . ' min'),
                    'url' => $user->can('reports.fiscal') ? route('reports.ecf', ['status' => 'unsent']) : $ecfUrl,
                ];
            }

            if ($ecf['overdue'] > 0) {
                $items[] = [
                    'icon' => 'fas fa-clock text-danger',
                    'text' => "{$ecf['overdue']} pasaron {$ecf['deadline_hours']} h sin enviarse: pulse \"Procesar pendientes ahora\" con internet",
                    'url' => $ecfUrl,
                ];
            }

            if ($ecf['rejected'] > 0) {
                $items[] = [
                    'icon' => 'fas fa-exclamation-circle text-danger',
                    'text' => "{$ecf['rejected']} e-CF rechazado(s) por la DGII: revisar",
                    'url' => $user->can('reports.fiscal') ? route('reports.ecf', ['status' => 'rejected']) : $ecfUrl,
                ];
            }
        }

        if ($user->can('purchases.manage')) {
            $overdue = Purchase::where('payment_status', '!=', 'paid')->whereDate('due_date', '<', today())->count();

            if ($overdue > 0) {
                $items[] = [
                    'icon' => 'fas fa-file-invoice-dollar text-danger',
                    'text' => "{$overdue} compra(s) vencida(s) por pagar",
                    'url' => route('purchases.index', ['payment_status' => 'pending']),
                ];
            }
        }

        $longSession = CashSession::where('opened_by', $user->id)
            ->where('status', 'open')
            ->where('opened_at', '<=', now()->subHours(12))
            ->exists();

        if ($longSession) {
            $items[] = [
                'icon' => 'fas fa-cash-register text-secondary',
                'text' => 'Su turno de caja lleva más de 12 horas abierto',
                'url' => route('cash-sessions.current'),
            ];
        }

        $total = count($items);

        return response()->json([
            'label' => $total,
            'label_color' => $total > 0 ? 'danger' : 'secondary',
            'icon_color' => $total > 0 ? 'danger' : null,
            'dropdown' => view('partials.notification-dropdown', ['items' => $items])->render(),
        ]);
    }
}

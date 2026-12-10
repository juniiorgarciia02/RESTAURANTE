<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\Order;
use App\Models\Product;
use App\Models\RestaurantReservation;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if (!$user->can('dashboard.view')) {
            if ($user->can('cash.operate')) {
                return redirect()->route('cash-sessions.current');
            }

            abort(403);
        }

        $today = Sale::where('status', 'completed')->whereDate('created_at', today());

        $todayStats = [
            'total' => (float) (clone $today)->sum('total'),
            'tax' => (float) (clone $today)->sum('tax'),
            'count' => (clone $today)->count(),
        ];
        $todayStats['average'] = $todayStats['count'] > 0 ? $todayStats['total'] / $todayStats['count'] : 0;

        // Margen bruto del día (venta sin ITBIS - costo)
        $todayMargin = SaleItem::whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereDate('created_at', today()))
            ->selectRaw('COALESCE(SUM(subtotal),0) as revenue, COALESCE(SUM(base_quantity * cost_price),0) as cost')
            ->first();

        $todayStats['profit'] = (float) $todayMargin->revenue - (float) $todayMargin->cost;
        $todayStats['margin'] = (float) $todayMargin->revenue > 0 ? $todayStats['profit'] / (float) $todayMargin->revenue * 100 : 0;

        $openSessions = CashSession::with(['cashRegister', 'user'])->where('status', 'open')->get();

        $lowStockProducts = Product::where('active', true)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->limit(10)
            ->get();

        $lowStockCount = Product::where('active', true)->whereColumn('stock', '<=', 'min_stock')->count();

        $byDay = Sale::where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as day, SUM(total) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $salesTrend = collect(range(6, 0))->map(function ($daysAgo) use ($byDay) {
            $date = now()->subDays($daysAgo);

            return [
                'label' => ucfirst($date->locale('es')->isoFormat('ddd D')),
                'total' => (float) ($byDay[$date->toDateString()] ?? 0),
            ];
        });

        $topProducts = SaleItem::whereHas('sale', fn ($q) => $q->where('status', 'completed')->where('created_at', '>=', now()->subDays(30)))
            ->select('product_id', 'description', DB::raw('SUM(base_quantity) as qty'), DB::raw('SUM(total) as revenue'), DB::raw('SUM(subtotal - base_quantity * cost_price) as profit'))
            ->groupBy('product_id', 'description')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();

        $waiterStats = Sale::where('status', 'completed')
            ->whereNotNull('waiter_id')
            ->whereDate('created_at', today())
            ->selectRaw('waiter_id, COUNT(*) as sales_count, SUM(total) as sales_total, SUM(service_charge) as tips')
            ->groupBy('waiter_id')
            ->with('waiter')
            ->orderByDesc('sales_total')
            ->get();

        $restaurantStats = [
            'open_orders' => Order::open()->count(),
            'delivery_orders' => Order::open()->where('type', 'delivery')->count(),
            'reservations_today' => RestaurantReservation::whereDate('reservation_at', today())
                ->whereIn('status', ['reserved', 'seated'])
                ->count(),
        ];

        return view('dashboard', compact(
            'todayStats', 'openSessions', 'lowStockProducts', 'lowStockCount', 'salesTrend',
            'topProducts', 'waiterStats', 'restaurantStats'
        ));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\KitchenTicket;
use App\Models\OrderItem;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KitchenController extends Controller
{
    public function index(Request $request)
    {
        $station = $request->string('station')->toString();
        $station = in_array($station, ['kitchen', 'bar'], true) ? $station : 'kitchen';

        $tickets = KitchenTicket::query()
            ->where('station', $station)
            ->whereNull('completed_at')
            ->with(['order.diningTable', 'order.diningTables', 'order.waiter', 'items.kitchenAlertAcknowledgedBy'])
            ->orderBy('created_at')
            ->get();

        return view('restaurant.kitchen.index', compact('station', 'tickets'));
    }

    public function itemStatus(Request $request, OrderItem $item, OrderService $orders)
    {
        $data = $request->validate(['status' => ['required', 'in:preparing,ready']]);
        abort_unless($item->station !== 'none', 404);
        $orders->setItemStatus($item, $data['status']);

        return back()->with('success', 'Estado actualizado.');
    }

    public function alertWaiter(Request $request, OrderItem $item, OrderService $orders)
    {
        $data = $request->validate([
            'alert_type' => ['required', Rule::in(array_keys(OrderItem::KITCHEN_ALERT_TYPES))],
            'alert_note' => ['nullable', 'string', 'max:255'],
        ]);
        abort_unless($item->station !== 'none' && $item->kitchen_ticket_id, 404);

        $orders->alertWaiter($item, $data['alert_type'], $data['alert_note'] ?? null, $request->user());

        return back()->with('success', 'El aviso se envió al mesero responsable.');
    }

    public function complete(KitchenTicket $ticket, OrderService $orders)
    {
        abort_unless(in_array($ticket->station, ['kitchen', 'bar'], true), 404);
        $orders->completeTicket($ticket);

        return back()->with('success', 'Comanda marcada como lista.');
    }
}

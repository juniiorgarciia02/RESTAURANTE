<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\RestaurantReservation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RestaurantReservationController extends Controller
{
    public function index(Request $request)
    {
        $date = $request->date('date') ?: now()->toDateString();

        $reservations = RestaurantReservation::with(['table.area', 'creator'])
            ->whereDate('reservation_at', $date)
            ->orderBy('reservation_at')
            ->get();

        $tables = DiningTable::with('area')
            ->where('active', true)
            ->orderBy('sort')
            ->get();

        return view('restaurant.reservations.index', compact('reservations', 'tables', 'date'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'reservation_at' => ['required', 'date', 'after_or_equal:now'],
            'guests' => ['required', 'integer', 'min:1', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        RestaurantReservation::create($data + [
            'created_by' => Auth::id(),
            'status' => 'reserved',
        ]);

        return back()->with('success', 'Reserva creada.');
    }

    public function updateStatus(Request $request, RestaurantReservation $reservation)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(RestaurantReservation::STATUSES))],
        ]);
        $reservation->update($data);

        return back()->with('success', 'Estado de reserva actualizado.');
    }

    public function destroy(RestaurantReservation $reservation)
    {
        $reservation->update(['status' => 'cancelled']);

        return back()->with('success', 'Reserva cancelada.');
    }
}

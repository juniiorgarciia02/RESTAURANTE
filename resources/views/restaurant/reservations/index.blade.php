@extends('adminlte::page')

@section('title', 'Reservaciones')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-0">Reservaciones</h1>
            <div class="text-muted">Agenda diaria de mesas</div>
        </div>
        <button class="btn btn-primary" data-toggle="modal" data-target="#reservationModal">
            <i class="fas fa-calendar-plus mr-1"></i> Nueva reserva
        </button>
    </div>

    @include('partials.flash')

    <form method="GET" class="card card-body mb-3 form-inline">
        <label class="mr-2" for="reservation-date">Fecha</label>
        <input type="date" id="reservation-date" name="date" value="{{ $date }}" class="form-control mr-2">
        <button class="btn btn-outline-primary">Consultar</button>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Hora</th>
                        <th>Cliente</th>
                        <th>Teléfono</th>
                        <th>Mesa</th>
                        <th>Personas</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reservations as $reservation)
                        <tr>
                            <td>{{ $reservation->reservation_at->format('H:i') }}</td>
                            <td><strong>{{ $reservation->customer_name }}</strong><div class="small text-muted">{{ $reservation->notes }}</div></td>
                            <td>{{ $reservation->customer_phone ?: '-' }}</td>
                            <td>{{ $reservation->table ? 'Mesa '.$reservation->table->name : 'Sin mesa' }}</td>
                            <td>{{ $reservation->guests }}</td>
                            <td>
                                <form method="POST" action="{{ route('restaurant.reservations.status', $reservation) }}" class="form-inline">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                                        @foreach (\App\Models\RestaurantReservation::STATUSES as $status => $label)
                                            <option value="{{ $status }}" {{ $reservation->status === $status ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </td>
                            <td class="text-right">
                                @if ($reservation->status !== 'cancelled')
                                    <form method="POST" action="{{ route('restaurant.reservations.destroy', $reservation) }}" class="d-inline"
                                        onsubmit="return confirm('¿Cancelar esta reserva?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Cancelar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No hay reservaciones para esta fecha.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="reservationModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('restaurant.reservations.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Nueva reservación</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Cliente</label>
                    <input name="customer_name" class="form-control" maxlength="255" required>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Teléfono</label>
                        <input name="customer_phone" class="form-control" maxlength="20">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Personas</label>
                        <input type="number" name="guests" class="form-control" value="2" min="1" max="255" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Fecha y hora</label>
                    <input type="datetime-local" name="reservation_at" class="form-control"
                        value="{{ \Illuminate\Support\Carbon::parse($date)->setTime(19, 0)->format('Y-m-d\\TH:i') }}" required>
                </div>
                <div class="form-group">
                    <label>Mesa</label>
                    <select name="dining_table_id" class="form-control">
                        <option value="">Asignar después</option>
                        @foreach ($tables as $table)
                            <option value="{{ $table->id }}">Mesa {{ $table->name }} - {{ $table->seats }} puestos</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Notas</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="255"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary">Guardar reserva</button>
            </div>
        </form>
    </div>
</div>
@stop

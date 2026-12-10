@extends('adminlte::page')

@section('title', 'Caja del restaurante')

@section('content')
<div class="container-fluid">
    <h1>Caja del restaurante</h1>
    <p class="text-muted">Turno abierto en {{ $session->cashRegister->name }}</p>
    @include('partials.flash')
    <div class="row">
        @forelse ($orders as $order)
            <div class="col-md-4">
                <a href="{{ route('restaurant.cashier.show', $order) }}" class="card shadow-sm text-dark">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $order->label }}</strong>
                            <span>{{ $order->number }}</span>
                        </div>
                        <div class="text-muted">Mesero: {{ $order->waiter->name }}</div>
                        <div class="mt-2"><strong>${{ number_format($order->pending_total, 2) }}</strong> pendiente</div>
                    </div>
                </a>
            </div>
        @empty
            <div class="col"><div class="alert alert-success">No hay cuentas abiertas.</div></div>
        @endforelse
    </div>
</div>
@stop

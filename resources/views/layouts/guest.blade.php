<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="{{ asset('vendor/fontawesome-free/css/all.min.css') }}">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @php
            $brandName = \App\Models\CompanySetting::first()?->name ?: config('app.name', 'Laravel');
        @endphp
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen flex">

            <!-- BRAND PANEL -->
            <div class="hidden lg:flex lg:w-5/12 xl:w-1/2 auth-brand-panel relative flex-col justify-between p-12 text-white">
                <div class="flex items-center gap-3">
                    <div class="auth-brand-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <span class="text-lg font-semibold tracking-wide">{{ $brandName }}</span>
                </div>

                <div class="max-w-md">
                    <h1 class="text-3xl xl:text-4xl font-bold leading-tight mb-4">
                        Gestiona tu supermercado en un solo lugar
                    </h1>
                    <p class="text-white text-opacity-80 leading-relaxed">
                        Punto de venta, inventario, compras, cajas y facturación electrónica,
                        todo desde un mismo sistema.
                    </p>
                </div>

                <div class="flex items-center gap-6 text-white text-opacity-70 text-sm">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-cash-register"></i> Punto de Venta
                    </div>
                    <div class="flex items-center gap-2">
                        <i class="fas fa-boxes"></i> Inventario
                    </div>
                    <div class="flex items-center gap-2">
                        <i class="fas fa-receipt"></i> NCF
                    </div>
                </div>
            </div>

            <!-- FORM PANEL -->
            <div class="w-full lg:w-7/12 xl:w-1/2 flex flex-col items-center justify-center px-6 py-12 bg-gray-50">

                <div class="lg:hidden mb-8 flex items-center gap-3">
                    <div class="auth-brand-icon auth-brand-icon-sm">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <span class="text-lg font-semibold text-gray-800">{{ $brandName }}</span>
                </div>

                <div class="w-full sm:max-w-md px-6 py-8 bg-white shadow-sm rounded-xl border border-gray-100">
                    {{ $slot }}
                </div>

                <p class="mt-6 text-xs text-gray-400">
                    &copy; {{ now()->year }} {{ $brandName }}. Todos los derechos reservados.
                </p>
                <p class="mt-1 text-xs text-gray-400">
                    {{ config('app.name') }} v{{ config('app.version') }}
                </p>
            </div>

        </div>

        <style>
            .auth-brand-panel {
                background: linear-gradient(155deg, #0b1f4d 0%, #163875 55%, #1f4fa8 100%);
                overflow: hidden;
            }

            .auth-brand-panel::before {
                content: '';
                position: absolute;
                inset: 0;
                background-image: radial-gradient(circle at 15% 15%, rgba(255,255,255,.08), transparent 40%),
                                   radial-gradient(circle at 85% 85%, rgba(255,255,255,.06), transparent 45%);
                pointer-events: none;
            }

            .auth-brand-icon {
                width: 42px;
                height: 42px;
                border-radius: .65rem;
                background: rgba(255,255,255,.15);
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.1rem;
            }

            .auth-brand-icon-sm {
                background: #eef2ff;
                color: #1f4fa8;
            }
        </style>
    </body>
</html>

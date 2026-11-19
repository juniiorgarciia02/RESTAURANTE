<x-guest-layout>

    <div class="mb-6 text-center">
        <h1 class="text-xl font-bold text-gray-800">Iniciar Sesión</h1>
        <p class="text-sm text-gray-500 mt-1">Ingresa tus credenciales para acceder al sistema</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Correo Electrónico')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="correo@ejemplo.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Contraseña')" />

            <x-text-input id="password" class="block w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" placeholder="••••••••" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="flex items-center justify-between mt-5">
            <label for="remember_me" class="inline-flex items-center cursor-pointer">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-blue-700 shadow-sm focus:ring-blue-600" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Recordarme') }}</span>
            </label>

            {{-- El enlace por correo solo funciona si hay un servidor de correo (SMTP) configurado --}}
            @if (Route::has('password.request') && !in_array(config('mail.default'), ['log', 'array'], true))
                <a class="text-sm text-blue-700 hover:text-blue-900 hover:underline rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-600" href="{{ route('password.request') }}">
                    {{ __('¿Olvidaste tu contraseña?') }}
                </a>
            @else
                <span class="text-sm text-gray-500">¿Olvidó su contraseña? Pídale al administrador que la restablezca.</span>
            @endif
        </div>

        <x-primary-button class="w-full mt-6 py-3">
            <i class="fas fa-sign-in-alt mr-2"></i> {{ __('Ingresar') }}
        </x-primary-button>
    </form>
</x-guest-layout>

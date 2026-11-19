@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'w-full rounded-lg border-gray-300 py-2.5 px-3.5 text-sm text-gray-800 shadow-sm transition focus:border-blue-600 focus:ring-blue-600 focus:ring-1']) }}>

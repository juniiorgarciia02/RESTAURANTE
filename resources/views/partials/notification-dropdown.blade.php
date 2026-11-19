@if (empty($items))
    <span class="dropdown-item dropdown-header">No hay notificaciones</span>
@else
    <span class="dropdown-item dropdown-header">{{ count($items) }} notificación(es)</span>
    <div class="dropdown-divider"></div>

    @foreach ($items as $item)
        <a href="{{ $item['url'] }}" class="dropdown-item">
            <i class="{{ $item['icon'] }} mr-2"></i> {{ $item['text'] }}
        </a>
        @if (!$loop->last)
            <div class="dropdown-divider"></div>
        @endif
    @endforeach
@endif

@php
    $ecfBadges = [
        'pending' => ['warning', 'e-CF pendiente'],
        'sent' => ['info', 'e-CF enviado'],
        'accepted' => ['success', 'e-CF aceptado'],
        'conditional' => ['success', 'e-CF aceptado condicional'],
        'rejected' => ['danger', 'e-CF rechazado'],
        'contingency' => ['secondary', 'e-CF contingencia'],
    ];
    [$ecfClass, $ecfLabel] = $ecfBadges[$status] ?? ['light', $status];
@endphp
<span class="badge badge-{{ $ecfClass }}">{{ $ecfLabel }}</span>

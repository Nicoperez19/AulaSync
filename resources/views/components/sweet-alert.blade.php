@props(['type' => 'success', 'title' => '', 'message' => ''])

@php
    $validationErrors = ($errors->any() && !request()->routeIs('data.index'))
        ? collect($errors->all())->map(fn ($e) => $e === 'auth.failed' ? 'El usuario o la contraseña ingresada son incorrectos.' : $e)->values()->all()
        : [];

    $flashPayload = [
        'success'     => session('success') ?? (session('status') === 'profile-updated' ? 'Los cambios del perfil se guardaron correctamente.' : null),
        'error'       => session('error'),
        'warning'     => session('warning'),
        'info'        => session('info'),
        'errors'      => $validationErrors,
        'errorsTitle' => request()->routeIs('login') ? '¡Error de Inicio de Sesión!' : '¡Error de Validación!',
    ];
@endphp

<div id="sweetalert-flash-data"
     class="hidden"
     data-login-url="{{ route('login') }}"
     data-flash='@json($flashPayload)'>
</div>

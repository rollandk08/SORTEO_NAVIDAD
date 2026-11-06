<x-invitation-entry
    step="Administración"
    heading="Acceso del organizador"
    description="Inicia sesión para gestionar el evento y preparar las invitaciones de tu clase."
>
    <form action="{{ route('login.store') }}" method="post" class="card grid gap-5">
        @csrf
        <div><label for="email">Correo electrónico</label><input id="email" name="email" type="email" autocomplete="username" value="{{ is_string(old('email')) ? old('email') : '' }}" required maxlength="254"></div>
        <div><label for="password">Contraseña</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn w-full">Entrar al panel</button>
        <a href="{{ route('join') }}" class="muted justify-self-center underline">Usar un código de invitación</a>
    </form>
</x-invitation-entry>

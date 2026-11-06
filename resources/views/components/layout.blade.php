@props(['title' => 'Christmas Secret Santa', 'lang' => 'en', 'invitationEntry' => false, 'night' => false])
<!doctype html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="A thoughtful Christmas gift exchange for our English class.">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · English Class</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class(['min-h-screen flex flex-col', 'christmas-night' => $night])>
    <a href="#main" class="sr-only focus:not-sr-only focus:p-4">{{ $lang === 'es' ? 'Saltar al contenido' : 'Skip to content' }}</a>
    @unless($invitationEntry)
    <header class="border-b border-pine/15">
        <div class="shell flex flex-wrap items-center justify-between gap-4 py-5">
            <a href="{{ route('home') }}" class="flex items-center gap-3" aria-label="Secret Santa home">
                <span class="grid size-11 place-items-center rounded-full bg-pine text-cream text-2xl" aria-hidden="true">✦</span>
                <span><strong class="block text-base">Secret Santa</strong><span class="text-xs tracking-widest uppercase text-stone-500">English Class</span></span>
            </a>
            <nav aria-label="{{ $lang === 'es' ? 'Navegación principal' : 'Main navigation' }}" class="flex flex-wrap items-center gap-4 text-sm font-semibold">
                @auth('web')
                    <a href="{{ route('admin.events.index') }}">{{ $lang === 'es' ? 'Mis eventos' : 'My events' }}</a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn-secondary">{{ $lang === 'es' ? 'Cerrar sesión' : 'Sign out' }}</button></form>
                @else
                    @auth('participant')
                        <a href="{{ route('secret.show') }}">Christmas Dice</a>
                        <form method="post" action="{{ route('leave') }}">@csrf<button class="btn-secondary">{{ $lang === 'es' ? 'Cerrar sesión' : 'Sign out' }}</button></form>
                    @else
                        <a href="{{ route('login') }}">{{ $lang === 'es' ? 'Acceso del organizador' : 'Teacher access' }}</a>
                        <a href="{{ route('join') }}" class="btn-secondary">{{ $lang === 'es' ? 'Usar invitación' : 'Enter your code' }} <span aria-hidden="true" class="ml-2">↗</span></a>
                    @endauth
                @endauth
            </nav>
        </div>
    </header>
    @endunless
    <main id="main" class="shell flex-1 py-10 sm:py-14">
        @if(session('status'))<div role="status" class="mb-6 rounded-xl border border-pine/20 bg-green-50 p-4">{{ session('status') }}</div>@endif
        @if($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-red-900">
                <p class="font-semibold">{{ $lang === 'es' ? 'Revisa la siguiente información' : 'Please check the following' }}</p>
                <ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{ $slot }}
    </main>
    @unless($invitationEntry)
        <footer class="border-t border-pine/15 py-6"><div class="shell flex flex-wrap justify-between gap-3 text-xs text-stone-500"><span>Christmas Secret Santa · English Class</span><span>{{ $lang === 'es' ? 'Un pequeño detalle alegra la Navidad. ✦' : 'A little kindness goes a long way. ✦' }}</span></div></footer>
    @endunless
</body>
</html>

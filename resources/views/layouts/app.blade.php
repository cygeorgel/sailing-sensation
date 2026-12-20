<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', config('app.name', 'Sailing Sensation'))</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="description" content="@yield('description', 'Sailing Sensation, an RM 1060 plywood/epoxy sailboat: plywood sailboats, sailings and maintenance notes.')">
    <link rel="canonical" href="@yield('canonical', url()->current())">

    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('title', config('app.name', 'Sailing Sensation'))">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    <meta property="og:site_name" content="{{ config('app.name', 'Sailing Sensation') }}">

    @vite('resources/css/app.css')
    @stack('head')
</head>
<body class="min-h-screen flex flex-col bg-white font-sans text-slate-800 antialiased">

    @php
        $navLinks = [
            ['label' => 'Plywood/Epoxy Sailboats & RM', 'href' => '/plywood-sailboats'],
            ['label' => 'Sailings', 'href' => '/sailings'],
        ];
    @endphp

    <header class="sticky top-0 z-30 border-b border-brand-900/10 bg-brand-950 text-white">
        <nav class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-8 gap-y-3 px-6 py-4">
            <a href="/" class="flex items-center gap-2 text-xl font-semibold tracking-wide text-white hover:text-accent-400">
                <img src="{{ asset('images/sailing-sensation-logo.png') }}" alt="Sailing Sensation logo" class="h-12 w-auto sm:h-16" />
                <span>Sailing Sensation</span>
            </a>

            <ul class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm font-medium">
                @foreach ($navLinks as $link)
                    @php $isActive = request()->is(ltrim($link['href'], '/').'*'); @endphp
                    <li>
                        <a href="{{ $link['href'] }}"
                           class="border-b-2 pb-1 transition-colors {{ $isActive
                                ? 'border-accent-400 text-white'
                                : 'border-transparent text-brand-200 hover:border-accent-400/60 hover:text-white' }}">
                            {{ $link['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-slate-50">
        <div class="mx-auto flex max-w-5xl flex-col gap-2 px-6 py-8 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
            <p>Sailing Sensation: RM 1060, home port Dun Laoghaire, Ireland.</p>
            <p>&copy; {{ date('Y') }} Sailing Sensation</p>
        </div>
    </footer>

</body>
</html>

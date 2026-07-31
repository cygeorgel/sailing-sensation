@extends('layouts.app')

@section('title', $sectionTitle . ': Sailing Sensation')
@section('description', $sectionBlurb)

@section('content')
    <section class="bg-brand-950 text-white">
        <div class="mx-auto max-w-5xl px-6 py-14">
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ $sectionTitle }}</h1>
            <p class="mt-3 max-w-2xl text-brand-200">{{ $sectionBlurb }}</p>
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-6 py-14">
        @if ($items->isEmpty())
            <p class="py-12 text-center text-slate-500">Nothing here yet.</p>
        @else
            <ul class="grid gap-6 sm:grid-cols-2">
                @foreach ($items as $item)
                    <li>
                        <a href="{{ route($section . '.show', ['slug' => $item['slug']]) }}"
                           class="group flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-6 transition-all hover:border-brand-300 hover:shadow-md">
                            @if (! empty($item['date']))
                                <time class="mb-2 block text-xs font-medium text-slate-400">{{ $item['date'] }}</time>
                            @endif

                            <h2 class="text-lg font-semibold leading-snug text-brand-950 group-hover:text-brand-700">
                                {{ $item['title'] ?? $item['slug'] }}
                            </h2>

                            @if (! empty($item['excerpt']))
                                <p class="mt-3 flex-1 text-sm leading-relaxed text-slate-600">{{ $item['excerpt'] }}</p>
                            @endif

                            <span class="mt-4 inline-flex items-center text-sm font-semibold text-brand-700 group-hover:text-accent-600">
                                Read
                                <svg class="ml-1.5 h-4 w-4 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                </svg>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection

@extends('layouts.app')

@section('title', 'Sailing Sensation: an RM 1060 plywood sailboat')
@section('description', 'Sailing Sensation, a 2013 RM 1060 plywood/epoxy sailboat based in Dun Laoghaire: plywood sailboats, sailings and maintenance notes.')

@section('content')
    <section class="bg-brand-950 text-white">
        <div class="mx-auto max-w-5xl px-6 py-16 sm:py-20">
            <p class="text-xs font-semibold uppercase tracking-widest text-accent-400">RM 1060 &middot; Dun Laoghaire</p>
            <h1 class="mt-3 text-4xl font-semibold tracking-tight sm:text-5xl">Sailing Sensation</h1>
            <p class="mt-4 max-w-2xl text-lg text-brand-200">
                Notes and logs from a plywood/epoxy sailboat, and everything I learn while sailing her.
            </p>
        </div>
    </section>

    @if ($page)
        <section class="mx-auto max-w-3xl px-6 py-14">
            <div class="prose prose-slate max-w-none prose-headings:text-brand-950 prose-a:text-brand-700 prose-a:no-underline prose-a:hover:text-accent-600 prose-a:hover:underline prose-img:rounded-xl prose-img:shadow-sm">
                {!! $page['content'] !!}
            </div>
        </section>
    @endif

    <section class="border-t border-slate-200 bg-slate-50">
        <div class="mx-auto max-w-5xl px-6 py-14">
            <h2 class="text-2xl font-semibold tracking-tight text-brand-950">Explore</h2>

            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($sections as $card)
                    <a href="{{ $card['url'] }}"
                       class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-6 transition-all hover:border-brand-300 hover:shadow-md">
                        <h3 class="text-lg font-semibold text-brand-950 group-hover:text-brand-700">
                            {{ $card['label'] }}
                        </h3>
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-slate-600">{{ $card['blurb'] }}</p>
                        <span class="mt-4 inline-flex items-center text-sm font-semibold text-brand-700 group-hover:text-accent-600">
                            Read more
                            <svg class="ml-1.5 h-4 w-4 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endsection

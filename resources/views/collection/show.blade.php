@extends('layouts.app')

@section('title', ($page['meta']['title'] ?? $slug) . ': ' . $sectionTitle)
@section('description', $page['meta']['excerpt'] ?? $sectionTitle . ' notes from Sailing Sensation, an RM 1060 plywood sailboat.')
@section('og_type', 'article')

@section('content')
    {{-- Legs of a trip carry `trip` / `tripTitle`, so they hang off their
         chapter page rather than the flat section index. --}}
    @php($tripSlug = $page['meta']['trip'] ?? null)
    @php($tripTitle = $page['meta']['tripTitle'] ?? null)

    <div class="border-b border-slate-200 bg-slate-50">
        <nav class="mx-auto flex max-w-3xl items-center gap-2 px-6 py-3 text-sm text-slate-500">
            <a href="{{ route($section . '.index') }}" class="font-medium text-brand-700 hover:text-accent-600">
                {{ $sectionTitle }}
            </a>
            <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
            </svg>
            @if ($tripSlug)
                <a href="{{ route($section . '.show', ['slug' => $tripSlug]) }}"
                   class="truncate font-medium text-brand-700 hover:text-accent-600">
                    {{ $tripTitle ?? $tripSlug }}
                </a>
                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
            @endif
            <span class="truncate text-slate-700">{{ $page['meta']['title'] ?? $slug }}</span>
        </nav>
    </div>

    <article class="mx-auto max-w-3xl px-6 py-12">
        <h1 class="text-3xl font-semibold tracking-tight text-brand-950 sm:text-4xl">
            {{ $page['meta']['title'] ?? $slug }}
        </h1>

        @if (! empty($page['meta']['date']))
            <time class="mt-3 block text-sm text-slate-500">{{ $page['meta']['date'] }}</time>
        @endif

        <div class="prose prose-slate mt-8 max-w-none prose-headings:text-brand-950 prose-a:text-brand-700 prose-a:no-underline prose-a:hover:text-accent-600 prose-a:hover:underline prose-img:rounded-xl prose-img:shadow-sm">
            {!! $page['content'] !!}
        </div>

        <div class="mt-12 border-t border-slate-200 pt-6">
            <a href="{{ $tripSlug ? route($section . '.show', ['slug' => $tripSlug]) : route($section . '.index') }}"
               class="inline-flex items-center text-sm font-semibold text-brand-700 hover:text-accent-600">
                <svg class="mr-1.5 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Back to {{ $tripSlug ? ($tripTitle ?? $tripSlug) : $sectionTitle }}
            </a>
        </div>
    </article>
@endsection

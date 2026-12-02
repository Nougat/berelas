<?php

use App\Data\InventoryItem;
use App\Services\GoogleSheetsInventoryItemService;
use Illuminate\Support\Collection;
use Livewire\Component;

new class extends Component {
    public bool $isLoading = false;
    public string $errorMessage = '';

    /*
    |------------------------------------------------------------------------
    | Mounting and Preparation
    |------------------------------------------------------------------------
    */
    /** @var Collection<int, InventoryItem> */
    public Collection $items;

    public function mount(GoogleSheetsInventoryItemService $sheetService): void
    {
        $this->items = collect();

        try {
            $this->items = array_first($sheetService->getItems('store.discounted'));
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }
};
?>

<div class="min-h-screen scroll-smooth bg-slate-100 font-sans text-slate-800">

    {{-- Header --}}
    <header
        class="relative overflow-hidden bg-linear-to-br from-slate-900 via-slate-800 to-slate-700 px-5 py-12 text-center text-white">
        <div class="absolute inset-0 opacity-10"
            style="background-image: radial-gradient(circle, white 1px, transparent 1px); background-size: 24px 24px;">
        </div>

        <div class="relative mx-auto max-w-5xl">
            <img src="{{ asset('images/logos/discounted.jpg') }}" alt="Berelas Logo"
                class="mx-auto mb-5 max-w-44 rounded-xl shadow-lg">

            <h1 class="text-3xl font-bold tracking-wide sm:text-4xl">
                Hardware Bestandsliste
            </h1>

            <p class="mt-3 text-sm text-slate-300 sm:text-base">
                Entdecke unsere aktuellen Hardware-Schnäppchen
            </p>
        </div>
    </header>

    {{-- Content --}}
    <main class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">

        @if ($errorMessage !== '')
            <div class="rounded-xl border border-red-200 bg-red-50 p-8 text-center text-red-700 shadow-sm">
                <p class="font-semibold">Die Artikelliste konnte nicht geladen werden.</p>
                <p class="mt-2 text-sm">{{ $errorMessage }}</p>
            </div>
        @else
            @forelse ($items->groupBy(fn ($item) => $item->brand ?: 'Ohne Marke')->sortKeys() as $brand => $group)
                @php
                    $brandId = 'brand-' . \Illuminate\Support\Str::slug($brand);
                @endphp

                <section id="{{ $brandId }}" class="mb-12 scroll-mt-6">

                    {{-- Brand heading --}}
                    <div class="mb-5 flex items-center gap-3 border-b border-slate-200 pb-4">
                        <div class="h-9 w-1.5 rounded-full bg-emerald-500"></div>

                        <h2 class="text-2xl font-bold tracking-wide text-slate-800">
                            {{ $brand }}
                        </h2>

                        <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-600">
                            {{ $group->count() }} Artikel
                        </span>
                    </div>

                    {{-- Product models --}}
                    @foreach ($group->groupBy('model')->sortKeys() as $model => $modelGroup)
                        <div class="mb-8">
                            <div class="flex flex-wrap gap-4">
                                @foreach ($modelGroup as $item)
                                    {{-- Article card --}}
                                    <article wire:key="item-{{ $loop->index }}"
                                        class="group flex min-w-0 flex-1 basis-full flex-col justify-between 
                                            rounded-2xl border border-slate-200 bg-white p-5 shadow-sm 
                                            transition duration-200 hover:-translate-y-1 hover:border-emerald-300 hover:shadow-lg 
                                            sm:basis-[calc(50%-0.5rem)] 
                                            lg:basis-[calc(33.333%-0.75rem)]">

                                        <div>
                                            <div class="flex justify-between gap-3 items-center">

                                                {{-- Article name --}}
                                                <h3 class="text-lg font-bold leading-snug text-slate-800">
                                                    {{ $item->displayName() }}
                                                </h3>

                                                {{-- Comment button --}}
                                                @if (filled($item->comment))
                                                    <div x-data="{ open: false }" @click.outside="open = false"
                                                        @keydown.escape.window="open = false"
                                                        class="relative flex justify-end">
                                                        <button type="button" @click.stop="open = !open"
                                                            class="flex h-9 w-9 items-center justify-center rounded-full transition"
                                                            :class="open
                                                                ?
                                                                'bg-emerald-100 text-emerald-700' :
                                                                'bg-slate-100 text-slate-500 hover:bg-emerald-100 hover:text-emerald-700'"
                                                            aria-label="Kommentar anzeigen" :aria-expanded="open">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5"
                                                                fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                                stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M8.228 9c.549-1.165 1.806-2 3.272-2 1.933 0 3.5 1.343 3.5 3 0 1.5-1.5 2.5-2.5 3.5-.5.5-.5 1-.5 1.5m.008 3h.008M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                            </svg>
                                                        </button>

                                                        {{-- Comment popup --}}
                                                        <div x-cloak x-show="open"
                                                            x-transition:enter="transition ease-out duration-200"
                                                            x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                                                            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                                            x-transition:leave="transition ease-in duration-150"
                                                            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                                            x-transition:leave-end="opacity-0 translate-y-1 scale-95"
                                                            class="absolute right-0 top-full z-30 mt-3 w-64 rounded-xl bg-slate-900 p-4 text-sm leading-relaxed text-white shadow-xl">
                                                            {{ $item->comment }}
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>

                                            {{-- Specifications --}}
                                            <div class="mt-4 flex flex-wrap gap-2">
                                                @foreach ([
                                                    'cpu' => ['color' => 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
                                                    'ram' => ['color' => 'bg-cyan-50 text-cyan-700 ring-cyan-200', 'suffix' => 'GB Ram'],
                                                    'storage' => ['color' => 'bg-amber-50 text-amber-700 ring-amber-200', 'suffix' => 'GB SSD'],
                                                    'gpu' => ['color' => 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-200'],
                                                    'specials' => ['color' => 'bg-indigo-50 text-indigo-700 ring-indigo-200'],
                                                    'condition' => ['color' => 'bg-rose-50 text-rose-700 ring-rose-200'],
                                                ] as $spec => $config)
                                                    @if ($item->$spec)
                                                        @foreach (explode(',', $item->$spec) as $value)
                                                            @if (trim($value) !== '')
                                                                <span
                                                                    class="rounded-lg px-2.5 py-1.5 text-xs font-semibold ring-1 {{ $config['color'] }}">
                                                                    {{ trim($value) }}{{ isset($config['suffix']) ? ' ' . $config['suffix'] : '' }}
                                                                </span>
                                                            @endif
                                                        @endforeach
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>

                                        <div class="mt-6 flex items-end justify-between border-t border-slate-100 pt-4">
                                            <span class="text-xs font-medium uppercase tracking-wider text-slate-400">
                                                Unser Preis
                                            </span>

                                            <div class="text-2xl font-extrabold tracking-tight text-emerald-600">
                                                {{ $item->retailPrice }},- €
                                            </div>
                                        </div>

                                    </article>
                                @endforeach

                            </div>

                        </div>
                    @endforeach

                </section>

            @empty

                <div class="rounded-2xl border border-slate-200 bg-white p-12 text-center shadow-sm">
                    <p class="text-lg font-semibold text-slate-700">
                        Aktuell sind keine Artikel verfügbar.
                    </p>
                    <p class="mt-2 text-sm text-slate-400">
                        Schau gerne später wieder vorbei!
                    </p>
                </div>
            @endforelse

        @endif

    </main>

    {{-- Floating brand navigation --}}
    @if ($items->isNotEmpty())

        <div class="fixed bottom-5 right-5 z-50">

            <details class="group">

                {{-- Toggle button --}}
                <summary
                    class="flex cursor-pointer list-none items-center gap-3 rounded-2xl bg-slate-900 px-5 py-4 text-white shadow-xl transition hover:bg-slate-800">

                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>

                    <span class="font-semibold">
                        Marken
                    </span>

                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition group-open:rotate-180"
                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
                    </svg>

                </summary>

                {{-- Navigation panel --}}
                <nav
                    class="absolute bottom-full right-0 mb-3 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">

                    <div class="border-b border-slate-100 bg-slate-50 px-4 py-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Inhaltsverzeichnis
                        </p>
                    </div>

                    <div class="max-h-80 overflow-y-auto p-2">

                        @foreach ($items->groupBy(fn($item) => $item->brand ?: 'Ohne Marke')->sortKeys() as $brand => $group)
                            <a href="#brand-{{ \Illuminate\Support\Str::slug($brand) }}"
                                onclick="
        event.preventDefault();

        document.getElementById('brand-{{ \Illuminate\Support\Str::slug($brand) }}')
            .scrollIntoView({ behavior: 'smooth', block: 'start' });

        this.closest('details').open = false;
    "
                                class="flex items-center justify-between rounded-xl px-3 py-3 text-sm font-medium text-slate-700 transition hover:bg-emerald-50 hover:text-emerald-700">

                                <span>{{ $brand }}</span>

                                <span class="rounded-full bg-slate-100 px-2 py-1 text-xs text-slate-500">
                                    {{ $group->count() }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </nav>
            </details>
        </div>
    @endif

    {{-- Footer --}}
    <footer class="border-t border-slate-200 bg-white px-5 py-6 text-center text-xs text-slate-400">
        © {{ date('Y') }} Berelas IT
    </footer>

</div>

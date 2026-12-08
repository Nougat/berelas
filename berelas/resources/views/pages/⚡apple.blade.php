<?php

use App\Data\InventoryItem;
use App\Services\GoogleSheetsInventoryItemService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
|------------------------------------------------------------------------
| Categorization and Ordering
|------------------------------------------------------------------------
*/
enum AppleCategory: string
{
    case MacBook = 'MacBook';
    case iMac = 'iMac';
    case OtherMacs = 'Sonstige Macs';
    case iPhone = 'iPhone';
    case iPad = 'iPad';
    case Accessories = 'Zubehör';

    public function searchTerm(): string
    {
        return match ($this) {
            self::MacBook => 'macbook',
            self::iMac => 'imac',
            self::OtherMacs => 'mac',
            self::iPhone => 'iphone',
            self::iPad => 'ipad',
            self::Accessories => '',
        };
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::MacBook => 0,
            self::iMac => 1,
            self::OtherMacs => 2,
            self::iPhone => 3,
            self::iPad => 4,
            self::Accessories => 5,
        };
    }
}

/*
|------------------------------------------------------------------------
| Main Component
|------------------------------------------------------------------------
*/
new #[Title('Apple Items')] class extends Component {

    public bool $isLoading = false;
    public string $errorMessage = '';

    private array $sources = [
        'wholesale.main',
        'wholesale.smartphones',
        'store.shop',
        'store.accessories',
        'store.discounted',
    ];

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
        $this->refreshItems($sheetService);
    }

    /**
     * Refreshes the list of items by fetching data from the Google Sheets inventory service.
     * @param GoogleSheetsInventoryItemService $sheetService The service used to fetch inventory items from Google Sheets.
     * @return void
     */
    public function refreshItems(GoogleSheetsInventoryItemService $sheetService): void 
    {
        $this->isLoading = true;

        try {
            $this->items = collect($this->sources)
                ->flatMap(function ($source) use ($sheetService) {return collect($sheetService->getItems($source))->flatten(1);})
                ->filter(fn (InventoryItem $item) => $item->hasItemData())
                ->filter(fn (InventoryItem $item) => strcasecmp(trim($item->brand ?? ''), 'Apple') === 0 || str_contains(strtolower($item->comment ?? ''), 'apple'));
            $this->errorMessage = '';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        } finally {
            $this->isLoading = false;
        }
    }

    /*
    |------------------------------------------------------------------------
    | Categorization
    |------------------------------------------------------------------------
    */
    private function categoryFor(InventoryItem $item): AppleCategory
    {
        $name = strtolower($item->model ?? '');

        foreach (AppleCategory::cases() as $category) {
            $searchTerm = $category->searchTerm();

            if ($searchTerm !== '' && str_contains($name, $searchTerm)) {
                return $category;
            }
        }

        return AppleCategory::Accessories;
    }
};
?>

<div
    x-data
    x-init="setInterval(() => $wire.refreshItems(), 600000)"
    class="min-h-screen scroll-smooth bg-slate-100 font-sans text-slate-800"
>

    {{-- Header --}}
    <header
        class="relative overflow-hidden bg-linear-to-br from-slate-900 via-slate-800 to-slate-700 px-5 py-12 text-center text-white">
        <div class="absolute inset-0 opacity-10"
            style="background-image: radial-gradient(circle, white 1px, transparent 1px); background-size: 24px 24px;">
        </div>

        <div class="relative mx-auto max-w-5xl">
            <img src="{{ asset('images/logos/apple.png') }}" alt="Berelas Logo"
                class="mx-auto mb-5 max-w-30 rounded-xl shadow-lg">

            <h1 class="text-3xl font-bold tracking-wide sm:text-4xl">
                Apple Bestandsliste
            </h1>

            <p class="mt-3 text-sm text-slate-300 sm:text-base">
                Entdecke unsere aktuellen Apple-Angebote und finde die perfekte Hardware für deine Bedürfnisse.
            </p>

            {{-- Refresh button --}}
            <button
                type="button"
                wire:click="refreshItems"
                wire:loading.attr="disabled"
                wire:target="refreshItems"
                class="mt-6 inline-flex items-center gap-2 rounded-xl
                    border border-white/20 bg-white/10 px-5 py-3
                    text-sm font-semibold text-white shadow-sm
                    backdrop-blur transition
                    hover:bg-white/20
                    disabled:cursor-wait disabled:opacity-60"
            >
                {{-- Refresh icon --}}
                <svg
                    wire:loading.remove
                    wire:target="refreshItems"
                    xmlns="http://www.w3.org/2000/svg"
                    class="h-5 w-5"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M4 4v5h5M20 20v-5h-5M5.5 9A7 7 0 0 1 17 5l3 4M18.5 15A7 7 0 0 1 7 19l-3-4"
                    />
                </svg>

                {{-- Loading icon --}}
                <svg
                    wire:loading
                    wire:target="refreshItems"
                    xmlns="http://www.w3.org/2000/svg"
                    class="h-5 w-5 animate-spin"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 3v3m6.36 1.64-2.12 2.12M21 12h-3m-1.64 6.36-2.12-2.12M12 21v-3m-6.36-1.64 2.12-2.12M3 12h3m1.64-6.36 2.12 2.12"
                    />
                </svg>

                <span wire:loading.remove wire:target="refreshItems">
                    Bestand aktualisieren
                </span>

                <span wire:loading wire:target="refreshItems">
                    Wird aktualisiert ...
                </span>
            </button>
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
            @forelse (
                $items
                    ->groupBy(fn ($item) => $this->categoryFor($item))
                    ->sortBy(fn ($group, $category) => AppleCategory::from($category)->sortOrder())
                as $category => $group
            )                
                @php
                    $categoryId = 'category-' . \Illuminate\Support\Str::slug($category);
                @endphp

                <section id="{{ $categoryId }}" class="mb-12 scroll-mt-6">

                    {{-- Brand heading --}}
                    <div class="mb-5 flex items-center gap-3 border-b border-slate-200 pb-4">
                        <div class="h-9 w-1.5 rounded-full bg-emerald-500"></div>

                        <h2 class="text-2xl font-bold tracking-wide text-slate-800">
                            {{ $category }}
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
                                    <article wire:key="apple-{{ Str::slug($category) }}-{{ Str::slug($model ?? 'unknown') }}-{{ $loop->index }}"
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

                                                {{-- Location and comment --}}
                                                <div class="flex shrink-0 items-center gap-2">

                                                    {{-- Location badge --}}
                                                    @if (filled($item->location))
                                                        <span
                                                            class="rounded-lg bg-slate-100 px-2.5 py-1.5
                                                                text-xs font-medium text-slate-500
                                                                ring-1 ring-slate-200"
                                                            title="Lagerort"
                                                        >
                                                            {{ $item->location }}
                                                        </span>
                                                    @endif

                                                    {{-- Comment button --}}
                                                    @if (filled($item->comment))
                                                        <div
                                                            x-data="{ open: false }"
                                                            @click.outside="open = false"
                                                            @keydown.escape.window="open = false"
                                                            class="relative flex justify-end"
                                                        >
                                                            <button
                                                                type="button"
                                                                @click.stop="open = !open"
                                                                class="flex h-9 w-9 items-center justify-center rounded-full transition"
                                                                :class="open
                                                                    ? 'bg-emerald-100 text-emerald-700'
                                                                    : 'bg-slate-100 text-slate-500 hover:bg-emerald-100 hover:text-emerald-700'"
                                                                aria-label="Kommentar anzeigen"
                                                                :aria-expanded="open"
                                                            >
                                                                <svg
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-5 w-5"
                                                                    fill="none"
                                                                    viewBox="0 0 24 24"
                                                                    stroke="currentColor"
                                                                    stroke-width="2"
                                                                >
                                                                    <path
                                                                        stroke-linecap="round"
                                                                        stroke-linejoin="round"
                                                                        d="M8.228 9c.549-1.165 1.806-2 3.272-2 1.933 0 3.5 1.343 3.5 3 0 1.5-1.5 2.5-2.5 3.5-.5.5-.5 1-.5 1.5m.008 3h.008M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                                                                    />
                                                                </svg>
                                                            </button>

                                                            {{-- Comment popup --}}
                                                            <div
                                                                x-cloak
                                                                x-show="open"
                                                                x-transition:enter="transition ease-out duration-200"
                                                                x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                                                                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                                                x-transition:leave="transition ease-in duration-150"
                                                                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                                                x-transition:leave-end="opacity-0 translate-y-1 scale-95"
                                                                class="absolute right-0 top-full z-30 mt-3 w-64 rounded-xl bg-slate-900 p-4 text-sm leading-relaxed text-white shadow-xl"
                                                            >
                                                                {{ $item->comment }}
                                                            </div>
                                                        </div>
                                                    @endif

                                                </div>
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
                        Kategorien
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

                        @foreach (
                            $items
                                ->groupBy(fn ($item) => $this->categoryFor($item))
                                ->sortBy(fn ($group, $category) => AppleCategory::from($category)->sortOrder())
                            as $category => $group
                        )                            
                        <a href="#category-{{ \Illuminate\Support\Str::slug($category) }}"
                                onclick="
        event.preventDefault();

        document.getElementById('category-{{ \Illuminate\Support\Str::slug($category) }}')
            .scrollIntoView({ behavior: 'smooth', block: 'start' });

        this.closest('details').open = false;
    "
                                class="flex items-center justify-between rounded-xl px-3 py-3 text-sm font-medium text-slate-700 transition hover:bg-emerald-50 hover:text-emerald-700">

                                <span>{{ $category }}</span>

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
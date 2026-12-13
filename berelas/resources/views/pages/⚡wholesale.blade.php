
<?php

use App\Data\InventoryItem;
use App\Services\GoogleSheetsInventoryItemService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
|--------------------------------------------------------------------------
| Main Component
|--------------------------------------------------------------------------
*/

new #[Title('Großhandel')] class extends Component {

    public bool $isLoading = false;
    public string $errorMessage = '';

    private array $sources = [
        'wholesale.main',
        'wholesale.tiny',
        'wholesale.smartphones',
    ];

    /** @var Collection<int, InventoryItem> */
    public Collection $items;

    /*
    |--------------------------------------------------------------------------
    | Mounting and Preparation
    |--------------------------------------------------------------------------
    */

    public function mount(GoogleSheetsInventoryItemService $sheetService): void
    {
        $this->items = collect();
        $this->refreshItems($sheetService);
    }

    /**
     * Refresh inventory items from Google Sheets.
     */
    public function refreshItems(GoogleSheetsInventoryItemService $sheetService): void 
    {
        $this->isLoading = true;
        try {
            $this->items = collect($this->sources)
                ->flatMap(fn ($source) =>
                    collect($sheetService->getItems($source))->flatten(1)
                )
                ->filter(fn (InventoryItem $item) => $item->hasItemData())
                ->filter(fn (InventoryItem $item) => $item->quantity > 0)
                ->filter(fn (InventoryItem $item) => $item->ram > 0 && $item->storage > 0)
                ->values();

            $this->errorMessage = '';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        } finally {
            $this->isLoading = false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Configuration Grouping
    |--------------------------------------------------------------------------
    */

    /**
     * Generate a unique key for an individual configuration.
     *
     * Identical configurations with the same retail price,
     * condition and additional features are grouped together.
     */
    private function configurationKey(InventoryItem $item): string
    {
        return md5(serialize([
            $item->cpu,
            $item->ram,
            $item->vram,
            $item->storage,
            $item->gpu,
            $item->keyboardLayout,
            $item->condition,
            $item->specials,
        ]));
    }

    /**
     * Group inventory items by manufacturer, model and configuration.
     *
     * @return Collection
     */
    #[Computed]
    public function groupedItems(): Collection
    {
        return $this->items

            // Manufacturer
            ->groupBy(fn (InventoryItem $item) =>
                filled($item->brand)
                    ? trim($item->brand)
                    : 'Weitere Hersteller'
            )
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)

            // Model
            ->map(function ($brandItems) {

                return $brandItems

                    ->groupBy(fn (InventoryItem $item) =>
                        filled($item->model)
                            ? trim($item->model)
                            : 'Weitere Geräte'
                    )
                    ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)

                    // Configuration
                    ->map(function ($modelItems) {

                        return $modelItems

                            ->groupBy(fn (InventoryItem $item) =>
                                $this->configurationKey($item)
                            )

                            ->map(function ($configuration) {

                                return [
                                    'item' => $configuration->first(),

                                    'quantity' => $configuration->sum(
                                        fn (InventoryItem $item) =>
                                            (int) ($item->quantity ?? 0)
                                    ),
                                    'comments' => $configuration
                                        ->pluck('comment')
                                        ->filter(fn ($comment) => filled($comment))
                                        ->map(fn ($comment) => trim($comment))
                                        ->unique()
                                        ->values(),
                                ];
                            });
                    });
            });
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
        class="relative overflow-hidden bg-linear-to-br from-slate-900 via-slate-800 to-slate-700 px-5 py-12 text-center text-white"
    >
        <div
            class="absolute inset-0 opacity-10"
            style="background-image: radial-gradient(circle, white 1px, transparent 1px); background-size: 24px 24px;"
        ></div>

        <div class="relative mx-auto max-w-5xl">

            <div class="mb-5 text-4xl font-black tracking-widest">
                BERELAS IT
            </div>

            <h1 class="text-3xl font-bold tracking-wide sm:text-4xl">
                Großhandel Bestandsliste
            </h1>

            <p class="mt-3 text-sm text-slate-300 sm:text-base">
                Unsere verfügbaren Geräte und Konfigurationen auf einen Blick.
            </p>

            {{-- Refresh button --}}
            <button
                type="button"
                wire:click="refreshItems"
                wire:loading.attr="disabled"
                wire:target="refreshItems"
                class="mt-6 inline-flex min-h-14 items-center gap-3 rounded-xl
                    border border-white/20 bg-white/10 px-6 py-3
                    text-base font-semibold text-white shadow-sm
                    backdrop-blur transition
                    hover:bg-white/20
                    disabled:cursor-wait disabled:opacity-60"
            >

                {{-- Refresh icon --}}
                <svg
                    wire:loading.remove
                    wire:target="refreshItems"
                    xmlns="http://www.w3.org/2000/svg"
                    class="h-6 w-6"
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
                    class="h-6 w-6 animate-spin"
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
    <main class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">

        {{-- Error message --}}
        @if ($errorMessage !== '')

            <div
                class="rounded-xl border border-red-200 bg-red-50 p-8 text-center text-red-700 shadow-sm"
            >
                <p class="font-semibold">
                    Die Artikelliste konnte nicht geladen werden.
                </p>

                <p class="mt-2 text-sm">
                    {{ $errorMessage }}
                </p>
            </div>

        @else

            @forelse ($this->groupedItems as $brand => $models)

                @php
                    $brandId = 'brand-' . Str::slug($brand);

                    $brandQuantity = $models
                        ->flatten(1)
                        ->sum('quantity');
                @endphp

                {{-- Manufacturer section --}}
                <section
                    id="{{ $brandId }}"
                    class="mb-12 scroll-mt-6"
                >

                    {{-- Manufacturer heading --}}
                    <div
                        class="mb-6 flex items-center gap-3 border-b border-slate-200 pb-4"
                    >

                        <div class="h-10 w-1.5 rounded-full bg-emerald-500"></div>

                        <h2 class="text-2xl font-bold tracking-wide text-slate-800 sm:text-3xl">
                            {{ $brand }}
                        </h2>

                        <span
                            class="rounded-full bg-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-600"
                        >
                            {{ $brandQuantity }} Geräte
                        </span>

                    </div>


                    {{-- Model cards --}}
                    <div class="grid grid-cols-1 gap-5">

                        @foreach ($models as $model => $configurations)

                            <article
                                wire:key="model-{{ Str::slug($brand) }}-{{ Str::slug($model) }}"
                                class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                            >

                                {{-- Model heading --}}
                                <div
                                    class="border-b border-slate-100 bg-slate-50 px-5 py-4"
                                >
                                    <div class="flex items-center justify-between gap-3">

                                        <h3 class="text-lg font-bold leading-snug text-slate-800 sm:text-xl">
                                            {{ $model }}
                                        </h3>

                                    </div>
                                </div>


                                {{-- Configurations --}}
                                <div class="divide-y divide-slate-100">

                                    @foreach ($configurations as $configuration)

                                        @php
                                            $item = $configuration['item'];
                                            $quantity = $configuration['quantity'];
                                        @endphp

                                        <div
                                            wire:key="configuration-{{ Str::slug($brand) }}-{{ Str::slug($model) }}-{{ $loop->index }}"
                                            class="flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between"
                                        >

                                            {{-- Specifications --}}
                                            <div class="min-w-0 flex-1">

                                                <div class="flex flex-wrap gap-2">

                                                    @foreach ([
                                                        'cpu' => [
                                                            'color' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                                                        ],
                                                        'ram' => [
                                                            'color' => 'bg-cyan-50 text-cyan-700 ring-cyan-200',
                                                            'suffix' => 'GB RAM',
                                                        ],
                                                        'storage' => [
                                                            'color' => 'bg-amber-50 text-amber-700 ring-amber-200',
                                                            'suffix' => 'GB SSD',
                                                        ],
                                                        'gpu' => [
                                                            'color' => 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-200',
                                                        ],
                                                        'vram' => [
                                                            'color' => 'bg-purple-50 text-purple-700 ring-purple-200',
                                                            'suffix' => 'GB VRAM',
                                                        ],
                                                        'keyboardLayout' => [
                                                            'color' => 'bg-sky-50 text-sky-700 ring-sky-200',
                                                        ],
                                                        'specials' => [
                                                            'color' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
                                                        ],
                                                        'condition' => [
                                                            'color' => 'bg-rose-50 text-rose-700 ring-rose-200',
                                                        ],
                                                    ] as $spec => $config)

                                                        @if ($item->$spec)

                                                            @foreach (explode(',', (string) $item->$spec) as $value)

                                                                @if (trim($value) !== '')

                                                                    <span
                                                                        class="rounded-lg px-3 py-2 text-sm font-semibold ring-1 {{ $config['color'] }}"
                                                                    >
                                                                        {{ trim($value) }}{{ isset($config['suffix']) ? ' ' . $config['suffix'] : '' }}
                                                                    </span>

                                                                @endif

                                                            @endforeach

                                                        @endif

                                                    @endforeach

                                                </div>

                                                {{-- Comments --}}
                                                @if ($configuration['comments']->isNotEmpty())

                                                    <div class="mt-3 flex flex-col gap-2">

                                                        @foreach ($configuration['comments'] as $comment)

                                                            <div class="flex items-start gap-2 rounded-lg
                                                                bg-amber-50 px-3 py-2
                                                                text-sm font-medium text-amber-800
                                                                ring-1 ring-amber-200">

                                                                <svg
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                    class="mt-0.5 h-4 w-4 shrink-0"
                                                                    fill="none"
                                                                    viewBox="0 0 24 24"
                                                                    stroke="currentColor"
                                                                    stroke-width="2"
                                                                >
                                                                    <path
                                                                        stroke-linecap="round"
                                                                        stroke-linejoin="round"
                                                                        d="M8 10h8m-8 4h5m-9 5 3.5-3.5H18a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v14Z"
                                                                    />
                                                                </svg>

                                                                <span class="min-w-0">
                                                                    {{ $comment }}
                                                                </span>

                                                            </div>

                                                        @endforeach

                                                    </div>

                                                @endif

                                            </div>


                                            {{-- Location, Quantity and Retail Price --}}
                                            <div class="flex shrink-0 flex-wrap items-center justify-between gap-3
                                                border-t border-slate-100 pt-3
                                                sm:justify-end sm:border-t-0 sm:pt-0">

                                                {{-- Location --}}
                                                @if (filled($item->location))
                                                    <span
                                                        class="rounded-lg bg-slate-100 px-3 py-2
                                                            text-sm font-semibold text-slate-600
                                                            ring-1 ring-slate-200"
                                                    >
                                                        {{ $item->location }}
                                                    </span>
                                                @endif

                                                {{-- Quantity --}}
                                                <span
                                                    class="rounded-xl bg-emerald-50 px-4 py-2.5
                                                        text-sm font-bold text-emerald-700
                                                        ring-1 ring-emerald-200"
                                                >
                                                    {{ $quantity }} Stück
                                                </span>

                                                {{-- Retail Price --}}
                                                @if (
                                                    $item->retailPrice !== null
                                                    && $item->retailPrice !== ''
                                                    && (float) $item->retailPrice > 0
                                                )
                                                    <div class="text-xl font-extrabold tracking-tight text-slate-800">
                                                        {{ number_format((float) $item->retailPrice, 0, ',', '.') }},- €
                                                    </div>
                                                @endif

                                            </div>

                                        </div>

                                    @endforeach

                                </div>

                            </article>

                        @endforeach

                    </div>

                </section>

            @empty

                {{-- Empty state --}}
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-12 text-center shadow-sm"
                >
                    <p class="text-xl font-semibold text-slate-700">
                        Aktuell sind keine Artikel verfügbar.
                    </p>

                    <p class="mt-2 text-sm text-slate-400">
                        Schau gerne später wieder vorbei!
                    </p>
                </div>

            @endforelse

        @endif

    </main>


    {{-- Floating manufacturer navigation --}}
    @if ($this->groupedItems->isNotEmpty())

        <div class="fixed bottom-5 right-5 z-50">

            <details class="group">

                {{-- Toggle button --}}
                <summary
                    class="flex min-h-14 cursor-pointer list-none items-center gap-3 rounded-2xl bg-slate-900 px-6 py-4 text-white shadow-xl transition hover:bg-slate-800"
                >

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-6 w-6"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M4 6h16M4 12h16M4 18h16"
                        />
                    </svg>

                    <span class="font-semibold">
                        Hersteller
                    </span>

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-4 w-4 transition group-open:rotate-180"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="m19 9-7 7-7-7"
                        />
                    </svg>

                </summary>


                {{-- Navigation panel --}}
                <nav
                    class="absolute bottom-full right-0 mb-3 w-72 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
                >

                    <div class="border-b border-slate-100 bg-slate-50 px-5 py-4">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Inhaltsverzeichnis
                        </p>
                    </div>

                    <div class="max-h-96 overflow-y-auto p-2">

                        @foreach ($this->groupedItems as $brand => $models)

                            @php
                                $brandId = 'brand-' . Str::slug($brand);

                                $brandQuantity = $models
                                    ->flatten(1)
                                    ->sum('quantity');
                            @endphp

                            <a
                                href="#{{ $brandId }}"
                                onclick="
                                    event.preventDefault();

                                    document.getElementById('{{ $brandId }}')
                                        .scrollIntoView({
                                            behavior: 'smooth',
                                            block: 'start'
                                        });

                                    this.closest('details').open = false;
                                "
                                class="flex min-h-14 items-center justify-between rounded-xl px-4 py-3 text-base font-medium text-slate-700 transition hover:bg-emerald-50 hover:text-emerald-700"
                            >

                                <span>
                                    {{ $brand }}
                                </span>

                                <span
                                    class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-500"
                                >
                                    {{ $brandQuantity }}
                                </span>

                            </a>

                        @endforeach

                    </div>

                </nav>

            </details>

        </div>

    @endif


    {{-- Footer --}}
    <footer
        class="border-t border-slate-200 bg-white px-5 py-6 text-center text-xs text-slate-400"
    >
        © {{ date('Y') }} Berelas IT
    </footer>

</div>

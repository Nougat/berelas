<?php

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;

use Illuminate\Support\Collection;

use App\Services\GoogleSheetsInventoryItemService;

use App\Data\InventoryItem;
use App\Data\SourcedInventoryItem;

use App\InventoryItemFilter\InventoryItemFilter;
use App\InventoryItemFilter\SearchQueryParser;
use App\InventoryItemFilter\CpuFilter;
use App\InventoryItemFilter\DisplayNameFilter;
use App\InventoryItemFilter\GpuFilter;
use App\InventoryItemFilter\HasGpuFilter;
use App\InventoryItemFilter\HasKleinanzeigenFilter;
use App\InventoryItemFilter\HasRetailPriceFilter;
use App\InventoryItemFilter\KeyboardLayoutFilter;
use App\InventoryItemFilter\RetailPriceFilter;
use App\InventoryItemFilter\RamFilter;
use App\InventoryItemFilter\LocationFilter;
use App\InventoryItemFilter\SourceFilter;
use App\InventoryItemFilter\SpecialsFilter;
use App\InventoryItemFilter\StorageFilter;

new class extends Component {
    public string $errorMessage = '';
    public bool $isLoading = false;

    /*
    |------------------------------------------------------------------------
    | Mounting and Preparation
    |------------------------------------------------------------------------
    */

    /** @var Collection<int, SourcedInventoryItem> */
    public Collection $sourcedInventoryItems;

    
    public array $sources = [
        'wholesale',
        'store',        
    ];

    public function mount(GoogleSheetsInventoryItemService $inventoryService): void
    {
        try {
            $this->sourcedInventoryItems = collect();

            foreach ($this->sources as $source) {
                $tabs = $inventoryService->getItems($source);

                foreach ($tabs as $tabName => $items) {
                    $this->sourcedInventoryItems = $this->sourcedInventoryItems->concat(
                        $items
                            ->filter(fn(InventoryItem $item) => $item->hasItemData())
                            ->map(fn(InventoryItem $item) => SourcedInventoryItem::from($item, "{$source}.{$tabName}"))
                    );    
                }
            }
            
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }

        $this->sourceFilters = $this->sourcedInventoryItems
            ->pluck('source')
            ->unique()
            ->values()
            ->all();
    }

    /*
    |------------------------------------------------------------------------
    | Item selection
    |------------------------------------------------------------------------
    */

    public array $selectedItemsKeys = [];

    #[Computed]
    public function selectedItems(): Collection
    {
        $selectedKeys = collect($this->selectedItemsKeys)->filter()->keys()->map(fn($key) => (int) $key);
        return $this->sourcedInventoryItems->only($selectedKeys);
    }

    public function toggleSelectItem(int $itemKey): void
    {
        if (isset($this->selectedItemsKeys[$itemKey])) {
            unset($this->selectedItemsKeys[$itemKey]);
        } else {
            $this->selectedItemsKeys[$itemKey] = true;
        }
    }

    public function deselectAll(): void
    {
        $this->selectedItemsKeys = [];
    }

    /*
    |------------------------------------------------------------------------
    | Search Bar and Filter
    |------------------------------------------------------------------------
    */

    public string $searchInput = '';
    public array $sourceFilters = [];

    public array $checkboxFilters = [
        'hasKleinanzeigen' => false,
        'hasGpu' => false,
        'hasRetailPrice' => false,
    ];

    #[Computed]
    public function filterValues(): array
    {
        $parsed = app(SearchQueryParser::class)->parse($this->searchInput);
        return array_merge($this->checkboxFilters, $parsed, ['sources' => $this->sourceFilters],);
    }

    #[Computed]
    public function filteredItems(): Collection
    {
        /** @var list<InventoryItemFilter> $filters */
        $filters = [app(SourceFilter::class), app(RamFilter::class), app(StorageFilter::class), app(RetailPriceFilter::class), app(HasRetailPriceFilter::class), app(HasKleinanzeigenFilter::class), app(HasGpuFilter::class), app(GpuFilter::class), app(KeyboardLayoutFilter::class), app(SpecialsFilter::class), app(CpuFilter::class), app(DisplayNameFilter::class), app(LocationFilter::class)];
        $filteredItems = $this->sourcedInventoryItems;

        foreach ($filters as $filter) {
            if ($filter->isActive($this->filterValues)) {
                $filteredItems = $filter->apply($filteredItems, $this->filterValues);
            }
        }
        return $filteredItems;
    }

    /*
    |------------------------------------------------------------------------
    | Item Grouping
    |------------------------------------------------------------------------
    */

    #[Computed]
    public function groupedItems(): Collection
    {
        $items = $this->filteredItems();

        // Ursprüngliche Position jedes Artikels festhalten.
        // Dadurch erkennen wir auch dann Lücken, wenn Einträge herausgefiltert wurden.
        $originalPositions = $this->sourcedInventoryItems->values()->mapWithKeys(
            fn($item, $position) => [
                spl_object_id($item) => $position,
            ],
        );

        $groups = [];
        $currentGroup = null;

        $previousItem = null;
        $previousPosition = null;

        foreach ($items as $key => $item) {
            $position = $originalPositions[spl_object_id($item)] ?? null;

            $canJoin = $currentGroup !== null && $previousItem !== null && $position !== null && $previousPosition !== null && $position === $previousPosition + 1 && $currentGroup->first()->matchesProduct($item) && $this->areAdjacentShelves($previousItem->location, $item->location);

            if ($canJoin) {
                // Artikel zur bestehenden Gruppe hinzufügen.
                $currentGroup->put($key, $item);
            } else {
                // Vorherige Gruppe abschließen.
                if ($currentGroup !== null) {
                    $groups[] = $currentGroup;
                }

                // Jeder Artikel startet zunächst eine eigene Gruppe.
                $currentGroup = collect([$key => $item]);
            }

            $previousItem = $item;
            $previousPosition = $position;
        }

        // Letzte Gruppe ebenfalls übernehmen.
        if ($currentGroup !== null) {
            $groups[] = $currentGroup;
        }

        // Die internen Gruppen für die Darstellung aufbereiten.
        return collect($groups)
            ->map(function (Collection $groupItems) {
                $firstItem = $groupItems->first();

                return [
                    'items' => $groupItems,
                    'item' => $firstItem,
                    'shelves' => $groupItems->pluck('location')->filter(fn($location) => $location !== null && $location !== '')->values(),

                    // Nur der erste Eintrag enthält eine gültige Menge.
                    'quantity' => $firstItem->quantity,

                    'grouped' => $groupItems->count() > 1,
                ];
            })
            ->values();
    }

    /**
     * Prüft, ob zwei Fachnummern unmittelbar aufeinanderfolgen.
     *
     * Unterstützt beispielsweise:
     * 519A -> 519B
     * 519  -> 520
     * A12  -> A13
     * 12B  -> 12C
     */
    private function areAdjacentShelves(?string $a, ?string $b): bool
    {
        if (!$a || !$b) {
            return false;
        }

        $pattern = '/^([a-z]*)(\d+)([a-z]?)$/i';

        if (!preg_match($pattern, $a, $matchA) || !preg_match($pattern, $b, $matchB)) {
            return false;
        }

        $prefixA = strtolower($matchA[1]);
        $prefixB = strtolower($matchB[1]);

        $numberA = (int) $matchA[2];
        $numberB = (int) $matchB[2];

        $suffixA = strtolower($matchA[3]);
        $suffixB = strtolower($matchB[3]);

        // Gleicher Fachbereich, nächste Nummer.
        if ($prefixA === $prefixB && $suffixA === $suffixB && $numberB === $numberA + 1) {
            return true;
        }

        // Gleiches Basisfach, nächster Buchstabe.
        if ($prefixA === $prefixB && $numberA === $numberB && $suffixA !== '' && $suffixB !== '' && strlen($suffixA) === 1 && strlen($suffixB) === 1 && ord($suffixB) === ord($suffixA) + 1) {
            return true;
        }

        return false;
    }

    public function toggleSelectGroup(array $itemKeys): void
    {
        $allSelected = collect($itemKeys)->every(fn($key) => isset($this->selectedItemsKeys[$key]));

        foreach ($itemKeys as $key) {
            if ($allSelected) {
                unset($this->selectedItemsKeys[$key]);
            } else {
                $this->selectedItemsKeys[$key] = true;
            }
        }
    }

    /*
    |------------------------------------------------------------------------
    | Sign Gallery
    |------------------------------------------------------------------------
    */

    public bool $showSignGallery = false;

    public function openSignGallery(): void
    {
        if ($this->selectedItems()->isNotEmpty()) {
            $this->showSignGallery = true;
        }
    }

    #[Computed]
    public function signData(): array
    {
        return $this->selectedItems()
            ->map(
                fn(InventoryItem $item, int $key) => [
                    'id' => $key,
                    'manufacturer' => $item->brand ?? '',
                    'device' => $item->displayName(),
                    'title' => 'Ausstattung wie folgt',
                    'lines' => collect([$item->cpu, $item->ram ? "{$item->ram} GB Ram" : null, $item->storage ? "{$item->storage} GB SSD" : null, $item->gpu, $item->specials, $item->condition])
                        ->filter()
                        ->implode("\n"),
                    'prefix' => 'nur',
                    'price' => $item->retailPrice ? "{$item->retailPrice}€" : '',
                ],
            )
            ->values()
            ->all();
    }

    #[On('sign-gallery-empty')]
    public function closeSignGallery(): void
    {
        $this->showSignGallery = false;
    }

    /*
    |------------------------------------------------------------------------
    | Helper Methods
    |------------------------------------------------------------------------
    */

    #[Computed]
    public function itemCount(): int
    {
        return $this->filteredItems()->count();
    }
};
?>

<div class="min-h-screen bg-gray-100 flex items-center justify-center p-6">

    {{-- Container --}}
    <div class="max-w-5xl w-full bg-white shadow-lg rounded-xl p-6">

        {{-- Error --}}
        @if ($errorMessage)
            <div class="text-2xl text-red-500">{{ $errorMessage }}</div>
        @endif

        {{-- Header --}}
        <div>
            <h1 class="text-3xl font-bold text-gray-900 mb-2">Großhandel</h1>
            <p class="text-gray-700 mb-4">
                Total items: {{ $this->sourcedInventoryItems->count() }} |
                Filtered items: {{ $this->itemCount }}
            </p>
        </div>

        {{-- Search input and some simple checkbox filters --}}
        <div class="mb-6">

            <input type="text" placeholder="Search..." wire:model.live.debounce.300ms="searchInput"
                class="w-full border border-gray-300 rounded-lg py-2 px-4 focus:outline-none focus:ring-2 focus:ring-blue-500">

            <div class="w-full flex gap-2 flex-wrap mt-2 ml-2 text-sm text-gray-700">

                <label>
                    <input type="checkbox" wire:model.live="checkboxFilters.hasKleinanzeigen">
                    Show only items listed on Kleinanzeigen
                </label>

                <label>
                    <input type="checkbox" wire:model.live="checkboxFilters.hasGpu">
                    Show only items with GPU
                </label>

                <label>
                    <input type="checkbox" wire:model.live="checkboxFilters.hasRetailPrice">
                    Show only items with retail price
                </label>

            </div>
        </div>

        {{-- Source Filter --}}
        <div class="flex flex-wrap gap-2 mt-3 text-sm text-gray-700">
            <span class="font-semibold mr-2">Sources:</span>

            @foreach ($this->sourcedInventoryItems->pluck('source')->unique() as $source)
                <label wire:key="source-filter-{{ $loop->index }}"
                    class="flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 cursor-pointer hover:bg-gray-50">

                    <input type="checkbox"
                        wire:model.live="sourceFilters"
                        value="{{ $source }}"
                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">

                    {{ $source }}
                </label>
            @endforeach
        </div>

        {{-- Items --}}
        <div class="divide-y-2 divide-gray-300">
            @foreach ($this->groupedItems as $group)
                @php
                    $item = $group['item'];
                    $groupKeys = $group['items']->keys()->all();

                    $isSelected = collect($groupKeys)->every(fn($key) => isset($selectedItemsKeys[$key]));
                @endphp

                <div wire:key="item-group-{{ implode('-', $groupKeys) }}"
                    wire:click="toggleSelectGroup(@js($groupKeys))" @class([
                        'group px-4 py-3 transition-colors duration-200',
                        'bg-amber-200 hover:bg-amber-300' => $isSelected,
                        'odd:bg-gray-100 even:bg-gray-200 hover:bg-amber-100' => !$isSelected,
                    ])>

                    <div class="flex items-center gap-4">

                        {{-- Shelves --}}
                        @if ($group['shelves']->isNotEmpty())
                            <div class="shrink-0 flex flex-col items-start gap-1">
                                @foreach ($group['shelves'] as $shelf)
                                    <span
                                        class="min-w-16 rounded-md bg-indigo-600 px-2 py-1
                         text-center text-xs font-bold text-white shadow-sm">
                                        {{ $shelf }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        {{-- Item --}}
                        <div class="min-w-0 flex-1">

                            <div class="flex items-center gap-2">

                                {{-- Display Name --}}
                                <span class="truncate font-bold text-gray-900">
                                    {{ $item->displayName() }}
                                </span>

                                {{-- Quantity --}}
                                @if ($group['quantity'] !== null)
                                    <span
                                        class="shrink-0 rounded-md bg-gray-600 px-2 py-1
                 text-xs font-bold text-white shadow-sm">
                                        x{{ $group['quantity'] }}
                                    </span>
                                @endif

                                @if ($group['grouped'])
                                    <span
                                        class="shrink-0 rounded-md bg-indigo-100 px-2 py-1
                 text-xs font-bold text-indigo-800">
                                        {{ $group['items']->count() }} Fächer
                                    </span>
                                @endif

                                {{-- Comment --}}
                                @if ($item->comment)
                                    @foreach (explode(',', $item->comment) as $comment)
                                        <span
                                            class="rounded-md border-l-4 border-amber-500 bg-white px-3 py-1 text-xs font-bold text-gray-800 shadow-sm ">
                                            {{ $comment }}
                                        </span>
                                    @endforeach
                                @endif

                            </div>

                            {{-- Specs --}}
                            <div class="mt-1 flex flex-wrap gap-1.5 text-xs">

                                @if ($item->cpu)
                                    <span class="rounded bg-blue-600 px-2 py-1 font-medium text-white">
                                        {{ $item->cpu }}
                                    </span>
                                @endif

                                @if ($item->ram)
                                    <span class="rounded bg-emerald-600 px-2 py-1 font-medium text-white">
                                        {{ $item->ram }} GB RAM
                                    </span>
                                @endif

                                @if ($item->storage)
                                    <span class="rounded bg-violet-600 px-2 py-1 font-medium text-white">
                                        {{ $item->storage }} GB SSD
                                    </span>
                                @endif

                                @if ($item->gpu)
                                    <span class="rounded bg-red-600 px-2 py-1 font-medium text-white">
                                        {{ $item->gpu }}
                                    </span>
                                @endif

                                @if ($item->specials)
                                    @foreach (explode(',', $item->specials) as $special)
                                        <span class="rounded bg-pink-600 px-2 py-1 font-medium text-white">
                                            {{ $special }}
                                        </span>
                                    @endforeach
                                @endif

                                @if ($item->keyboardLayout)
                                    <span class="rounded bg-cyan-600 px-2 py-1 font-medium text-white">
                                        {{ $item->keyboardLayout }}
                                    </span>
                                @endif

                                @if ($item->condition)
                                    @foreach (explode(',', $item->condition) as $condition)
                                        <span class="rounded bg-gray-600 px-2 py-1 font-medium text-white">
                                            {{ $condition }}
                                        </span>
                                    @endforeach
                                @endif

                                @if ($item->kleinanzeigenId)
                                    {{-- Kleinanzeigen ID --}}
                                    <a href="https://www.kleinanzeigen.de/s-anzeige/{{ $item->kleinanzeigenId }}"
                                        wire:click.stop target="_blank" rel="noopener noreferrer"
                                        class="shrink-0 rounded-md bg-yellow-600 px-2 py-1
                                        text-xs font-bold text-white shadow-sm
                                        transition hover:bg-yellow-700"
                                        title="Kleinanzeigen-Anzeige öffnen">
                                        {{ $item->kleinanzeigenId }}
                                        @if ($item->retailPrice)
                                            | {{ $item->retailPrice }}€
                                        @endif
                                    </a>
                                @endif

                                @if ($item->retailPrice && !$item->kleinanzeigenId)
                                    <span
                                        class="shrink-0 rounded-md bg-yellow-600 px-2 py-1
                                       text-xs font-bold text-white shadow-sm
                                       transition hover:bg-yellow-700">
                                        {{ $item->retailPrice }}€
                                    </span>
                                @endif

                            </div>
                        </div>


                    </div>
                </div>
            @endforeach
        </div>

        {{-- Floating action menu --}}
        @if ($this->selectedItems->isNotEmpty())
            <div x-data="{ open: false }" x-on:keydown.escape.window="open = false"
                class="fixed bottom-6 right-6 z-50 w-72">
                {{-- Expandable actions --}}
                <div x-cloak x-show="open" x-transition:enter="transition ease-out duration-250"
                    x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 scale-95"
                    class="mb-3 overflow-hidden rounded-xl border
                   border-gray-700 bg-gray-900 p-2
                   text-white shadow-2xl">
                    @php
                        $actions = [
                            ['icon' => '🏷️', 'label' => 'Label erstellen'],
                            ['icon' => '🖨️', 'label' => 'A6-Schilder erstellen', 'action' => 'openSignGallery'],
                            ['icon' => '📋', 'label' => 'Kleinanzeigen-Liste'],
                            ['icon' => '📊', 'label' => 'Excel-Export'],
                        ];
                    @endphp

                    @foreach ($actions as $action)
                        <button type="button" wire:key="selection-action-{{ $loop->index }}"
                            @isset($action['action']) wire:click="{{ $action['action'] }}" @endisset
                            x-on:click="open = false"
                            class="flex w-full items-center gap-3
                           rounded-lg px-3 py-3 text-left
                           transition hover:bg-gray-700
                           focus:outline-none focus:ring-2
                           focus:ring-blue-500">
                            <span class="text-xl">{{ $action['icon'] }}</span>
                            <span class="font-medium">{{ $action['label'] }}</span>
                            <span class="ml-auto text-gray-500">›</span>
                        </button>
                    @endforeach
                </div>

                {{-- Main toggle button --}}
                <button type="button" x-on:click="open = !open"
                    class="flex w-full items-center gap-3
                   rounded-xl bg-blue-600 px-4 py-3
                   text-left text-white shadow-xl
                   transition hover:bg-blue-700
                   focus:outline-none focus:ring-2
                   focus:ring-blue-400 focus:ring-offset-2"
                    :aria-expanded="open">
                    <span
                        class="flex h-10 w-10 items-center
                         justify-center rounded-lg bg-blue-500">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 transition-transform duration-200"
                            :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </span>

                    <span class="flex-1">
                        <span class="block font-semibold">
                            {{ $this->selectedItems->count() }}
                            Artikel ausgewählt
                        </span>
                        <span class="block text-xs text-blue-100">
                            Aktionen {{ 'anzeigen' }}
                        </span>
                    </span>
                </button>

                {{-- Deselect all --}}
                <button type="button" wire:click="deselectAll" x-on:click="open = false"
                    class="mt-2 w-full rounded-lg border
                   border-gray-300 bg-white px-3 py-2
                   text-sm text-gray-600 shadow-sm
                   transition hover:bg-gray-100">
                    Auswahl aufheben
                </button>
            </div>
        @endif

        @if ($showSignGallery)
            <livewire:sign-gallery :signs="$this->signData" />
        @endif

    </div>
</div>
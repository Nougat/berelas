<?php

use App\Data\InventoryItem;
use App\Services\GoogleSheetsInventoryItemService;
use Illuminate\Support\Collection;
use Livewire\Component;

new class extends Component
{
    
    public bool $isLoading = false;
    public string $errorMessage = "";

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

<div class="min-h-screen bg-[#f0f2f5] font-sans text-gray-700">
    
    <header class="bg-[#1a2a3a] px-5 py-10 text-center text-white">
        <img src="{{ asset('images/logos/discounted.jpg') }}" alt="Berelas Logo" class="mx-auto mb-2.5 max-w-45 rounded-lg">
        <h1 class="text-2xl font-light uppercase tracking-[2px]">Hardware Bestandsliste</h1>
    </header>

    <div class="mx-auto -mt-6 mb-12 max-w-5xl overflow-hidden rounded-xl bg-white shadow-xl">
        @if ($errorMessage !== '')
            <p class="p-10 text-center text-red-600">Fehler: {{ $errorMessage }}</p>
        @else
            <table class="w-full border-collapse">
                <thead>
                    <tr class="border-b-2 border-gray-200 bg-gray-50 text-left text-xs uppercase text-[#888]">
                        <th class="px-5 py-4 font-semibold">Code</th>
                        <th class="px-5 py-4 font-semibold">Bezeichnung</th>
                        <th class="px-5 py-4 text-right font-semibold">Preis</th>
                    </tr>
                </thead>

                @foreach ($items->groupBy('model') as $category => $group)
                    <tbody wire:key="category-{{ $loop->index }}">
                        @if ($category !== '')
                            <tr>
                                <td colspan="3" class="bg-[#2c3e50] p-5 text-center text-lg font-bold uppercase tracking-[2px] text-white">
                                    {{ $category }}
                                </td>
                            </tr>
                        @endif

                        @foreach ($group as $item)
                            <tr wire:key="item-{{ $loop->index }}" class="w-full border-b border-gray-200 odd:bg-white even:bg-gray-50 hover:bg-slate-100">
                                <td class="px-5 py-4.5 text-[1.05rem]">
                                    {{ $item->displayName() }}
                                    <div class="mt-1 flex flex-wrap gap-1.5 text-xs">
                                    @foreach (['cpu' => 'bg-green-400', 'ram' => 'bg-cyan-400', 'storage' => 'bg-amber-400'] as $spec => $color)
                                        @if ($item->$spec)
                                            <span class="rounded {{ $color }} px-2 py-1 font-medium text-white">
                                                {{ $item->$spec }}
                                            </span>
                                        @endif
                                    @endforeach
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4.5 text-right text-lg font-bold text-[#27ae60]">
                                    {{ $item->retailPrice }},- €
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        @endif
    </div>
</div>
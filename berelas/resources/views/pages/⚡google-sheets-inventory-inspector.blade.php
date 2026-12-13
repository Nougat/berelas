
<?php

use App\Services\GoogleSheetsInventoryItemService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Google Sheets Inspector')] class extends Component {

    public string $source = 'wholesale.main';

    public array $sourceOptions = [];
    public array $inspection = [];
    public array $serviceResults = [];

    public bool $isLoading = false;
    public string $errorMessage = '';
    public bool $hasResults = false;

    /*
    |--------------------------------------------------------------------------
    | Initialization
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        foreach (config('sheets', []) as $sheetName => $sheet) {
            // Allow selecting the entire sheet
            $this->sourceOptions[$sheetName] = $sheetName;

            // Add all configured tabs
            foreach (array_keys($sheet['tabs'] ?? []) as $tabName) {
                $key = "{$sheetName}.{$tabName}";
                $this->sourceOptions[$key] = $key;
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Inspection
    |--------------------------------------------------------------------------
    */

    public function inspect(GoogleSheetsInventoryItemService $service): void
    {
        $this->isLoading = true;
        $this->errorMessage = '';
        $this->inspection = [];
        $this->serviceResults = [];
        $this->hasResults = false;
        
        try {
            // Resolve source configuration
            $parts = explode('.', $this->source, 2);

            $sheetName = $parts[0];
            $tabName = $parts[1] ?? null;

            $config = config("sheets.{$sheetName}");

            if (!$config) {
                throw new \InvalidArgumentException(
                    "Unbekannte Datenquelle: {$sheetName}"
                );
            }

            if (
                $tabName !== null
                && !isset($config['tabs'][$tabName])
            ) {
                throw new \InvalidArgumentException(
                    "Unbekannter Tab: {$tabName}"
                );
            }

            $tabs = $tabName
                ? [$tabName => $config['tabs'][$tabName]]
                : $config['tabs'];

            /*
             * Individual processing steps
             */
            foreach ($tabs as $name => $tab) {

                // 1. Build URL
                $url = $service->getGvizUrl(
                    $config['sheet_id'],
                    $tab['gid']
                );

                // 2. Fetch raw JSON
                $rawJson = $service->fetchItems($url);

                $decoded = json_decode(
                    $rawJson,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                // 3. Parse InventoryItems
                $items = $service->parseItems(
                    $rawJson,
                    $tab,
                    $name
                );

                $this->inspection[$name] = [
                    'url' => $url,
                    'rawJson' => json_encode(
                        $decoded,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    ),
                    'rowCount' => count(
                        $decoded['table']['rows'] ?? []
                    ),
                    'columnCount' => count(
                        $decoded['table']['cols'] ?? []
                    ),
                    'headers' => $tab['headers'],
                    'skipRows' => $tab['skip_rows'] ?? 0,
                    'itemCount' => $items->count(),
                    'items' => $items
                        ->map(fn ($item) => $item->toArray())
                        ->all(),
                ];
            }

            /*
             * 4. Regular service result
             *
             * This performs another API request.
             * It allows us to compare the complete service result
             * with the individual processing steps above.
             */
            $results = $service->getItems($this->source);

            $this->serviceResults = collect($results)
                ->map(fn (Collection $items) => $items
                    ->map(fn ($item) => $item->toArray())
                    ->all()
                )
                ->all();

            $this->hasResults = true;

        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();

        } finally {
            $this->isLoading = false;
        }
    }

};
?>

<div class="min-h-screen bg-slate-100 font-sans text-slate-800">

    {{-- Header --}}
    <header class="bg-linear-to-br from-slate-900 via-slate-800 to-slate-700 px-5 py-10 text-center text-white">

        <div class="mx-auto max-w-5xl">
            <div class="mb-3 text-3xl font-black tracking-widest">
                BERELAS IT
            </div>

            <h1 class="text-3xl font-bold tracking-wide">
                Google Sheets Inspector
            </h1>

            <p class="mt-3 text-sm text-slate-300">
                Inspect, debug and analyze inventory data.
            </p>
        </div>

    </header>


    {{-- Content --}}
    <main class="mx-auto max-w-7xl space-y-8 px-4 py-10 sm:px-6 lg:px-8">

        {{-- Source selection --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

            <h2 class="mb-5 text-lg font-bold">
                Datenquelle auswählen
            </h2>

            <div class="grid gap-4 sm:grid-cols-2">

                <div>
                    <label class="mb-2 block text-sm font-semibold text-slate-600">
                        Manuelle Eingabe
                    </label>

                    <input
                        type="text"
                        wire:model="source"
                        placeholder="wholesale.main"
                        class="w-full rounded-xl border border-slate-300 px-4 py-3
                            text-sm outline-none transition
                            focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                    >
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-slate-600">
                        Verfügbare Quellen
                    </label>

                    <select
                        wire:model="source"
                        class="w-full rounded-xl border border-slate-300 px-4 py-3
                            text-sm outline-none transition
                            focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                    >
                        @foreach ($sourceOptions as $option)
                            <option value="{{ $option }}">
                                {{ $option }}
                            </option>
                        @endforeach
                    </select>
                </div>

            </div>

            <button
                type="button"
                wire:click="inspect"
                wire:loading.attr="disabled"
                class="mt-5 inline-flex min-h-12 items-center gap-3 rounded-xl
                    bg-slate-900 px-6 py-3 font-semibold text-white
                    shadow-sm transition hover:bg-slate-700
                    disabled:cursor-wait disabled:opacity-60"
            >
                <span wire:loading.remove wire:target="inspect">
                    Daten auslesen
                </span>

                <span wire:loading wire:target="inspect">
                    Daten werden abgerufen ...
                </span>
            </button>

        </section>


        {{-- Error --}}
        @if ($errorMessage !== '')

            <div class="rounded-xl border border-red-200 bg-red-50 p-5 text-red-700">
                <div class="font-bold">
                    Fehler beim Auslesen
                </div>

                <p class="mt-2 text-sm">
                    {{ $errorMessage }}
                </p>
            </div>

        @endif


        {{-- Results --}}
        @if ($hasResults)

            @foreach ($inspection as $tabName => $data)

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

                    <div class="border-b border-slate-100 bg-slate-50 px-6 py-4">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-lg font-bold">
                                {{ $tabName }}
                            </h2>

                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-700">
                                Erfolgreich
                            </span>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">

                        {{-- Statistics --}}
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">

                            @foreach ([
                                'API-Zeilen' => $data['rowCount'],
                                'Spalten' => $data['columnCount'],
                                'Übersprungene Zeilen' => $data['skipRows'],
                                'Erzeugte Items' => $data['itemCount'],
                            ] as $label => $value)

                                <div class="rounded-xl bg-slate-50 p-4">
                                    <div class="text-2xl font-bold">
                                        {{ $value }}
                                    </div>

                                    <div class="mt-1 text-xs font-medium text-slate-500">
                                        {{ $label }}
                                    </div>
                                </div>

                            @endforeach

                        </div>


                        {{-- URL --}}
                        <details class="group rounded-xl border border-slate-200">

                            <summary class="cursor-pointer px-4 py-3 font-semibold">
                                API-URL anzeigen
                            </summary>

                            <div class="border-t border-slate-100 bg-slate-50 p-4">
                                <code class="break-all text-xs">
                                    {{ $data['url'] }}
                                </code>
                            </div>

                        </details>


                        {{-- Raw JSON --}}
                        <details class="group rounded-xl border border-slate-200">

                            <summary class="cursor-pointer px-4 py-3 font-semibold">
                                1. API-Rohdaten (JSON)
                            </summary>

                            <pre class="max-h-[500px] overflow-auto border-t border-slate-100 bg-slate-950 p-4 text-xs leading-relaxed text-emerald-300">{{ $data['rawJson'] }}</pre>

                        </details>


                        {{-- Parsing --}}
                        <details class="group rounded-xl border border-slate-200">

                            <summary class="cursor-pointer px-4 py-3 font-semibold">
                                2. Parsing-Konfiguration
                            </summary>

                            <div class="space-y-4 border-t border-slate-100 p-4">

                                <div>
                                    <div class="mb-2 text-xs font-bold uppercase text-slate-500">
                                        Verwendete Headers
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($data['headers'] as $header)
                                            <span class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-semibold">
                                                {{ $header }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>

                                <div>
                                    <div class="text-xs font-bold uppercase text-slate-500">
                                        Übersprungene Zeilen
                                    </div>

                                    <div class="mt-1 font-semibold">
                                        {{ $data['skipRows'] }}
                                    </div>
                                </div>

                            </div>

                        </details>


                        {{-- InventoryItems --}}
                        <details class="group rounded-xl border border-slate-200">

                            <summary class="cursor-pointer px-4 py-3 font-semibold">
                                3. Erzeugte InventoryItems ({{ $data['itemCount'] }})
                            </summary>

                            <div class="max-h-[600px] overflow-auto border-t border-slate-100 bg-slate-950 p-4">

                                <pre class="text-xs leading-relaxed text-cyan-300">{{ json_encode($data['items'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>

                            </div>

                        </details>

                    </div>

                </section>

            @endforeach


            {{-- Regular service result --}}
            <section class="overflow-hidden rounded-2xl border border-emerald-200 bg-white shadow-sm">

                <div class="border-b border-emerald-100 bg-emerald-50 px-6 py-4">
                    <h2 class="text-lg font-bold text-emerald-800">
                        4. Reguläres getItems()-Ergebnis
                    </h2>

                    <p class="mt-1 text-sm text-emerald-700">
                        Ergebnis des vollständigen Service-Aufrufs.
                    </p>
                </div>

                <div class="space-y-4 p-6">

                    @foreach ($serviceResults as $tabName => $items)

                        <details class="rounded-xl border border-slate-200">

                            <summary class="cursor-pointer px-4 py-3 font-semibold">
                                {{ $tabName }}

                                <span class="ml-2 text-sm font-normal text-slate-500">
                                    {{ count($items) }} Items
                                </span>
                            </summary>

                            <pre class="max-h-[500px] overflow-auto border-t border-slate-100 bg-slate-950 p-4 text-xs leading-relaxed text-emerald-300">{{ json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>

                        </details>

                    @endforeach

                </div>

            </section>

        @endif

    </main>


    {{-- Footer --}}
    <footer class="border-t border-slate-200 bg-white px-5 py-6 text-center text-xs text-slate-400">
        © {{ date('Y') }} Berelas IT · Google Sheets Inspector
    </footer>

</div>

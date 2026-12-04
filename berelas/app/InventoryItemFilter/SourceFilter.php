<?php

namespace App\InventoryItemFilter;

use App\Data\SourcedInventoryItem;
use Illuminate\Support\Collection;

class SourceFilter implements InventoryItemFilter
{

    /**
     * Determine if the filter is active based on the provided filter values.
     * @param array $filterValues The filter values to check.
     * @return bool True if the filter is active, false otherwise.
     */
    public function isActive(array $filterValues): bool
    {
        return array_key_exists('sources', $filterValues);
    }

    /**
     * Apply the filter to the collection of inventory items.
     * @param Collection $items The collection of inventory items to filter.
     * @param array $filterValues The filter values to use.
     * @return Collection The filtered collection of inventory items.
     */
    public function apply(Collection $items, array $filterValues): Collection
    {
        $sources = $filterValues['sources'] ?? [];

        return $items->filter(
            fn(SourcedInventoryItem $item) => in_array($item->source, $sources, true)
        );
    }
}

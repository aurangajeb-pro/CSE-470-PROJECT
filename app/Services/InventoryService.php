<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Listing;

class InventoryService
{
    /** @return array{Batch, Listing} */
    public function lockListingStock(int $listingId): array
    {
        $batchId = Listing::query()->findOrFail($listingId)->batch_id;
        $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
        $listing = Listing::query()->lockForUpdate()->findOrFail($listingId);

        return [$batch, $listing];
    }
}

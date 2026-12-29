<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use App\Services\QuotationService;
use Illuminate\Console\Command;

class ExpireDueOrdersCommand extends Command
{
    protected $signature = 'jhutledger:expire-overdue';

    protected $description = 'Expire overdue 48-hour advance orders and due RFQs/quotations.';

    public function handle(OrderService $orderService, QuotationService $quotationService): int
    {
        $expiredOrders = $orderService->expireAllDueOrders();
        $expiredOffers = $quotationService->expireDueRfqsAndQuotations();

        $this->info("Expired {$expiredOrders} overdue advance order(s) and {$expiredOffers} due RFQ/quotation(s).");

        return self::SUCCESS;
    }
}
